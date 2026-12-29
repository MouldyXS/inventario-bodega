<?php

use App\Http\Middleware\AsegurarUsuarioActivo;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Env;

// Apache en Windows atiende con hilos de un mismo proceso y putenv() es común a todos: al terminar, una petición le
// quitaba el .env a otra que estaba empezando («No application encryption key», error 500 suelto). Sin putenv, cada
// petición guarda su configuración en sus propias variables. La consola y las pruebas siguen como siempre.
if (PHP_SAPI === 'apache2handler') {
    Env::disablePutenv();
}

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [AsegurarUsuarioActivo::class]);

        // §6.3: `tailscale serve` termina el HTTPS y reenvía a Apache en 127.0.0.1.
        // Solo se confían las cabeceras X-Forwarded-* que llegan desde ahí.
        $middleware->trustProxies(at: '127.0.0.1');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
