<?php

namespace App\Http\Middleware;

use App\Models\Scopes\TenantScope;
use App\Models\SesionMesa;
use App\Models\Tenant;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autoriza al cliente por token de sesión de mesa (§8).
 * El token solo habilita operar sobre SU cuenta: imposible pedir en otra mesa.
 */
class AuthSesionMesa
{
    public function __construct(protected TenantContext $tenantContext) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->header('X-Sesion-Mesa') ?: $request->bearerToken();

        if (! $token) {
            return response()->json(['message' => 'Falta el token de sesión de mesa.'], 401);
        }

        // Se busca SIN scope de tenant porque aún no hay tenant en contexto.
        $sesion = SesionMesa::withoutGlobalScope(TenantScope::class)
            ->where('token', $token)
            ->first();

        if (! $sesion || ! $sesion->estaVigente()) {
            return response()->json(['message' => 'Sesión de mesa inválida o expirada.'], 401);
        }

        $tenant = Tenant::find($sesion->tenant_id);
        if (! $tenant) {
            return response()->json(['message' => 'Restaurante no encontrado.'], 401);
        }

        $this->tenantContext->set($tenant);
        $request->attributes->set('sesion_mesa', $sesion);

        return $next($request);
    }
}
