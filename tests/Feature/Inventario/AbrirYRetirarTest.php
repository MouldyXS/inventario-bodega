<?php

namespace Tests\Feature\Inventario;

use App\Enums\MotivoMovimiento;
use App\Enums\TipoMovimiento;
use App\Models\Lote;
use App\Models\Movimiento;
use App\Models\Presentacion;
use App\Models\User;
use App\Services\PlanApertura;
use App\Services\ResultadoMovimiento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * Abrir cajas y retirar en una sola operación (diseño «Uso diario con menos toques», parte 1).
 */
class AbrirYRetirarTest extends TestCase
{
    use PreparaInventario, RefreshDatabase;

    private Lote $lote;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararInventario();
        $this->lote = $this->recibir($this->caja, 4);
    }

    /**
     * @param  list<array{0: Presentacion, 1: int}>  $lineas
     * @param  list<array{0: Presentacion, 1: int}>|null  $aperturas
     */
    private function retirar(array $lineas, ?array $aperturas, ?string $token = null, MotivoMovimiento $motivo = MotivoMovimiento::VentaEntrega): ResultadoMovimiento
    {
        $filas = fn (array $pares) => array_map(fn (array $par) => ['lote_id' => $this->lote->id, 'presentacion_id' => $par[0]->id, 'cantidad' => $par[1]], $pares);

        return $this->inventario->registrarSalida($this->usuario, $token ?? $this->token(), $this->aceite, now(), $motivo,
            $filas($lineas), aperturas: $aperturas === null ? null : $filas($aperturas));
    }

    private function assertExistencias(int $cajas, int $botellas): void
    {
        $this->assertSame([$cajas, $botellas], [$this->existencia($this->lote, $this->caja), $this->existencia($this->lote, $this->botella)]);
    }

    public function test_abre_las_cajas_necesarias_y_retira(): void
    {
        $salida = $this->retirar([[$this->botella, 15]], [[$this->caja, 2]])->movimiento;

        $this->assertExistencias(2, 9);
        $this->assertSame(TipoMovimiento::Salida, $salida->tipo);
        $this->assertCount(1, $salida->detalles);

        // En el historial quedan los dos movimientos, y la apertura se reconoce desde la salida.
        $apertura = Movimiento::where('tipo', TipoMovimiento::Conversion)->sole();
        $this->assertSame([-2, 24], $apertura->detalles->pluck('cantidad')->all());
        $this->assertSame([$apertura->id], $this->inventario->aperturasDe($salida)->pluck('id')->all());
        $this->assertTrue($apertura->fecha->eq($salida->fecha));
    }

    public function test_usa_primero_las_sueltas_y_no_abre_las_cajas_que_se_sacan_cerradas(): void
    {
        $this->inventario->registrarConversion($this->usuario, $this->token(), $this->lote, now(), $this->caja->id, 1, $this->botella->id);

        $this->retirar([[$this->botella, 12]], []);
        $this->assertExistencias(3, 0);

        $this->retirar([[$this->caja, 2], [$this->botella, 5]], [[$this->caja, 1]]);
        $this->assertExistencias(0, 7);
    }

    public function test_abre_antes_la_presentacion_mas_pequena(): void
    {
        $paquete = $this->aceite->presentaciones()->create(['nombre' => 'Paquete x6', 'factor' => 6]);
        $this->recibir($paquete, 1);

        $salida = $this->retirar([[$this->botella, 10]], [[$paquete, 1], [$this->caja, 1]])->movimiento;

        $this->assertExistencias(3, 8);
        $this->assertSame(0, $this->existencia($this->lote, $paquete));
        $this->assertCount(2, $this->inventario->aperturasDe($salida));
    }

    public function test_si_no_alcanza_no_registra_nada_y_dice_cuanto_hay(): void
    {
        $this->assertErrorEn('lineas.0.cantidad', fn () => $this->retirar([[$this->botella, 49]], [[$this->caja, 4]]), 'No alcanza: en el lote L1 hay 48 botellas en total.');
        $this->assertErrorEn('lineas.0.cantidad', fn () => $this->retirar([[$this->caja, 5]], []), 'Solo hay 4 cajas x12');
        $this->assertSame(1, Movimiento::count());
    }

    public function test_sin_confirmar_lo_que_se_abre_no_registra_nada(): void
    {
        foreach ([[], [[$this->caja, 1]], [[$this->caja, 3]]] as $confirmado) {
            $this->assertErrorEn('aperturas', fn () => $this->retirar([[$this->botella, 15]], $confirmado), 'hay que abrir 2 cajas x12 del lote L1');
        }

        $this->retirar([[$this->botella, 1]], [[$this->caja, 1]]);
        // Alguien ya abrió la caja mientras se rellenaba el formulario.
        $this->assertErrorEn('aperturas', fn () => $this->retirar([[$this->botella, 5]], [[$this->caja, 1]]), 'ya no hace falta abrir nada');
        $this->assertExistencias(3, 11);
    }

    public function test_quien_no_usa_aperturas_sigue_como_antes(): void
    {
        $this->assertErrorEn('lineas.0.cantidad', fn () => $this->retirar([[$this->botella, 1]], null), 'No hay botellas en el lote L1.');
        $this->assertExistencias(4, 0);
    }

    public function test_un_reenvio_no_repite_ni_la_apertura_ni_la_salida(): void
    {
        $token = $this->token();
        $primera = $this->retirar([[$this->botella, 15]], [[$this->caja, 2]], $token);
        $segunda = $this->retirar([[$this->botella, 15]], [[$this->caja, 2]], $token);

        $this->assertFalse($primera->reenvio);
        $this->assertTrue($segunda->reenvio);
        $this->assertSame($primera->movimiento->id, $segunda->movimiento->id);
        $this->assertSame(3, Movimiento::count());
        $this->assertExistencias(2, 9);
    }

    public function test_un_fallo_al_guardar_la_salida_deshace_tambien_la_apertura(): void
    {
        Movimiento::creating(function (Movimiento $movimiento) {
            if ($movimiento->tipo === TipoMovimiento::Salida) {
                throw new \RuntimeException('Fallo simulado');
            }
        });

        try {
            $this->retirar([[$this->botella, 15]], [[$this->caja, 2]]);
            $this->fail('Debía fallar.');
        } catch (\RuntimeException) {
            $this->assertSame(1, Movimiento::count());
            $this->assertExistencias(4, 0);
        } finally {
            Movimiento::flushEventListeners();
            Movimiento::clearBootedModels();
        }
    }

    public function test_un_lote_vencido_solo_se_abre_con_motivo_vencido_o_danado(): void
    {
        $this->lote = $this->recibir($this->caja, 1, 'VIEJO', '2026-10-01');

        $this->assertErrorEn('lineas.0.lote_id', fn () => $this->retirar([[$this->botella, 5]], [[$this->caja, 1]]), 'está vencido');
        $this->assertSame(2, Movimiento::count());

        $this->retirar([[$this->botella, 5]], [[$this->caja, 1]], motivo: MotivoMovimiento::Vencido);
        $this->assertExistencias(0, 7);
    }

    public function test_deshacer_devuelve_las_sueltas_y_la_caja_sigue_abierta(): void
    {
        $salida = $this->retirar([[$this->botella, 15]], [[$this->caja, 2]])->movimiento;

        $this->inventario->revertir(User::factory()->admin()->create(), $this->token(), $salida, 'Me equivoqué');

        $this->assertExistencias(2, 24);
        $this->assertSame(48, $this->existenciaBase($this->lote));
    }

    /** La pantalla (resources/js/apertura.js) y el servidor tienen que calcular lo mismo. */
    public function test_la_pantalla_calcula_lo_mismo_que_el_servidor(): void
    {
        mt_srand(28122026);
        $casos = [];

        for ($n = 0; $n < 2000; $n++) {
            $filas = [['id' => 7, 'factor' => 1, 'base' => true, 'saldo' => mt_rand(0, 15), 'retiro' => mt_rand(0, 90)]];
            foreach (array_slice([[3, 6], [9, 12], [2, 12], [5, 30]], mt_rand(0, 3)) as [$id, $factor]) {
                $filas[] = ['id' => $id, 'factor' => $factor, 'base' => false, 'saldo' => mt_rand(0, 4), 'retiro' => mt_rand(0, 2)];
            }
            $casos[] = $filas;
        }

        $archivo = tempnam(sys_get_temp_dir(), 'casos');
        file_put_contents($archivo, json_encode($casos));
        $guion = 'import { readFileSync } from "node:fs"; import { calcularApertura } from "./resources/js/apertura.js";'
            .'console.log(JSON.stringify(JSON.parse(readFileSync(process.argv[1], "utf8")).map(calcularApertura)));';
        $proceso = Process::path(base_path())->run(['node', '--input-type=module', '-e', $guion, $archivo]);
        unlink($archivo);
        $this->assertTrue($proceso->successful(), $proceso->errorOutput());

        foreach (json_decode($proceso->output(), true) as $n => $pantalla) {
            $filas = collect($casos[$n]);
            $servidor = PlanApertura::calcular($filas->pluck('saldo', 'id')->all(), $filas->pluck('factor', 'id')->all(), 7, $filas->pluck('retiro', 'id')->all());
            $this->assertSame($servidor, $pantalla === null ? null : collect($pantalla)->pluck('cantidad', 'id')->all(), json_encode($casos[$n]));
        }
    }
}
