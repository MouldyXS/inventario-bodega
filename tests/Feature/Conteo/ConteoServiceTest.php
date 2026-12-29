<?php

namespace Tests\Feature\Conteo;

use App\Enums\EstadoConteo;
use App\Enums\MotivoMovimiento;
use App\Models\Conteo;
use App\Models\ConteoAnotacion;
use App\Models\Movimiento;
use App\Models\Producto;
use App\Models\User;
use App\Services\ConteoService;
use App\Services\ExistenciasService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Inventario\PreparaInventario;
use Tests\TestCase;

/**
 * Reglas del conteo de la bodega (docs/superpowers/specs/2026-12-24-conteo-tablet-design.md).
 */
class ConteoServiceTest extends TestCase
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
    }

    private function anotar(int $cantidad, string $caducidad = '2027-03-15', bool $caja = true, ?User $usuario = null, ?string $token = null): ConteoAnotacion
    {
        return $this->conteo->anotar(
            $usuario ?? $this->usuario, $token ?? $this->token(), $this->aceite, $this->conteo->conteoAbierto($this->aceite)?->id,
            ($caja ? $this->caja : $this->botella)->id, $cantidad, $caducidad,
        );
    }

    private function terminar(bool $esAdicional = false, ?string $token = null): Conteo
    {
        $abierto = $this->conteo->conteoAbierto($this->aceite);

        return $this->conteo->terminar($this->usuario, $token ?? $this->token(), $this->aceite, $abierto?->id, $this->conteo->huella($abierto), $esAdicional);
    }

    private function fisica(): int
    {
        return (new ExistenciasService)->consultaProductos()->whereKey($this->aceite->id)->sole()->existencia_fisica;
    }

    public function test_lo_anotado_no_es_existencia_hasta_terminar(): void
    {
        $this->assertSame(EstadoConteo::SinContar, $this->conteo->estado($this->aceite));

        $this->anotar(3);
        $this->anotar(5, caja: false);
        $this->anotar(2, usuario: $this->admin);

        $this->assertSame(EstadoConteo::AMedias, $this->conteo->estado($this->aceite));
        $this->assertSame(0, $this->fisica());
        $this->assertSame('5 cajas x12 y 5 botellas (65 botellas en total)', $this->conteo->total($this->conteo->conteoAbierto($this->aceite), $this->aceite->presentacionBase));

        $conteo = $this->terminar();

        $this->assertSame(EstadoConteo::Contado, $this->conteo->estado($this->aceite));
        $this->assertSame(65, $this->fisica());

        $movimiento = Movimiento::sole();
        $this->assertSame($movimiento->id, $conteo->movimiento_id);
        $this->assertSame(MotivoMovimiento::CargaInicial, $movimiento->motivo);
        $this->assertSame('Conteo en tablet', $movimiento->observacion);
        // Una línea por presentación y caducidad.
        $this->assertSame([5, 5], $movimiento->detalles->pluck('cantidad')->all());
    }

    public function test_el_doble_toque_no_anota_ni_registra_dos_veces(): void
    {
        $token = $this->token();
        $primera = $this->conteo->anotar($this->usuario, $token, $this->aceite, null, $this->caja->id, 3, '2027-03-15');
        $segunda = $this->conteo->anotar($this->usuario, $token, $this->aceite, null, $this->caja->id, 3, '2027-03-15');

        $this->assertTrue($primera->is($segunda));
        $this->assertSame(1, ConteoAnotacion::count());

        $abierto = $this->conteo->conteoAbierto($this->aceite);
        $huella = $this->conteo->huella($abierto);
        $cierre = $this->token();
        $uno = $this->conteo->terminar($this->usuario, $cierre, $this->aceite, $abierto->id, $huella);
        $dos = $this->conteo->terminar($this->usuario, $cierre, $this->aceite, $abierto->id, $huella);

        $this->assertTrue($uno->is($dos));
        $this->assertSame(1, Movimiento::count());
        $this->assertSame(36, $this->fisica());
    }

    public function test_un_token_repetido_con_otros_datos_se_avisa(): void
    {
        $token = $this->token();
        $this->anotar(3, token: $token);

        $this->assertErrorEn('token', fn () => $this->anotar(4, token: $token), 'no se anotó');
        $this->assertErrorEn('token', fn () => $this->anotar(3, usuario: $this->admin, token: $token));
        $this->assertSame(3, (int) ConteoAnotacion::sum('cantidad'));
    }

    public function test_valida_cantidad_presentacion_y_caducidad(): void
    {
        $anotar = fn (int $presentacion, mixed $cantidad, ?string $fecha, ?Producto $producto = null) => fn () => $this->conteo->anotar(
            $this->usuario, $this->token(), $producto ?? $this->aceite, null, $presentacion, $cantidad, $fecha,
        );

        foreach ([0, -1, '2,5', 'x', null, 1_000_001] as $cantidad) {
            $this->assertErrorEn('cantidad', $anotar($this->caja->id, $cantidad, '2027-03-15'));
        }

        $this->assertErrorEn('fecha_caducidad', $anotar($this->caja->id, 1, null), 'aparta el producto');
        $this->assertErrorEn('fecha_caducidad', $anotar($this->caja->id, 1, '2027-02-30'));
        $this->assertErrorEn('fecha_caducidad', $anotar($this->caja->id, 1, 'ayer'));

        $otro = $this->crearProducto('Vinagre');
        $this->assertErrorEn('presentacion_id', $anotar($otro->presentacionBase->id, 1, '2027-03-15'));
        $this->caja->update(['activo' => false]);
        $this->assertErrorEn('presentacion_id', $anotar($this->caja->id, 1, '2027-03-15'));

        $otro->update(['controla_caducidad' => false]);
        $this->assertErrorEn('fecha_caducidad', $anotar($otro->presentacionBase->id, 1, '2027-03-15', $otro));
        $otro->update(['activo' => false]);
        $this->assertErrorEn('conteo', $anotar($otro->presentacionBase->id, 1, null, $otro), 'inactivo');

        $this->assertSame(0, Conteo::count());
    }

    public function test_un_producto_vencido_se_puede_contar(): void
    {
        $this->anotar(1, '2026-01-01');
        $this->terminar();

        $this->assertSame(12, $this->fisica());
    }

    public function test_quitar_corrige_y_sin_anotaciones_vuelve_a_sin_contar(): void
    {
        $anotacion = $this->anotar(3);
        $this->conteo->quitar($this->aceite, $anotacion->id);
        $this->conteo->quitar($this->aceite, $anotacion->id);

        $this->assertSame(EstadoConteo::SinContar, $this->conteo->estado($this->aceite));
        $this->conteo->cerrar($this->admin);
        $this->assertFalse($this->conteo->activo());
    }

    public function test_lo_terminado_no_se_cambia(): void
    {
        $anotacion = $this->anotar(3);
        $viejo = $this->conteo->conteoAbierto($this->aceite);
        $this->terminar();

        $this->assertErrorEn('conteo', fn () => $this->conteo->quitar($this->aceite, $anotacion->id), 'ya se terminó');
        $this->assertErrorEn('conteo', fn () => $this->anotar(1), 'ya está contado');

        // Pantalla que quedó abierta con el conteo anterior: no se suma a «Encontré más».
        $this->conteo->encontrarMas($this->usuario, $this->aceite);
        foreach ([$viejo->id, null] as $visto) {
            $this->assertErrorEn('conteo', fn () => $this->conteo->anotar($this->usuario, $this->token(), $this->aceite, $visto, $this->caja->id, 1, '2027-03-15'), 'cambió');
        }
        $this->assertSame(1, ConteoAnotacion::count());
    }

    public function test_dos_personas_comparten_el_primer_conteo(): void
    {
        // Las dos abrieron la pantalla antes de que hubiera un conteo.
        $this->conteo->anotar($this->usuario, $this->token(), $this->aceite, null, $this->caja->id, 1, '2027-03-15');
        $this->conteo->anotar($this->admin, $this->token(), $this->aceite, null, $this->caja->id, 2, '2027-03-15');

        $this->assertSame(1, Conteo::count());
        $this->assertSame(3, $this->conteo->conteoAbierto($this->aceite)->anotaciones->sum('cantidad'));
    }

    public function test_si_otro_anota_mientras_se_confirma_no_se_termina(): void
    {
        $this->anotar(3);
        $abierto = $this->conteo->conteoAbierto($this->aceite);
        $huella = $this->conteo->huella($abierto);
        $this->anotar(1, usuario: $this->admin);

        $this->assertErrorEn('conteo', fn () => $this->conteo->terminar($this->usuario, $this->token(), $this->aceite, $abierto->id, $huella), 'cambió');
        $this->assertSame(0, Movimiento::count());
    }

    public function test_terminar_en_cero_no_crea_movimiento(): void
    {
        $conteo = $this->terminar();

        $this->assertNull($conteo->movimiento_id);
        $this->assertSame(0, Movimiento::count());
        $this->assertSame(EstadoConteo::Contado, $this->conteo->estado($this->aceite));
        $this->assertErrorEn('conteo', fn () => $this->terminar());
    }

    public function test_encontre_mas_se_suma_a_lo_registrado(): void
    {
        $this->assertErrorEn('conteo', fn () => $this->conteo->encontrarMas($this->usuario, $this->aceite), 'todavía no está contado');

        $this->anotar(3);
        $this->terminar();
        $mas = $this->conteo->encontrarMas($this->usuario, $this->aceite);
        $this->assertTrue($mas->is($this->conteo->encontrarMas($this->admin, $this->aceite)));
        $this->assertSame(EstadoConteo::Contado, $this->conteo->estado($this->aceite));

        $this->anotar(1);
        $this->assertSame(EstadoConteo::AMedias, $this->conteo->estado($this->aceite));
        $this->assertFalse($this->conteo->detieneRecepcion($this->aceite));
        $this->terminar();

        $this->assertSame(48, $this->fisica());
        $this->assertSame(2, Movimiento::count());
    }

    public function test_un_movimiento_por_otra_via_exige_confirmar(): void
    {
        $this->anotar(3);
        $this->recibir($this->caja, 1);
        $this->assertTrue($this->conteo->detieneRecepcion($this->aceite));

        $this->assertErrorEn('es_adicional', fn () => $this->terminar());
        $this->assertSame(12, $this->fisica());

        $this->terminar(esAdicional: true);
        $this->assertSame(48, $this->fisica());
    }

    public function test_recibir_solo_se_detiene_con_el_modo_activo_y_sin_contar(): void
    {
        $this->assertTrue($this->conteo->detieneRecepcion($this->aceite));
        $this->terminar();
        $this->assertFalse($this->conteo->detieneRecepcion($this->aceite));

        $this->conteo->cerrar($this->admin);
        $this->assertFalse($this->conteo->detieneRecepcion($this->crearProducto('Vinagre')));
    }

    public function test_el_modo_lo_cambia_el_administrador_y_no_se_cierra_con_pendientes(): void
    {
        foreach (['empezar', 'cerrar'] as $accion) {
            try {
                $this->conteo->$accion($this->usuario);
                $this->fail('Se esperaba un rechazo.');
            } catch (AuthorizationException) {
                $this->assertTrue($this->conteo->activo());
            }
        }

        $this->anotar(3);
        $this->aceite->update(['activo' => false]);
        $this->assertErrorEn('modo_conteo', fn () => $this->conteo->cerrar($this->admin));
        $this->assertSame([$this->aceite->id], $this->conteo->pendientes()->modelKeys());
    }

    public function test_con_el_modo_apagado_no_se_cuenta(): void
    {
        $this->conteo->cerrar($this->admin);

        $this->assertErrorEn('conteo', fn () => $this->anotar(1), 'no está en marcha');
        $this->assertErrorEn('conteo', fn () => $this->terminar(), 'no está en marcha');
        $this->assertErrorEn('conteo', fn () => $this->conteo->encontrarMas($this->usuario, $this->aceite), 'no está en marcha');
    }

    public function test_el_resumen_cuenta_los_productos_activos_por_estado(): void
    {
        $this->anotar(1);
        $this->crearProducto('Vinagre');
        $this->crearProducto('Sal')->update(['activo' => false]);
        $contado = $this->crearProducto('Azúcar');
        $this->recibir($contado->presentacionBase, 4);

        $this->assertSame(['sin_contar' => 1, 'a_medias' => 1, 'contado' => 1], $this->conteo->resumen());
    }

    public function test_crear_producto_exige_el_permiso_y_crea_la_caja(): void
    {
        $datos = ['categoria_id' => $this->aceite->categoria_id, 'nombre' => 'Fideos 400 g', 'controla_caducidad' => true];

        try {
            $this->conteo->crearProducto($this->usuario, $datos, 'Funda', 'Caja', 20);
            $this->fail('Se esperaba un rechazo.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('productos', ['nombre' => 'Fideos 400 g']);
        }

        $producto = $this->conteo->crearProducto(User::factory()->conPermiso('puede_gestionar_catalogo')->create(), $datos, 'Funda', 'Caja', 20);
        $this->assertSame(['Funda' => 1, 'Caja x20' => 20], $producto->presentaciones->pluck('factor', 'nombre')->all());
    }

    public function test_la_base_garantiza_un_solo_conteo_abierto_y_un_cierre_completo(): void
    {
        $this->anotar(1);

        try {
            Conteo::create(['producto_id' => $this->aceite->id, 'abierto_por' => $this->usuario->id]);
            $this->fail('Se esperaba el índice único.');
        } catch (UniqueConstraintViolationException $e) {
            $this->assertStringContainsString('conteos_abierto_unique', $e->getMessage());
        }

        foreach (['UPDATE conteos SET terminado_at = NOW()', 'UPDATE conteo_anotaciones SET cantidad = 0'] as $sql) {
            try {
                DB::statement($sql);
                $this->fail('Se esperaba el CHECK.');
            } catch (QueryException $e) {
                $this->assertSame(3819, $e->errorInfo[1]);
            }
        }
    }
}
