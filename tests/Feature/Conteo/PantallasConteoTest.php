<?php

namespace Tests\Feature\Conteo;

use App\Models\Conteo;
use App\Models\ConteoAnotacion;
use App\Models\Movimiento;
use App\Models\Producto;
use App\Models\User;
use App\Services\ConteoService;
use App\Services\ExistenciasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Inventario\PreparaInventario;
use Tests\TestCase;

/**
 * Pantallas de Conteo y su efecto en Recibir, Retirar, Inventario y Configuración.
 */
class PantallasConteoTest extends TestCase
{
    use PreparaInventario, RefreshDatabase;

    private ConteoService $conteo;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararInventario();
        $this->conteo = new ConteoService;
        $this->admin = User::factory()->admin()->create();
        $this->conteo->empezar($this->admin);
        $this->actingAs($this->usuario);
    }

    /**
     * Rellena y envía el formulario con los campos ocultos que trae la página.
     *
     * @param  array<string, mixed>  $datos
     */
    private function enviar(string $pagina, string $destino, array $datos = []): TestResponse
    {
        $html = $this->get($pagina)->assertOk()->getContent();
        preg_match_all('/<input type="hidden" name="(token|conteo_id|huella|volver)" value="([^"]*)"/', $html, $ocultos);

        return $this->from($pagina)->post($destino, [...array_combine($ocultos[1], $ocultos[2]), ...$datos]);
    }

    private function anotar(int $cantidad, string $fecha = '2027-03-15'): TestResponse
    {
        return $this->enviar(route('conteo.show', $this->aceite), route('conteo.anotar', $this->aceite), [
            'presentacion_id' => $this->caja->id, 'cantidad' => $cantidad, 'fecha_caducidad' => $fecha,
        ]);
    }

    public function test_un_encargado_cuenta_un_producto_de_principio_a_fin(): void
    {
        $this->get(route('conteo.index'))->assertOk()->assertSee('Sin contar')->assertDontSee('Crear producto');

        $this->anotar(3)->assertRedirect(route('conteo.show', $this->aceite))->assertSessionHas('status', 'Anotado: 3 cajas x12.');
        // Recuerda cómo venía y la fecha para la siguiente anotación.
        $this->get(route('conteo.show', $this->aceite))->assertSee('value="2027-03-15"', false)->assertSee('Total: 3 cajas x12 (36 botellas en total)');
        $this->anotar(2)->assertSessionHasNoErrors();
        $this->get(route('conteo.index'))->assertSee('A medias')->assertSee('Anotado: 5 cajas x12 (60 botellas en total)');

        $this->get(route('conteo.confirmar', $this->aceite))->assertSee('¿Terminar el conteo?')->assertSee('Total: 5 cajas x12');
        $this->enviar(route('conteo.confirmar', $this->aceite), route('conteo.terminar', $this->aceite))
            ->assertRedirect(route('conteo.index'))->assertSessionHasNoErrors();

        $this->assertSame(60, (new ExistenciasService)->lotes($this->aceite)->sole()->existencia_base);
        $this->get(route('conteo.show', $this->aceite))->assertSee('Encontré más')->assertDontSee('name="cantidad"', false);
        $this->get(route('conteo.confirmar', $this->aceite))->assertRedirect(route('conteo.show', $this->aceite));
    }

    public function test_quitar_y_encontrar_mas(): void
    {
        $this->anotar(3);
        $anotacion = ConteoAnotacion::sole();
        $this->delete(route('conteo.quitar', [$this->aceite, $anotacion->id]))->assertRedirect(route('conteo.show', $this->aceite));
        $this->assertSame(0, ConteoAnotacion::count());

        $this->anotar(1);
        $this->enviar(route('conteo.confirmar', $this->aceite), route('conteo.terminar', $this->aceite));
        $this->post(route('conteo.mas', $this->aceite))->assertRedirect(route('conteo.show', $this->aceite));
        $this->get(route('conteo.show', $this->aceite))->assertSee('no se había contado')->assertSee('name="cantidad"', false);
    }

    public function test_los_errores_se_muestran_y_un_token_usado_se_renueva(): void
    {
        $pagina = route('conteo.show', $this->aceite);
        $this->from($pagina)->followingRedirects()->post(route('conteo.anotar', $this->aceite), [
            'token' => $this->token(), 'presentacion_id' => $this->caja->id, 'cantidad' => '0', 'fecha_caducidad' => '2027-03-15',
        ])->assertSee('La cantidad debe ser un número entero mayor que cero.');

        $token = $this->token();
        $datos = ['token' => $token, 'presentacion_id' => $this->caja->id, 'cantidad' => 3, 'fecha_caducidad' => '2027-03-15'];
        $this->post(route('conteo.anotar', $this->aceite), $datos);
        $this->from($pagina)->followingRedirects()->post(route('conteo.anotar', $this->aceite), [...$datos, 'cantidad' => 4])
            ->assertSee('no se anotó')->assertDontSee($token);
    }

    public function test_si_otro_termina_mientras_se_confirma_se_ve_el_aviso(): void
    {
        $this->anotar(3);
        $confirmar = route('conteo.confirmar', $this->aceite);
        $abierto = $this->conteo->conteoAbierto($this->aceite);
        $huella = $this->conteo->huella($abierto);
        $this->conteo->terminar($this->admin, $this->token(), $this->aceite, $abierto->id, $huella);

        $this->from($confirmar)->followingRedirects()
            ->post(route('conteo.terminar', $this->aceite), ['token' => $this->token(), 'conteo_id' => $abierto->id, 'huella' => $huella])
            ->assertSee('El conteo cambió mientras tanto')->assertSee('Encontré más');
        $this->assertSame(1, Movimiento::count());
    }

    public function test_filtra_por_estado_y_responde_el_fragmento(): void
    {
        $this->crearProducto('Vinagre');
        $this->anotar(1);

        $this->get(route('conteo.index', ['estado' => 'a_medias']))->assertSee('Aceite de girasol')->assertDontSee('Vinagre');
        $this->get(route('conteo.index', ['estado' => 'contado']))->assertSee('No hay productos que coincidan');
        $this->withHeader('X-Fragmento', '1')->get(route('conteo.index', ['q' => 'vina']))
            ->assertSee('Vinagre')->assertDontSee('<html', false)->assertSee('Pide que lo cree');
    }

    public function test_crear_producto_requiere_permiso_y_abre_su_conteo(): void
    {
        $datos = ['nombre' => ' Fideos  400 g ', 'categoria_id' => $this->aceite->categoria_id, 'nombre_presentacion_base' => 'Funda', 'nombre_caja' => 'Paquete', 'unidades_caja' => '20'];

        $this->get(route('conteo.crear'))->assertForbidden();
        $this->post(route('conteo.guardar'), $datos)->assertForbidden();

        $this->actingAs(User::factory()->conPermiso('puede_gestionar_catalogo')->create());
        $this->get(route('conteo.crear', ['nombre' => 'Fideos']))->assertOk()->assertSee('value="Fideos"', false);
        $respuesta = $this->post(route('conteo.guardar'), $datos)->assertSessionHasNoErrors();

        $fideos = Producto::where('nombre', 'Fideos 400 g')->sole();
        $respuesta->assertRedirect(route('conteo.show', $fideos));
        $this->assertFalse($fideos->controla_caducidad);
        $this->assertSame(['Funda' => 1, 'Paquete x20' => 20], $fideos->presentaciones->pluck('factor', 'nombre')->all());

        // El mismo nombre ofrece contar el que ya existe, y solo se duplica al confirmarlo.
        $this->from(route('conteo.crear'))->followingRedirects()->post(route('conteo.guardar'), $datos)->assertSee('Contar Fideos 400 g');
        $this->assertSame(1, Producto::where('nombre', 'Fideos 400 g')->count());
        $this->post(route('conteo.guardar'), [...$datos, 'confirmar_duplicado' => '1']);
        $this->assertSame(2, Producto::where('nombre', 'Fideos 400 g')->count());

        $this->post(route('conteo.guardar'), [...$datos, 'nombre' => 'Otro', 'nombre_presentacion_base' => 'paquete X20'])
            ->assertSessionHasErrors('nombre_presentacion_base');
        $this->post(route('conteo.guardar'), [...$datos, 'nombre' => 'Otro', 'unidades_caja' => '1'])->assertSessionHasErrors('unidades_caja');
    }

    public function test_recibir_se_detiene_sin_contar_y_sigue_al_cerrar_en_cero(): void
    {
        $recibir = route('recepciones.create', ['producto' => $this->aceite->id]);
        $this->get($recibir)->assertSee('todavía no está contado')->assertSee('No hay nada más en la bodega')->assertDontSee('Registrar recepción');

        // Un formulario que ya estaba abierto tampoco registra.
        $entrada = [
            'producto_id' => $this->aceite->id, 'token' => $this->token(), 'fecha' => now()->format('Y-m-d\TH:i'), 'motivo' => 'compra',
            'lineas' => [['presentacion_id' => $this->caja->id, 'cantidad' => 2, 'fecha_caducidad' => '2027-03-15']],
        ];
        $this->post(route('recepciones.store'), $entrada)->assertRedirect($recibir);
        $this->assertSame(0, Movimiento::count());

        $this->enviar($recibir, route('conteo.terminar', $this->aceite))->assertRedirect($recibir)->assertSessionHasNoErrors();
        $this->assertNull(Conteo::sole()->movimiento_id);
        $this->get($recibir)->assertSee('Registrar recepción');
        $this->post(route('recepciones.store'), $entrada)->assertSessionHasNoErrors();
        $this->assertSame(1, Movimiento::count());
    }

    public function test_recibir_a_medias_pide_terminar_el_conteo(): void
    {
        $this->anotar(3);

        $this->get(route('recepciones.create', ['producto' => $this->aceite->id]))
            ->assertSee('está a medias')->assertSee('Terminar el conteo')->assertDontSee('No hay nada más en la bodega');
    }

    public function test_retirar_e_inventario_distinguen_sin_contar_de_sin_existencias(): void
    {
        $contado = $this->crearProducto('Vinagre');
        $this->conteo->terminar($this->admin, $this->token(), $contado, null, $this->conteo->huella(null));

        $this->get(route('salidas.create', ['producto' => $this->aceite->id]))->assertSee('todavía está sin contar')->assertDontSee('no tiene existencias');
        $this->get(route('salidas.create', ['producto' => $contado->id]))->assertSee('no tiene existencias');

        $lista = $this->get(route('salidas.create'))->getContent();
        $this->assertSame(1, substr_count($lista, '<span>Sin contar</span>'));
        $this->assertSame(1, substr_count($lista, '<span>Sin existencias</span>'));

        $this->get(route('inventario.index'))->assertSee('<span>Sin contar</span>', false)->assertSee('—');
        $this->get(route('inventario.index', ['bajo_minimo' => 1]))->assertOk();
        // Lo que falta contar no está agotado: todavía no se sabe cuánto hay.
        $this->get(route('inventario.index', ['ver' => 'agotados']))->assertDontSee($this->aceite->nombre)->assertSee($contado->nombre);
        $this->get(route('inventario.show', $this->aceite))->assertSee('falta terminar de contarlo');
        $this->get(route('inventario.show', $contado))->assertDontSee('falta terminar de contarlo');
    }

    public function test_apagado_no_hay_conteo_y_todo_es_como_antes(): void
    {
        $this->conteo->cerrar($this->admin);

        foreach (['inicio', 'inventario.index', 'recepciones.create', 'salidas.create'] as $ruta) {
            $this->get(route($ruta))->assertOk()->assertDontSee('href="'.route('conteo.index').'"', false)->assertDontSee('Sin contar');
        }

        $this->get(route('conteo.index'))->assertRedirect(route('inicio'));
        $this->get(route('recepciones.create', ['producto' => $this->aceite->id]))->assertSee('Registrar recepción');
        $this->get(route('salidas.create', ['producto' => $this->aceite->id]))->assertSee('no tiene existencias');
        $this->get(route('inventario.show', $this->aceite))->assertDontSee('falta terminar de contarlo');
    }

    public function test_configuracion_empieza_y_cierra_el_conteo(): void
    {
        $this->post(route('configuracion.conteo.empezar'))->assertForbidden();
        $this->delete(route('configuracion.conteo.cerrar'))->assertForbidden();

        $this->anotar(3);
        $this->actingAs($this->admin);
        $configuracion = route('configuracion.edit');
        $this->get($configuracion)->assertSee('En marcha.')->assertSee('termina antes los que están a medias')->assertDontSee('Cerrar conteo');
        $this->from($configuracion)->followingRedirects()->delete(route('configuracion.conteo.cerrar'))->assertSee('hay productos a medias');

        $abierto = $this->conteo->conteoAbierto($this->aceite);
        $this->conteo->terminar($this->admin, $this->token(), $this->aceite, $abierto->id, $this->conteo->huella($abierto));
        $this->delete(route('configuracion.conteo.cerrar'))->assertRedirect($configuracion);
        $this->get($configuracion)->assertSee('Empezar conteo');
        $this->post(route('configuracion.conteo.empezar'))->assertRedirect($configuracion);
        $this->get(route('inicio'))->assertSee('href="'.route('conteo.index').'"', false);
    }
}
