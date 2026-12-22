<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Reserva una ruta del panel al dueño de la empresa. */
class EnsureDueno
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->attributes->get('usuario')?->esDueno()) {
            return response()->json(['message' => 'Solo el dueño puede hacer esto.'], 403);
        }

        return $next($request);
    }
}
