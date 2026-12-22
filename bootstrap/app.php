<?php

use App\Http\Middleware\AuthAdminJwt;
use App\Http\Middleware\AuthSesionMesa;
use App\Http\Middleware\EnsureDueno;
use App\Http\Middleware\EnsureRol;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'sesion.mesa' => AuthSesionMesa::class,   // cliente: token de sesión de mesa (§8)
            'admin.jwt'   => AuthAdminJwt::class,      // gestor: JWT (§8, §9)
            'rol'         => EnsureRol::class,         // control de rol (§3)
            'dueno'       => EnsureDueno::class,       // solo el dueño de la empresa
        ]);

        // Transbank devuelve al comensal con un POST desde su dominio, sin token CSRF.
        $middleware->validateCsrfTokens(except: ['webpay/callback']);

        // La API es stateless: sin sesión/cookies/CSRF.
        $middleware->throttleApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
