<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ValidaImagen;
use App\Models\Producto;
use App\Services\CatalogoService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Apartado Imágenes (§9.12): cola de productos activos sin foto. El administrador busca el nombre en
 * la web, pega la foto y pasa al siguiente. El servidor nunca descarga nada de internet.
 */
class ImagenesController extends Controller
{
    use ValidaImagen;

    public function index(Request $request): Response
    {
        $pendientes = $this->pendientes();
        $producto = $pendientes->firstWhere('id', $request->integer('producto')) ?? $pendientes->first();

        return response()->view('imagenes.index', [
            'pendientes' => $pendientes,
            'total' => Producto::where('activo', true)->count(),
            'producto' => $producto?->load('categoria'),
            'siguiente' => $producto ? $this->siguiente($pendientes, $producto) : null,
            'busqueda' => $producto ? $this->textoDeBusqueda($producto) : '',
        ])
            // Al abrir Google no se envía la dirección privada del sistema.
            ->header('Referrer-Policy', 'same-origin');
    }

    public function store(Request $request, Producto $producto, CatalogoService $catalogo): RedirectResponse
    {
        // Una pestaña vieja no debe reemplazar una foto que ya se puso; eso se hace en la ficha.
        if ($producto->imagen !== null) {
            return redirect()->route('imagenes.index')
                ->with('aviso', "{$producto->nombre} ya tiene foto. Para cambiarla, entra a su ficha.");
        }

        $siguiente = $this->siguiente($this->pendientes(), $producto);

        $catalogo->cambiarImagen($request->user(), $producto, $this->imagenValidada($request));

        return redirect()->route('imagenes.index', $siguiente ? ['producto' => $siguiente->id] : [])
            ->with('guardada', ['id' => $producto->id, 'nombre' => $producto->nombre, 'version' => $producto->imagen]);
    }

    /**
     * Deshacer: quita la foto recién puesta, solo si nadie la cambió después.
     */
    public function destroy(Request $request, Producto $producto, CatalogoService $catalogo): RedirectResponse
    {
        if ($producto->imagen === null || $producto->imagen !== $request->input('version')) {
            return redirect()->route('imagenes.index')
                ->with('aviso', "La foto de {$producto->nombre} cambió después; no se quitó.");
        }

        $catalogo->quitarImagen($request->user(), $producto);

        return redirect()->route('imagenes.index', ['producto' => $producto->id])
            ->with('status', "Foto de {$producto->nombre} quitada.");
    }

    /**
     * @return Collection<int, Producto>
     */
    private function pendientes(): Collection
    {
        return Producto::where('activo', true)->whereNull('imagen')
            ->orderBy('nombre')->orderBy('id')
            ->get(['id', 'nombre', 'marca', 'categoria_id', 'imagen', 'activo']);
    }

    /**
     * El que sigue en la lista, volviendo al principio al llegar al final; null si no queda otro.
     *
     * @param  Collection<int, Producto>  $pendientes
     */
    private function siguiente(Collection $pendientes, Producto $producto): ?Producto
    {
        $posicion = $pendientes->search(fn (Producto $otro) => $otro->id === $producto->id);

        if ($posicion === false) {
            return $pendientes->first();
        }

        return $pendientes->get($posicion + 1) ?? ($posicion > 0 ? $pendientes->first() : null);
    }

    private function textoDeBusqueda(Producto $producto): string
    {
        $marca = (string) $producto->marca;

        return $marca === '' || Str::contains($producto->nombre, $marca, ignoreCase: true)
            ? $producto->nombre
            : "{$producto->nombre} {$marca}";
    }
}
