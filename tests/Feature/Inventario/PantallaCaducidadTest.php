<?php

namespace Tests\Feature\Inventario;

use App\Models\Lote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pantalla de caducidad, contador del menú y estados en la ficha de inventario
 * (Requerimientos RF-08, §9.7). Hoy es el 30-10-2026; periodo de 30 días.
 */
class PantallaCaducidadTest extends TestCase
{
    use PreparaInventario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararInventario();
        $this->recibir($this->botella, 4, 'VIEJO', '2026-10-20');
        $this->recibir($this->caja, 2, 'PRONTO', '2026-11-10');
        $this->recibir($this->caja, 5, 'LEJANO', '2027-06-30');
    }

    public function test_por_defecto_muestra_vencidos_y_proximos_en_orden_de_caducidad(): void
    {
        $this->actingAs($this->usuario)->get(route('caducidad.index'))
            ->assertOk()
            ->assertSeeInOrder(['Ya venció', '4 botellas, lote VIEJO', 'Venció hace 10 días', 'Vence en 8 a 14 días', '2 cajas x12, lote PRONTO', 'Vence en 11 días'])
            ->assertDontSee('LEJANO');
    }

    public function test_filtros_por_estado(): void
    {
        $this->actingAs($this->usuario)->get(route('caducidad.index', ['estado' => 'vigente']))
            ->assertSee('LEJANO')
            ->assertDontSee('VIEJO')
            ->assertDontSee('PRONTO');

        $this->actingAs($this->usuario)->get(route('caducidad.index', ['estado' => 'vencido']))
            ->assertSee('VIEJO')
            ->assertDontSee('PRONTO');

        $this->actingAs($this->usuario)->get(route('caducidad.index', ['estado' => 'todos', 'q' => 'fideos']))
            ->assertSee('No hay lotes que coincidan.');
    }

    public function test_agrupa_por_urgencia_y_solo_colorea_lo_vencido_y_lo_de_esta_semana(): void
    {
        foreach (['HOY' => '2026-10-30', 'SIETE' => '2026-11-06', 'OCHO' => '2026-11-07', 'CATORCE' => '2026-11-13', 'QUINCE' => '2026-11-14', 'TREINTA' => '2026-11-29', 'MAS' => '2026-11-30'] as $codigo => $fecha) {
            $this->recibir($this->botella, 1, $codigo, $fecha);
        }

        $html = $this->actingAs($this->usuario)->get(route('caducidad.index', ['estado' => 'todos']))
            ->assertSeeInOrder([
                'Ya venció', 'VIEJO',
                'Vence en 7 días o menos', 'HOY', 'Vence hoy', 'SIETE', 'Vence en 7 días',
                'Vence en 8 a 14 días', 'OCHO', 'PRONTO', 'CATORCE',
                'Vence en 15 a 30 días', 'QUINCE', 'TREINTA',
                'Más adelante', 'MAS', 'LEJANO',
            ])->getContent();

        // Cada lote dice cuándo vence en la fila de la tablet y en la de la PC: 1 vencido y 2 de esta semana.
        $this->assertSame(2, substr_count($html, 'estado estado--peligro'));
        $this->assertSame(4, substr_count($html, 'estado estado--aviso'));
    }

    public function test_desde_un_lote_vencido_la_salida_llega_con_motivo_vencido(): void
    {
        $this->actingAs($this->usuario)->get(route('caducidad.index'))
            ->assertSee(route('salidas.create', ['producto' => $this->aceite->id, 'lote' => Lote::where('codigo_lote', 'VIEJO')->value('id'), 'motivo' => 'vencido']));

        // El motivo es un grupo de botones (radios con name="motivo"): el elegido va marcado.
        $elegido = fn (string $html, string $valor) => preg_match('/<input type="radio"[^>]*name="motivo"[^>]*value="'.$valor.'"[^>]*\schecked/', $html) === 1;

        $html = $this->actingAs($this->usuario)->get(route('salidas.create', ['producto' => $this->aceite->id, 'motivo' => 'vencido']))->getContent();
        $this->assertTrue($elegido($html, 'vencido'));
        $this->assertFalse($elegido($html, 'venta_entrega'));

        // Un motivo que no es de salida se ignora.
        $html = $this->actingAs($this->usuario)->get(route('salidas.create', ['producto' => $this->aceite->id, 'motivo' => 'compra']))->getContent();
        $this->assertTrue($elegido($html, 'venta_entrega'));
        $this->assertFalse($elegido($html, 'vencido'));
    }

    public function test_el_menu_muestra_el_contador_de_alertas(): void
    {
        $this->actingAs($this->usuario)->get(route('inventario.index'))
            ->assertSee('title="Lotes vencidos o próximos a caducar">2<span class="visually-hidden"> lotes en alerta</span></span>', false);
    }

    public function test_la_ficha_de_inventario_muestra_el_estado_y_los_dias(): void
    {
        $this->actingAs($this->usuario)->get(route('inventario.show', $this->aceite))
            ->assertSeeInOrder(['VIEJO', 'Vencido', 'Venció hace 10 días', 'PRONTO', 'Próximo a caducar', 'Faltan 11 días', 'LEJANO', 'Vigente']);
    }

    public function test_el_enlace_de_configuracion_solo_lo_ve_el_administrador(): void
    {
        $this->actingAs($this->usuario)->get(route('caducidad.index'))->assertDontSee('Cambiar el periodo');
        $this->actingAs(User::factory()->admin()->create())->get(route('caducidad.index'))
            ->assertSee('Cambiar el periodo')
            ->assertSee(route('configuracion.edit'), false);
    }
}
