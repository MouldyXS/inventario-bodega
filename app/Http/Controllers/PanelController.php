<?php

namespace App\Http\Controllers;

use App\Enums\EstadoCaducidad;
use App\Models\DetalleMovimiento;
use App\Models\Presentacion;
use App\Services\ConfiguracionService;
use App\Services\ConteoService;
use App\Services\ExistenciasService;
use App\Services\RespaldoService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Inicio: qué hay que hacer hoy (Requerimientos RF-10, §9.1). Cada aviso nombra el producto y lleva a resolverlo.
 */
class PanelController extends Controller
{
    /** Avisos por bloque: los más urgentes. El resto está a un toque, en la lista completa. */
    private const POR_BLOQUE = 3;

    public function __invoke(Request $request, ExistenciasService $existencias, ConfiguracionService $configuracion, ConteoService $conteo, RespaldoService $respaldo): View
    {
        $diasAlerta = $configuracion->diasAlertaCaducidad();
        $estadoRespaldo = $respaldo->estado();

        // Por fecha: lo que lleva más tiempo vencido va primero.
        $porVencer = $existencias->consultaCaducidad($diasAlerta, [EstadoCaducidad::Vencido, EstadoCaducidad::Proximo]);
        $lotes = (clone $porVencer)->with('producto')->limit(self::POR_BLOQUE)->get();

        // Con el conteo en marcha, lo que falta contar no se está acabando: todavía no se sabe cuánto hay.
        $bajoMinimo = $existencias->consultaBajoMinimo()
            ->when($conteo->activo(), fn (Builder $consulta) => $conteo->soloContados($consulta));

        return view('inicio', [
            // Decisión K3: solo el administrador ve el aviso de copia atrasada o ausente.
            'avisoRespaldo' => $request->user()->can('administrar') && $estadoRespaldo['atrasado'] ? $estadoRespaldo : null,
            'modoConteo' => $conteo->activo(),
            'diasAlerta' => $diasAlerta,
            'lotes' => $lotes,
            'totalLotes' => $porVencer->count(),
            'porLote' => $existencias->porPresentacionDeLotes($lotes->pluck('id')->all()),
            'presentaciones' => Presentacion::whereIn('producto_id', $lotes->pluck('producto_id')->unique())->get()->keyBy('id'),
            // Primero los agotados y después los que están más lejos de su mínimo.
            'seAcaban' => (clone $bajoMinimo)->with('presentacionBase')
                ->orderByRaw('COALESCE(e.disponible, 0) > 0, COALESCE(e.disponible, 0) / productos.stock_minimo')
                ->orderBy('productos.nombre')
                ->limit(self::POR_BLOQUE)
                ->get(),
            'totalSeAcaban' => $bajoMinimo->count(),
            // Decisión I2: lo último que se registró, aunque haya ocurrido antes.
            'ultimo' => DetalleMovimiento::with(['movimiento.usuario', 'producto', 'presentacion'])
                ->join('movimientos', 'movimientos.id', '=', 'detalles_movimiento.movimiento_id')
                ->orderByDesc('movimientos.created_at')
                ->orderByDesc('movimientos.id')
                ->orderByDesc('detalles_movimiento.id')
                ->select('detalles_movimiento.*')
                ->first(),
        ]);
    }
}
