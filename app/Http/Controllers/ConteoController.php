<?php

namespace App\Http\Controllers;

use App\Enums\EstadoConteo;
use App\Http\Controllers\Concerns\ResponderFragmento;
use App\Models\Categoria;
use App\Models\Producto;
use App\Services\CatalogoService;
use App\Services\ConteoService;
use App\Services\ExistenciasService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Conteo de la bodega desde la tablet. Cuenta cualquier usuario; crear
 * productos requiere gestionar-catalogo (lo comprueban la ruta y el servicio).
 */
class ConteoController extends Controller
{
    use ResponderFragmento;

    public function index(Request $request, ConteoService $conteo, ExistenciasService $existencias): Response
    {
        $busqueda = Str::squish((string) $request->query('q'));
        $estado = EstadoConteo::tryFrom((string) $request->query('estado'));

        $productos = $conteo->conEstado($existencias->consultaProductos())
            ->with(['categoria', 'presentacionBase', 'conteoAbierto.anotaciones.presentacion'])
            ->where('productos.activo', true)
            ->when($busqueda !== '', fn (Builder $query) => $query->buscar($busqueda))
            ->when($estado, fn (Builder $query) => $conteo->filtrarEstado($query, $estado))
            // Lo que quedó a medias, primero.
            ->orderByRaw("conteo_estado = 'a_medias' DESC")
            ->orderBy('productos.nombre')
            ->orderBy('productos.id')
            ->paginate(50)
            ->withQueryString();

        return $this->fragmento($request, view('conteo.index', [
            'productos' => $productos,
            'resumen' => $conteo->resumen(),
            'busqueda' => $busqueda,
            'estado' => $estado,
            'conteo' => $conteo,
        ]));
    }

    public function show(Request $request, Producto $producto, ConteoService $conteo, ExistenciasService $existencias): View|RedirectResponse
    {
        $abierto = $conteo->conteoAbierto($producto);

        if (! $producto->activo && $abierto === null) {
            return redirect()->route('conteo.index')->with('status', 'Ese producto está inactivo.');
        }

        $producto->load(['categoria', 'presentaciones']);
        $yaContado = $conteo->yaContado($producto);

        return view('conteo.show', [
            'producto' => $producto,
            'presentaciones' => $producto->presentaciones->where('activo', true)->values(),
            'base' => $producto->presentaciones->firstWhere('es_base', true),
            'abierto' => $abierto,
            'estado' => $conteo->estado($producto),
            'yaContado' => $yaContado,
            // Contado y sin «Encontré más» abierto: no hay nada que anotar.
            'anotando' => $abierto !== null || ! $yaContado,
            'existencia' => $existencias->consultaProductos()->whereKey($producto->id)->sole()->existencia_fisica,
            'total' => $abierto?->anotaciones->isNotEmpty() ? $conteo->total($abierto, (string) $producto->presentacionBase?->nombre) : null,
            'token' => $this->token($request),
        ]);
    }

    public function anotar(Request $request, Producto $producto, ConteoService $conteo): RedirectResponse
    {
        $anotacion = $conteo->anotar(
            $request->user(),
            (string) $request->string('token'),
            $producto,
            $request->integer('conteo_id') ?: null,
            $request->integer('presentacion_id'),
            $request->input('cantidad'),
            $request->filled('fecha_caducidad') ? (string) $request->string('fecha_caducidad') : null,
        );

        return redirect()->route('conteo.show', $producto)
            ->with('status', "Anotado: {$anotacion->cantidad} {$anotacion->presentacion->nombre}.")
            // La siguiente anotación suele ser igual salvo en la cantidad.
            ->with('anterior', ['presentacion_id' => $anotacion->presentacion_id, 'fecha_caducidad' => $anotacion->fecha_caducidad?->toDateString()]);
    }

    public function quitar(Producto $producto, int $anotacion, ConteoService $conteo): RedirectResponse
    {
        $conteo->quitar($producto, $anotacion);

        return redirect()->route('conteo.show', $producto)->with('status', 'Anotación quitada.');
    }

    public function encontrarMas(Request $request, Producto $producto, ConteoService $conteo): RedirectResponse
    {
        $conteo->encontrarMas($request->user(), $producto);

        return redirect()->route('conteo.show', $producto);
    }

