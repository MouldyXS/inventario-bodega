<?php

namespace App\Http\Controllers;

use App\Enums\MotivoMovimiento;
use App\Enums\TipoMovimiento;
use App\Http\Controllers\Concerns\BuscaProducto;
use App\Models\Lote;
use App\Models\Movimiento;
use App\Models\Presentacion;
use App\Models\Producto;
use App\Services\ConfiguracionService;
use App\Services\ConteoService;
use App\Services\ExistenciasService;
use App\Services\InventarioService;
use App\Services\PlanApertura;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Salidas de mercancía (Requerimientos RF-06, RF-07, §9.5). Un producto por
 * salida, de uno o varios lotes; si faltan unidades sueltas, se abren las cajas
 * en la misma operación, después de mostrarlo.
 */
class SalidaController extends Controller
{
    use BuscaProducto;

    public function create(Request $request, ExistenciasService $existencias, ConfiguracionService $configuracion, ConteoService $conteo): View|RedirectResponse
    {
        $producto = $request->filled('producto')
            ? Producto::with('presentaciones')->findOrFail($request->integer('producto'))
            : null;

        if ($producto === null) {
            return $this->buscarProducto($request, 'salidas.create', 'Nueva salida', conExistencias: true);
        }

        $lotes = $existencias->lotes($producto);
        $porLote = $existencias->porLoteYPresentacion($producto)->groupBy('lote_id');
        $presentaciones = $producto->presentaciones->keyBy('id');
        $vigentes = $lotes->reject(fn (Lote $lote) => $existencias->estaVencido($lote))->values();

        // Desde una alerta de caducidad se llega con el motivo "vencido" ya elegido.
        $motivo = MotivoMovimiento::tryFrom((string) old('motivo', (string) $request->query('motivo')));
        $motivo = in_array($motivo, MotivoMovimiento::paraTipo(TipoMovimiento::Salida), true) ? $motivo : MotivoMovimiento::VentaEntrega;

        // Tras un error, lo escrito vuelve a cada casilla con su mensaje.
        $escrito = collect(array_values((array) old('lineas', [])))->filter(fn ($linea) => is_array($linea))
            ->mapWithKeys(fn (array $linea, int $i) => [($linea['lote_id'] ?? '').'|'.($linea['presentacion_id'] ?? '') => (object) [
                'cantidad' => $linea['cantidad'] ?? '',
                'error' => $request->session()->get('errors')?->first("lineas.$i.*") ?: '',
            ]]);

        return view('salidas.form', [
            'producto' => $producto,
            'base' => $presentaciones->firstWhere('es_base', true),
            'vigentes' => $vigentes,
            'vencidos' => $lotes->diff($vigentes)->values(),
            'lotes' => $lotes,
            'faltaContar' => $conteo->activo() && ! $conteo->yaContado($producto) ? $conteo->estado($producto) : null,
            'porLote' => $porLote,
            'presentaciones' => $presentaciones,
            'presentacionInicial' => $request->integer('presentacion') ?: null,
            // RF-07: el primer lote vigente en orden FEFO se señala; solo viene elegido si no hay otro entre los que elegir.
            'recomendadoId' => $vigentes->first()?->id,
            'elegidos' => $this->lotesElegidos($request, $motivo, $lotes, $vigentes, $escrito->keys()),
            'escrito' => $escrito,
            'aperturas' => $this->aperturas($porLote, $presentaciones, $escrito),
            'existencias' => $existencias,
            'diasAlerta' => $configuracion->diasAlertaCaducidad(),
            'motivos' => MotivoMovimiento::paraTipo(TipoMovimiento::Salida),
            'motivo' => $motivo,
            'token' => old('token', (string) Str::uuid()),
        ]);
    }

    /**
     * Lotes que vienen marcados: los que se habían escrito, el del enlace o el único que se puede elegir.
     *
     * @param  Collection<int, Lote>  $lotes
     * @param  Collection<int, Lote>  $vigentes
     * @param  Collection<int, string>  $escritos  "lote_id|presentacion_id".
     * @return list<int>
     */
    private function lotesElegidos(Request $request, MotivoMovimiento $motivo, Collection $lotes, Collection $vigentes, Collection $escritos): array
    {
        if ($escritos->isNotEmpty()) {
            return $escritos->map(fn (string $par) => (int) explode('|', $par)[0])->unique()->values()->all();
        }

        $permitidos = match ($motivo) {
            MotivoMovimiento::Vencido => $lotes->diff($vigentes),
            MotivoMovimiento::Danado => $lotes,
            default => $vigentes,
        };
        $pedido = $permitidos->firstWhere('id', $request->integer('lote'));

        return array_filter([$pedido?->id ?? ($permitidos->count() === 1 ? $permitidos->first()->id : null)]);
    }

