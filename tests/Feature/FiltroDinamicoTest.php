<?php

namespace Tests\Feature;

use App\Models\Producto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Inventario\PreparaInventario;
use Tests\TestCase;

/**
 * Inventario, Productos, Caducidad e Historial filtran sin recargar: el navegador pide el mismo URL con la
 * cabecera X-Fragmento y recibe solo el bloque de resultados. Sin la cabecera todo sigue igual.
 */
class FiltroDinamicoTest extends TestCase
{
    use PreparaInventario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararInventario();
        $this->recibir($this->caja, 2);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function listados(): array
    {
        return [
            'inventario' => ['inventario.index'],
            'productos' => ['productos.index'],
            'caducidad' => ['caducidad.index'],
            'historial' => ['historial.index'],
        ];
    }

    #[DataProvider('listados')]
    public function test_con_la_cabecera_solo_se_devuelve_el_bloque_de_resultados(string $ruta): void
    {
        $respuesta = $this->actingAs($this->usuario)->withHeader('X-Fragmento', '1')->get(route($ruta, ['estado' => 'todos']))->assertOk();
        $html = $respuesta->getContent();

        $this->assertStringNotContainsString('<html', $html);
        $this->assertStringNotContainsString('barra-lateral', $html);
        $this->assertStringNotContainsString('data-filtro-dinamico', $html);
        $this->assertStringContainsString('data-contador', $html);
        $respuesta->assertHeader('Vary', 'X-Fragmento');
        $this->assertStringContainsString('no-store', (string) $respuesta->headers->get('Cache-Control'));
    }

    #[DataProvider('listados')]
    public function test_sin_la_cabecera_se_devuelve_la_pagina_completa(string $ruta): void
    {
        $respuesta = $this->actingAs($this->usuario)->get(route($ruta))->assertOk();
        $html = $respuesta->getContent();

        $this->assertStringContainsString('<html', $html);
        $this->assertStringContainsString('data-filtro-dinamico="#resultados"', $html);
        $this->assertStringContainsString('id="resultados" tabindex="-1" data-resultados aria-busy="false"', $html);
        $this->assertStringContainsString('role="status" aria-live="polite" data-anuncio', $html);
        $this->assertStringContainsString('data-buscar', $html);
        $respuesta->assertHeader('Vary', 'X-Fragmento');
        $this->assertStringNotContainsString('no-store', (string) $respuesta->headers->get('Cache-Control'));
    }

    public function test_el_fragmento_conserva_los_filtros_en_los_enlaces_de_paginacion(): void
    {
        $filas = [];

        for ($i = 1; $i <= 30; $i++) {
            $filas[] = ['categoria_id' => $this->aceite->categoria_id, 'nombre' => 'Relleno '.$i, 'activo' => true, 'created_at' => now(), 'updated_at' => now()];
        }

        Producto::insert($filas);

        foreach (['productos.index', 'inventario.index'] as $ruta) {
            $html = $this->actingAs($this->usuario)->withHeader('X-Fragmento', '1')->get(route($ruta, ['q' => 'relleno']))->assertOk()->getContent();

            $this->assertStringContainsString('30 productos', $html);
            $this->assertMatchesRegularExpression('/href="[^"]*\?(?=[^"]*q=relleno)(?=[^"]*page=2)[^"]*"/', $html);
            $this->assertStringNotContainsString('fragmento', strtolower($html));
        }
    }

    public function test_sin_resultados_se_explica_y_se_ofrece_quitar_los_filtros(): void
    {
        $html = $this->actingAs($this->usuario)->withHeader('X-Fragmento', '1')
            ->get(route('inventario.index', ['q' => 'no-existe-xyz']))->assertOk()->getContent();

        $this->assertStringContainsString('0 productos', $html);
        $this->assertStringContainsString('estado-vacio', $html);
        $this->assertStringContainsString('Quitar filtros', $html);
    }

    public function test_la_busqueda_acepta_todas_las_palabras_en_cualquier_orden_y_posicion(): void
    {
        $this->crearProducto('Fréjol canario 500 g');
        $this->actingAs($this->usuario);

        foreach (['girasol', 'aceite 1', '1 aceite', 'GIRASOL   aceite', 'aceite girasol l'] as $consulta) {
            $this->get(route('productos.index', ['q' => $consulta]))->assertOk()
                ->assertSee('Aceite de girasol 1 L')->assertDontSee('Fréjol canario');
        }

        $this->get(route('productos.index', ['q' => 'frejol canario']))->assertOk()
            ->assertSee('Fréjol canario 500 g')->assertDontSee('Aceite de girasol');
        $this->get(route('productos.index', ['q' => 'canario girasol']))->assertOk()
            ->assertSee('No hay productos que coincidan.');
    }

    public function test_los_comodines_de_like_se_buscan_como_texto(): void
    {
        $this->actingAs($this->usuario)->get(route('productos.index', ['q' => '%']))
            ->assertOk()->assertSee('No hay productos que coincidan.');
        $this->get(route('productos.index', ['q' => 'a_ite']))
            ->assertOk()->assertSee('No hay productos que coincidan.');
    }

    public function test_un_codigo_de_barras_exacto_sigue_encontrando_el_producto(): void
    {
        $this->caja->codigos()->create(['codigo' => '17861000000014']);

        $this->actingAs($this->usuario)->withHeader('X-Fragmento', '1')
            ->get(route('inventario.index', ['q' => '17861000000014']))
            ->assertOk()->assertSee('Aceite de girasol 1 L')->assertSee('1 producto');

        $this->get(route('inventario.index', ['q' => '1786100000001']))
            ->assertOk()->assertSee('0 productos');
    }

    public function test_solo_se_tienen_en_cuenta_las_primeras_diez_palabras(): void
    {
        $consulta = 'aceite de girasol 1 l a a a a a zzzz';

        $this->assertCount(11, explode(' ', $consulta));
        $this->actingAs($this->usuario)->get(route('productos.index', ['q' => $consulta]))
            ->assertOk()->assertSee('Aceite de girasol 1 L');
    }
}
