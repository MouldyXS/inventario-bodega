<?php

namespace Tests\Feature;

use App\Enums\MotivoMovimiento;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Inventario\PreparaInventario;
use Tests\TestCase;

/**
 * Listas compactas de tablet y móvil y filtros de un toque (diseño «Uso diario con menos toques», partes 2 y 5).
 * Hoy es el 30-10-2026 y el periodo de alerta, de 30 días.
 */
class ListasCompactasTest extends TestCase
{
    use PreparaInventario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararInventario();
        $this->actingAs($this->usuario);
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function filtros(): array
    {
        return [
            'todos' => ['', ['Agotado', 'Escaso', 'Normal', 'Pronto', 'Vencido']],
            'se acaban' => ['acaban', ['Escaso']],
            'por vencer' => ['por_vencer', ['Pronto', 'Vencido']],
            'agotados' => ['agotados', ['Agotado', 'Vencido']],
            'desconocido' => ['cualquiera', ['Agotado', 'Escaso', 'Normal', 'Pronto', 'Vencido']],
        ];
    }

    /**
     * @param  list<string>  $esperados
     */
    #[DataProvider('filtros')]
    public function test_filtros_de_un_toque(string $ver, array $esperados): void
    {
        $this->aceite->update(['activo' => false]);
        $this->crearProducto('Agotado XX');
        foreach (['Escaso' => '2027-06-30', 'Normal' => '2027-06-30', 'Pronto' => '2026-11-10', 'Vencido' => '2026-10-20'] as $nombre => $caducidad) {
            $this->recibir($this->crearProducto("$nombre XX")->presentacionBase, 4, 'L1', $caducidad);
        }
        Producto::where('nombre', 'Escaso XX')->update(['stock_minimo' => 9]);

        $html = $this->get(route('inventario.index', ['ver' => $ver]))->assertOk()->getContent();
        preg_match_all('/data-despliega="[^"]+">(\w+) XX</', $html, $nombres);

        $this->assertSame($esperados, $nombres[1]);
        $this->assertMatchesRegularExpression('/id="ver-'.(in_array($ver, ['', 'cualquiera'], true) ? 'todos' : $ver).'"[^>]*\schecked/', $html);
    }

    public function test_el_detalle_de_un_producto_trae_sus_lotes_y_acciones(): void
    {
        $this->recibir($this->botella, 5, 'L2', '2026-11-17');
        $this->recibir($this->caja, 4, 'L2', '2026-11-17');
        $this->recibir($this->caja, 2, 'VIEJO', '2026-10-20');

        $this->get(route('inventario.index'))
            ->assertSeeInOrder([
                'data-despliega="lotes-'.$this->aceite->id.'"', 'Tiene vencidos', 'Vence en 18 días', '53', 'botellas',
                'id="lotes-'.$this->aceite->id.'" hidden',
                '2 cajas x12', 'venció el 20/10/2026, lote VIEJO',
                '4 cajas x12 y 5 botellas', 'vence el 17/11/2026, lote L2',
                'Con los vencidos hay 77 botellas',
            ], false)
            ->assertSee(route('salidas.create', ['producto' => $this->aceite->id]))
            ->assertSee(route('recepciones.create', ['producto' => $this->aceite->id]));
    }

    public function test_si_todo_esta_vencido_retirar_llega_con_ese_motivo(): void
    {
        $this->recibir($this->caja, 2, 'VIEJO', '2026-10-20');

        $this->get(route('inventario.index'))->assertSee(route('salidas.create', ['producto' => $this->aceite->id, 'motivo' => 'vencido']));
    }

    public function test_sin_existencias_no_se_ofrece_retirar(): void
    {
        $this->get(route('inventario.index'))
            ->assertSee('No hay lotes con existencias.')
            ->assertDontSee(route('salidas.create', ['producto' => $this->aceite->id]));
    }

    public function test_el_historial_cuenta_cada_movimiento_con_una_frase(): void
    {
        $this->usuario->update(['name' => 'Luis']);
        $lote = $this->recibir($this->caja, 3);
        $this->inventario->registrarConversion($this->usuario, $this->token(), $lote, now(), $this->caja->id, 1, $this->botella->id);
        $salida = $this->inventario->registrarSalida($this->usuario, $this->token(), $this->aceite, now(), MotivoMovimiento::VentaEntrega,
            [['lote_id' => $lote->id, 'presentacion_id' => $this->botella->id, 'cantidad' => 2]])->movimiento;
        $this->inventario->revertir(User::factory()->admin()->create(['name' => 'Ana']), $this->token(), $salida, 'Me equivoqué');

        $this->get(route('historial.index'))->assertSeeInOrder([
            'Ana devolvió 2 botellas de Aceite', 'Reversión',
            'Luis retiró 2 botellas de Aceite', 'Venta o entrega',
            'Luis convirtió 1 caja x12 de Aceite', 'Conversión',
            'Luis obtuvo 12 botellas de Aceite',
            'Luis recibió 3 cajas x12 de Aceite', 'Compra',
        ]);
    }

    public function test_la_configuracion_dice_si_se_pueden_guardar_fotos_sin_tecnicismos_a_la_vista(): void
    {
        $html = $this->actingAs(User::factory()->admin()->create())->get(route('configuracion.edit'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/Listo para guardar fotos|Todavía no se pueden guardar fotos/', $html);
        $this->assertStringContainsString('<summary class="small">Datos técnicos</summary>', $html);
        $this->assertStringNotContainsString('docs/', $html);
    }
}