    /** Muestra el total antes de terminar. */
    public function confirmar(Request $request, Producto $producto, ConteoService $conteo): View|RedirectResponse
    {
        $abierto = $conteo->conteoAbierto($producto);
        $yaContado = $conteo->yaContado($producto);

        if ($abierto === null && $yaContado) {
            // Lo terminó otra persona: se conserva el aviso que traiga la petición anterior.
            $request->session()->reflash();

            return redirect()->route('conteo.show', $producto);
        }

        return view('conteo.terminar', [
            'producto' => $producto->load(['categoria', 'presentacionBase']),
            'abierto' => $abierto,
            'lineas' => $abierto === null ? collect() : $conteo->agrupado($abierto),
            'total' => $abierto?->anotaciones->isNotEmpty() ? $conteo->total($abierto, (string) $producto->presentacionBase?->nombre) : null,
            'huella' => $conteo->huella($abierto),
            // Regla 9: hubo movimientos por otra vía durante el primer conteo.
            'pedirAdicional' => $yaContado && ! $abierto->adicional && $abierto->anotaciones->isNotEmpty(),
            'token' => (string) Str::uuid(),
        ]);
    }

    public function terminar(Request $request, Producto $producto, ConteoService $conteo): RedirectResponse
    {
        $terminado = $conteo->terminar(
            $request->user(),
            (string) $request->string('token'),
            $producto,
            $request->integer('conteo_id') ?: null,
            (string) $request->string('huella'),
            $request->boolean('es_adicional'),
        );

        if ($request->input('volver') === 'recepcion') {
            return redirect()->route('recepciones.create', ['producto' => $producto->id])
                ->with('status', 'Conteo cerrado en cero. Ya puedes registrar lo que llegó.');
        }

        return redirect()->route('conteo.index')->with('status', $terminado->movimiento_id === null
            ? "{$producto->nombre}: conteo cerrado sin sumar existencias."
            : "{$producto->nombre}: contado y registrado en el inventario.");
    }

    public function crear(Request $request): View
    {
        return view('conteo.crear', [
            'categorias' => Categoria::orderBy('nombre')->get(),
            'nombre' => Str::squish((string) $request->query('nombre')),
        ]);
    }

    public function guardar(Request $request, ConteoService $conteo, CatalogoService $catalogo): RedirectResponse
    {
        $request->merge(collect(['nombre', 'marca', 'nombre_presentacion_base', 'nombre_caja'])
            ->mapWithKeys(fn (string $campo) => [$campo => Str::squish((string) $request->input($campo)) ?: null])
            ->all());

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:150'],
            'marca' => ['nullable', 'string', 'max:100'],
            'categoria_id' => ['required', 'integer', 'exists:categorias,id'],
            'nombre_presentacion_base' => ['required', 'string', 'max:50'],
            // Se le añade « x» y hasta 7 cifras: cabe en los 50 caracteres de la presentación.
            'nombre_caja' => ['nullable', 'required_with:unidades_caja', 'string', 'max:40'],
            'unidades_caja' => ['nullable', 'integer', 'min:2', 'max:1000000'],
        ], [
            'nombre.required' => 'Escribe el nombre del producto.',
            'categoria_id.required' => 'Elige una categoría.',
            'nombre_presentacion_base.required' => 'Escribe cómo se llama la unidad suelta (por ejemplo, Botella).',
            'nombre_caja.required_with' => 'Escribe cómo se llama (por ejemplo, Caja).',
            'unidades_caja.integer' => 'Las unidades deben ser un número entero.',
            'unidades_caja.min' => 'Una caja o paquete trae al menos 2 unidades.',
        ]);

        // «Caja x12» no puede llamarse igual que la unidad suelta.
        if (isset($datos['unidades_caja'])
            && Str::lower(Str::ascii("{$datos['nombre_caja']} x{$datos['unidades_caja']}")) === Str::lower(Str::ascii($datos['nombre_presentacion_base']))) {
            throw ValidationException::withMessages(['nombre_presentacion_base' => 'Escribe el nombre de la unidad suelta, no el de la caja.']);
        }

        if (! $request->boolean('confirmar_duplicado')) {
            $duplicados = $catalogo->posiblesDuplicados($datos['nombre'], $datos['marca']);

            if ($duplicados->isNotEmpty()) {
                return back()->withInput()->with('duplicados', $duplicados->map->only(['id', 'nombre', 'marca', 'activo'])->all());
            }
        }

        $producto = $conteo->crearProducto(
            $request->user(),
            [
                'nombre' => $datos['nombre'],
                'marca' => $datos['marca'],
                'categoria_id' => $datos['categoria_id'],
                'controla_caducidad' => $request->boolean('controla_caducidad'),
            ],
            $datos['nombre_presentacion_base'],
            $datos['nombre_caja'],
            isset($datos['unidades_caja']) ? (int) $datos['unidades_caja'] : null,
        );

        return redirect()->route('conteo.show', $producto)->with('status', 'Producto creado. Anota lo que encuentres.');
    }

    /**
     * Un token por formulario mostrado; se conserva al corregir un error, salvo
     * que el error sea el propio token.
     */
    private function token(Request $request): string
    {
        $rechazado = $request->session()->get('errors')?->has('token') ?? false;

        return $rechazado ? (string) Str::uuid() : old('token', (string) Str::uuid());
    }
}
