<?php

namespace Tests\Feature;

use App\Enums\TipoMovimiento;
use App\Models\Lote;
use App\Models\Movimiento;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Inventario\PreparaInventario;
use Tests\TestCase;

/**
 * Pantalla de Retirar (diseño «Uso diario con menos toques», parte 1). El cálculo de lo que se abre
 * se prueba en Inventario\AbrirYRetirarTest.
 */
class RetirarTest extends TestCase
{
    use PreparaInventario, RefreshDatabase;

    private Lote $lote;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararInventario();
        $this->lote = $this->recibir($this->caja, 4);
        $this->actingAs($this->usuario);
    }

    /**
     * @param  array<string, mixed>  $parametros
     */
    private function pantalla(array $parametros = []): string
    {
        return $this->get(route('salidas.create', ['producto' => $this->aceite->id, ...$parametros]))->assertOk()->getContent();
    }

    /**
     * @return list<int>
     */
    private function marcados(string $html): array
    {
        preg_match_all('/name="lotes\[\]" value="(\d+)"[^>]*\schecked/', $html, $marcados);

        return array_map('intval', $marcados[1]);
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function datos(int $botellas, int $abrir, array $cambios = []): array
    {
        return [...[
            'producto_id' => $this->aceite->id, 'token' => $this->token(), 'fecha' => '', 'motivo' => 'venta_entrega',
            'lineas' => [
                'a' => ['lote_id' => $this->lote->id, 'presentacion_id' => $this->caja->id, 'cantidad' => '0'],
                'b' => ['lote_id' => $this->lote->id, 'presentacion_id' => $this->botella->id, 'cantidad' => (string) $botellas],
            ],
            'aperturas' => $abrir > 0 ? [['lote_id' => $this->lote->id, 'presentacion_id' => $this->caja->id, 'cantidad' => $abrir]] : [],
        ], ...$cambios];
    }

    public function test_el_unico_lote_viene_marcado_pero_con_varios_hay_que_tocar_uno(): void
    {
        $this->assertSame([$this->lote->id], $this->marcados($this->pantalla()));

        // Un lote vencido no cuenta: con una venta no se puede elegir.
        $viejo = $this->recibir($this->caja, 1, 'VIEJO', '2026-10-01');
        $this->assertSame([$this->lote->id], $this->marcados($this->pantalla()));
        $this->assertSame([$viejo->id], $this->marcados($this->pantalla(['motivo' => 'vencido'])));

        $otro = $this->recibir($this->caja, 1, 'L2', '2027-05-01');
        $html = $this->pantalla();
        $this->assertSame([], $this->marcados($html));
        $this->assertStringContainsString('Sacar primero', $html);

        // Desde un aviso se llega con el lote que se tocó; uno vencido no se marca para una venta.
        $this->assertSame([$otro->id], $this->marcados($this->pantalla(['lote' => $otro->id])));
        $this->assertSame([], $this->marcados($this->pantalla(['lote' => $viejo->id])));
    }

    public function test_al_escanear_una_caja_viene_puesta_una_caja(): void
    {
        $casilla = '/name="lineas\['.$this->lote->id.'-'.$this->caja->id.'\]\[cantidad\]"[^>]*value="1"/';

        $this->assertMatchesRegularExpression($casilla, $this->pantalla(['presentacion' => $this->caja->id]));
        $this->assertDoesNotMatchRegularExpression($casilla, $this->pantalla());
    }

    public function test_abrir_y_retirar_en_un_paso_y_ver_el_resultado(): void
    {
        $this->post(route('salidas.store'), $this->datos(15, 2))->assertSessionHasNoErrors();

        $salida = Movimiento::where('tipo', TipoMovimiento::Salida)->sole();
        $this->assertTrue($salida->fecha->eq(now()));
        $this->get(route('salidas.hecha', $salida))
            ->assertOk()
            ->assertSeeInOrder(['Retiraste 15 botellas', 'Quedan 33 botellas de Aceite', 'abriste 2 cajas x12', 'Retirar otro producto'])
            ->assertDontSee('Deshacer');

        $this->get(route('salidas.hecha', Movimiento::where('tipo', TipoMovimiento::Entrada)->first()))->assertNotFound();
    }

    public function test_sin_haberlo_visto_pide_confirmar_lo_que_se_abre_y_conserva_lo_escrito(): void
    {
        $datos = $this->datos(15, 0);
        $formulario = route('salidas.create', ['producto' => $this->aceite->id]);
        $html = $this->from($formulario)->followingRedirects()->post(route('salidas.store'), $datos)->assertOk()->getContent();
        $this->assertSame(1, Movimiento::count());
        $this->assertStringContainsString('hay que abrir 2 cajas x12 del lote L1', $html);
        $this->assertMatchesRegularExpression('/name="lineas\['.$this->lote->id.'-'.$this->botella->id.'\]\[cantidad\]"[^>]*value="15"/', $html);
        $this->assertStringContainsString('value="'.$datos['token'].'"', $html);
        // Sin JavaScript, volver a pulsar el botón ya confirma lo que se abre.
        $this->assertStringContainsString('name="aperturas[0][cantidad]" value="2"', $html);
    }

    public function test_si_no_alcanza_el_mensaje_sale_en_su_casilla(): void
    {
        $formulario = route('salidas.create', ['producto' => $this->aceite->id]);
        $this->from($formulario)->followingRedirects()->post(route('salidas.store'), $this->datos(49, 4))
            ->assertSee('No alcanza: en el lote L1 hay 48 botellas en total.')
            ->assertSee('form-control-lg is-invalid', false);
    }

    public function test_sin_cantidades_no_registra_nada(): void
    {
        $this->post(route('salidas.store'), $this->datos(0, 0))->assertSessionHasErrors(['lineas' => 'Elige el lote y pon cuánto sacas.']);
        $this->assertSame(1, Movimiento::count());
    }

    public function test_un_error_en_lo_plegado_lo_despliega(): void
    {
        $desplegado = '/<details class="card mb-3"\s+open/';
        $this->assertDoesNotMatchRegularExpression($desplegado, $this->pantalla());

        $formulario = route('salidas.create', ['producto' => $this->aceite->id]);
        $html = $this->from($formulario)->followingRedirects()->post(route('salidas.store'), $this->datos(12, 1, ['motivo' => 'otro']))->getContent();
        $this->assertStringContainsString('la observación es obligatoria', html_entity_decode($html));
        $this->assertMatchesRegularExpression($desplegado, $html);
    }

    public function test_deshacer_solo_para_quien_puede_revertir_y_una_vez(): void
    {
        $this->post(route('salidas.store'), $this->datos(15, 2));
        $salida = Movimiento::where('tipo', TipoMovimiento::Salida)->sole();

        $this->actingAs(User::factory()->conPermiso('puede_revertir')->create());
        $this->get(route('salidas.hecha', $salida))->assertSee('Deshacer')->assertSee('Lo que se abrió sigue abierto.');
        $this->post(route('reversiones.store', $salida), ['token' => $this->token(), 'observacion' => 'Deshecha desde la pantalla de Retirar.'])->assertSessionHasNoErrors();

        $this->assertSame(48, $this->existenciaBase($this->lote));
        $this->get(route('salidas.hecha', $salida))->assertSee('Esta salida ya se deshizo.')->assertDontSee('¿Deshacer esta salida?');
    }
}
