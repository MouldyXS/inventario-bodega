<?php

namespace App\Http\Controllers;

use App\Enums\EstadoCaducidad;
use App\Http\Controllers\Concerns\ResponderFragmento;
use App\Models\Categoria;
use App\Models\Presentacion;
use App\Models\Producto;
use App\Services\ConfiguracionService;
use App\Services\ConteoService;
use App\Services\ExistenciasService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Consulta de existencias (Requerimientos §9.3). Todo se calcula a partir del
 * historial de movimientos (§5.4).
 */
class InventarioController extends Controller
{
    use ResponderFragmento;

    /** Filtros de un toque (§9.3). */
    private const VER = ['acaban', 'por_vencer', 'agotados'];

    public function index(Request $request, ExistenciasService $existencias, ConfiguracionService $configuracion, ConteoService $conteo): Response
    {
        $busqueda = Str::squish((string) $request->query('q'));
        $categoriaId = $request->integer('categoria') ?: null;
        $estado = in_array($request->query('estado'), ['activos', 'inactivos', 'todos'], true)
            ? $request->query('estado')
            : 'activos';
        $ver = in_array($request->query('ver'), self::VER, true) ? $request->query('ver') : '';
        // Decisión I3: el indicador "Bajo el mínimo" del panel lleva aquí. Se admite también el enlace antiguo.
        $ver = $ver === '' && $request->boolean('bajo_minimo') ? 'acaban' : $ver;
        $diasAlerta = $configuracion->diasAlertaCaducidad();

        $productos = ($ver === 'acaban' ? $existencias->consultaBajoMinimo() : $existencias->consultaProductos())
            ->when($ver === 'por_vencer', fn (Builder $query) => $query->whereIn('productos.id', $existencias
                ->consultaCaducidad($diasAlerta, [EstadoCaducidad::Vencido, EstadoCaducidad::Proximo])
                ->reorder()
                ->select('lotes.producto_id')))
            ->when($ver === 'agotados', fn (Builder $query) => $query->whereRaw('COALESCE(e.disponible, 0) <= 0'))
            // Lo que falta contar no está agotado: todavía no se sabe cuánto hay.
            ->when($ver === 'agotados' && $conteo->activo(), fn (Builder $query) => $conteo->soloContados($query))
            // Con el conteo en marcha, lo que falta contar no se muestra como cero.
            ->when($conteo->activo(), fn (Builder $query) => $conteo->conEstado($query))
            ->with(['categoria', 'presentacionBase'])
            ->when($busqueda !== '', fn (Builder $query) => $query->buscar($busqueda))
            ->when($categoriaId, fn (Builder $query) => $query->where('productos.categoria_id', $categoriaId))
            ->when($estado !== 'todos', fn (Builder $query) => $query->where('productos.activo', $estado === 'activos'))
            ->orderBy('productos.nombre')
            ->paginate(25)
            ->withQueryString();

        $lotes = $existencias->lotesDeProductos($productos->pluck('id')->all());

        return $this->fragmento($request, view('inventario.index', [
            'productos' => $productos,
            'lotes' => $lotes->groupBy('producto_id'),
            'porLote' => $existencias->porPresentacionDeLotes($lotes->pluck('id')->all()),
            'presentaciones' => Presentacion::whereIn('producto_id', $productos->pluck('id'))->get()->keyBy('id'),
            'existencias' => $existencias,
            'diasAlerta' => $diasAlerta,
            'categorias' => $this->esFragmento($request) ? collect() : Categoria::orderBy('nombre')->get(),
            'busqueda' => $busqueda,
            'categoriaId' => $categoriaId,
            'estado' => $estado,
            'ver' => $ver,
        ]));
    }

    public function show(Request $request, Producto $producto, ExistenciasService $existencias, ConfiguracionService $configuracion, ConteoService $conteo): View
    {
        $producto->load(['categoria', 'presentaciones']);
        $incluirAgotados = $request->boolean('agotados');

        $lotes = $existencias->lotes($producto, $incluirAgotados);
        $porLote = $existencias->porLoteYPresentacion($producto)->groupBy('lote_id');
        $totales = $existencias->consultaProductos()->whereKey($producto->id)->sole();

        return view('inventario.show', [
            'producto' => $producto,
            'faltaContar' => $conteo->activo() && ! $conteo->yaContado($producto) ? $conteo->estado($producto) : null,
            'lotes' => $lotes,
            'porLote' => $porLote,
            'presentaciones' => $producto->presentaciones->keyBy('id'),
            'base' => $producto->presentaciones->firstWhere('es_base', true),
            'existenciaFisica' => $totales->existencia_fisica,
            'existenciaDisponible' => $totales->existencia_disponible,
            'existencias' => $existencias,
            'diasAlerta' => $configuracion->diasAlertaCaducidad(),
            'incluirAgotados' => $incluirAgotados,
        ]);
    }
}