    /**
     * Lo que habría que abrir para lo escrito, con las existencias de ahora. La pantalla lo recalcula al cambiar algo;
     * sin JavaScript es lo que se confirma al volver a enviar.
     *
     * @param  Collection<int, Collection<int, object>>  $porLote
     * @param  Collection<int, Presentacion>  $presentaciones
     * @param  Collection<string, object>  $escrito
     * @return list<array{lote_id: int, presentacion_id: int, cantidad: int}>
     */
    private function aperturas(Collection $porLote, Collection $presentaciones, Collection $escrito): array
    {
        $aperturas = [];
        $retiros = [];

        foreach ($escrito as $par => $linea) {
            [$loteId, $presentacionId] = array_map('intval', explode('|', $par));
            $retiros[$loteId][$presentacionId] = (int) $linea->cantidad;
        }

        foreach ($retiros as $loteId => $retiro) {
            $plan = PlanApertura::calcular(
                $porLote->get($loteId, collect())->pluck('cantidad', 'presentacion_id')->all(),
                $presentaciones->pluck('factor', 'id')->all(),
                $presentaciones->firstWhere('es_base', true)->id,
                $retiro,
            );

            foreach ($plan ?? [] as $presentacionId => $cantidad) {
                $aperturas[] = ['lote_id' => $loteId, 'presentacion_id' => $presentacionId, 'cantidad' => $cantidad];
            }
        }

        return $aperturas;
    }

    public function store(Request $request, InventarioService $inventario): RedirectResponse
    {
        // Las casillas vacías o en cero se ignoran.
        $request->merge(['lineas' => array_values(array_filter(
            (array) $request->input('lineas', []),
            fn ($linea) => is_array($linea) && ! in_array(trim((string) ($linea['cantidad'] ?? '')), ['', '0'], true),
        ))]);

        $datos = $request->validate([
            'producto_id' => ['required', 'integer', 'exists:productos,id'],
            'token' => ['required', 'uuid'],
            // Sin fecha, la salida ocurre ahora.
            'fecha' => ['nullable', 'date'],
            'motivo' => ['required', Rule::enum(MotivoMovimiento::class)->only(MotivoMovimiento::paraTipo(TipoMovimiento::Salida))],
            'observacion' => ['nullable', 'string', 'max:2000'],
            'lineas' => ['required', 'array', 'min:1', 'max:50'],
            'lineas.*.lote_id' => ['required', 'integer'],
            'lineas.*.presentacion_id' => ['required', 'integer'],
            'lineas.*.cantidad' => ['required', 'integer', 'min:1', 'max:1000000'],
            'aperturas' => ['nullable', 'array', 'max:200'],
            'aperturas.*.lote_id' => ['required', 'integer'],
            'aperturas.*.presentacion_id' => ['required', 'integer'],
            'aperturas.*.cantidad' => ['required', 'integer', 'min:1', 'max:1000000'],
        ], [
            'motivo.required' => 'Elige el motivo de la salida.',
            'lineas.required' => 'Elige el lote y pon cuánto sacas.',
            'lineas.*.lote_id.required' => 'Elige el lote.',
            'lineas.*.cantidad.integer' => 'La cantidad debe ser un número entero.',
            'lineas.*.cantidad.min' => 'La cantidad debe ser mayor que cero.',
        ]);

        $resultado = $inventario->registrarSalida(
            $request->user(),
            $datos['token'],
            Producto::findOrFail($datos['producto_id']),
            Carbon::parse($datos['fecha'] ?? now()),
            MotivoMovimiento::from($datos['motivo']),
            $datos['lineas'],
            $datos['observacion'] ?? null,
            array_values($datos['aperturas'] ?? []),
        );

        $destino = redirect()->route('salidas.hecha', $resultado->movimiento);

        return $resultado->reenvio
            ? $destino->with('status', 'Esta salida ya estaba registrada: no se registró de nuevo.')
            : $destino;
    }

    /** Lo que se acaba de retirar, lo que queda y «Deshacer» para quien puede revertir. */
    public function hecha(Movimiento $movimiento, ExistenciasService $existencias, InventarioService $inventario): View
    {
        abort_unless($movimiento->tipo === TipoMovimiento::Salida, 404);

        $movimiento->load(['detalles.lote', 'detalles.presentacion', 'reversion']);
        $producto = $existencias->consultaProductos()->with('presentacionBase')->findOrFail($movimiento->detalles->first()->producto_id);

        return view('salidas.hecha', [
            'movimiento' => $movimiento,
            'producto' => $producto,
            'aperturas' => $inventario->aperturasDe($movimiento),
            'token' => (string) Str::uuid(),
        ]);
    }
}
