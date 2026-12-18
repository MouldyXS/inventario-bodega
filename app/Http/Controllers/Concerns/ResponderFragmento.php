<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Listados con filtro dinámico: el navegador pide el mismo URL con la cabecera
 * X-Fragmento y recibe solo el bloque @fragment('resultados') de la vista. La
 * respuesta del fragmento no se guarda en caché y ambas llevan Vary, para que
 * Atrás y Adelante nunca muestren un fragmento suelto.
 */
trait ResponderFragmento
{
    private function esFragmento(Request $request): bool
    {
        return $request->hasHeader('X-Fragmento');
    }

    private function fragmento(Request $request, View $vista): Response
    {
        if (! $this->esFragmento($request)) {
            return response($vista)->header('Vary', 'X-Fragmento');
        }

        return response($vista->fragment('resultados'))
            ->header('Vary', 'X-Fragmento')
            ->header('Cache-Control', 'no-store, private');
    }
}
