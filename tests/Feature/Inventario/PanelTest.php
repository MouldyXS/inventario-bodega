<?php

namespace Tests\Feature\Inventario;

use App\Enums\MotivoMovimiento;
use App\Models\User;
use App\Services\ConteoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Panel principal (Requerimientos RF-10, §9.1). Hoy es el 30-10-2026.
 */
class PanelTest extends TestCase
{
    use PreparaInventario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararInventario();
    }

    public function test_sin_nada_que_atender(): void
    {
        $this->actingAs($this->usuario)->get(route('inicio'))
            ->assertOk()
            ->assertSee('Todo en orden')
            ->assertSee('Todavía no hay movimientos.')
            ->assertSee('action="'.route('inventario.index').'"', false)
            ->assertDontSee('Saca esto primero')
            ->assertDontSee('Se está acabando');
    }

    public function test_cada_aviso_nombra_el_producto_y_lleva_a_resolverlo(): void
    {
        $this->aceite->update(['stock_minimo' => 50]);
        $viejo = $this->recibir($this->botella, 4, 'VIEJO', '2026-10-20');
        $pronto = $this->recibir($this->caja, 2, 'PRONTO', '2026-11-10');
        $this->recibir($this->caja, 1, 'LEJANO', '2027-06-30');

        $this->actingAs($this->usuario)->get(route('inicio'))
            ->assertOk()
            ->assertDontSee('Todo en orden')
            ->assertSeeInOrder(['Saca esto primero', $this->aceite->nombre, '4 botellas, lote VIEJO', 'Venció hace 10 días', '2 cajas x12, lote PRONTO', 'Vence en 11 días'])
            ->assertDontSee('LEJANO')
            // Disponible 36 (sin las 4 vencidas) de un mínimo de 50.
            ->assertSeeInOrder(['Se está acabando', $this->aceite->nombre, 'Quedan 36 botellas', 'Mínimo: 50 botellas'])
            ->assertSee(route('salidas.create', ['producto' => $this->aceite->id, 'lote' => $viejo->id, 'motivo' => 'vencido']))
            ->assertSee(route('salidas.create', ['producto' => $this->aceite->id, 'lote' => $pronto->id]))
            ->assertSee(route('recepciones.create', ['producto' => $this->aceite->id]));
    }

    public function test_muestra_tres_por_bloque_los_mas_urgentes_y_enlaza_al_resto(): void
    {
        foreach (['A' => '2026-11-04', 'B' => '2026-11-01', 'C' => '2026-10-31', 'D' => '2026-11-03'] as $codigo => $fecha) {
            $this->recibir($this->botella, 1, 'LOTE-'.$codigo, $fecha);
        }

        // Agotado primero; después, el que está más lejos de su mínimo.
        foreach (['Casi lleno' => [10, 9], 'A la mitad' => [10, 5], 'Sin nada' => [10, 0], 'Le falta poco' => [10, 8]] as $nombre => [$minimo, $hay]) {
            $producto = $this->crearProducto($nombre);
            $producto->update(['stock_minimo' => $minimo]);

            if ($hay > 0) {
                $this->recibir($producto->presentacionBase, $hay, 'X', '2027-06-30');
            }
        }

        $this->actingAs($this->usuario)->get(route('inicio'))
            ->assertSeeInOrder(['LOTE-C', 'Vence mañana', 'LOTE-B', 'LOTE-D', 'Ver los 4 lotes'])
            ->assertDontSee('LOTE-A')
            ->assertSeeInOrder(['Se está acabando', 'Sin nada', 'Agotado', 'A la mitad', 'Le falta poco', 'Ver los 4 productos'])
            ->assertSee(route('caducidad.index'))
            ->assertSee(route('inventario.index', ['ver' => 'acaban']));
    }

    public function test_el_ultimo_movimiento_es_el_ultimo_registrado(): void
    {
        $lote = $this->recibir($this->caja, 10);
        $this->travel(1)->minutes();
        // Registrada después, pero con fecha de ayer (decisión I2): es la última.
        $this->inventario->registrarSalida($this->usuario, $this->token(), $this->aceite, now()->subDay(), MotivoMovimiento::VentaEntrega,
            [['lote_id' => $lote->id, 'presentacion_id' => $this->caja->id, 'cantidad' => 3]]);

        $this->actingAs($this->usuario)->get(route('inicio'))
            ->assertSeeInOrder(['Último movimiento', $this->usuario->name.' retiró 3 cajas x12 de '.$this->aceite->nombre, 'ocurrió el 29/10/2026']);
    }

    public function test_en_el_conteo_lo_que_falta_contar_no_se_esta_acabando(): void
    {
        $this->aceite->update(['stock_minimo' => 50]);
        app(ConteoService::class)->empezar(User::factory()->admin()->create());

        $this->actingAs($this->usuario)->get(route('inicio'))
            ->assertSee('href="'.route('conteo.index').'"', false)
            ->assertDontSee('Se está acabando');
    }

    public function test_el_filtro_bajo_minimo_del_inventario(): void
    {
        $this->aceite->update(['stock_minimo' => 50]);
        $fideos = $this->crearProducto('Fideos 500 g');
        $fideos->update(['stock_minimo' => 5]);
        $this->recibir($fideos->presentacionBase, 10, 'F1', '2027-01-31');

        // «Se acaban» y el enlace antiguo llevan a lo mismo.
        foreach ([['ver' => 'acaban'], ['bajo_minimo' => 1]] as $filtro) {
            $this->actingAs(User::factory()->create())->get(route('inventario.index', $filtro))
                ->assertSee($this->aceite->nombre)
                ->assertDontSee('Fideos 500 g');
        }

        $this->actingAs(User::factory()->create())->get(route('inventario.index'))
            ->assertSee('Fideos 500 g');
    }
}
