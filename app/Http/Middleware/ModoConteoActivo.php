<?php

namespace App\Http\Middleware;

use App\Services\ConfiguracionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Las pantallas de Conteo solo existen mientras el conteo está en marcha. Las
 * operaciones lo comprueban además dentro de ConteoService.
 */
class ModoConteoActivo
{
    public function __construct(private ConfiguracionService $configuracion) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $this->configuracion->modoConteo()
            ? $next($request)
            : redirect()->route('inicio')->with('status', 'El conteo de la bodega no está en marcha.');
    }
}
