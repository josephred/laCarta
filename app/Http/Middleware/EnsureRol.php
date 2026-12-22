<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Control de rol para rutas del panel (§3). Uso: ->middleware('rol:admin_restaurante,staff').
 */
class EnsureRol
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $usuario = $request->attributes->get('usuario');

        if (! $usuario || ! in_array($usuario->rol, $roles, true)) {
            return response()->json(['message' => 'No autorizado para esta acción.'], 403);
        }

        return $next($request);
    }
}
