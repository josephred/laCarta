<?php

namespace App\Http\Middleware;

use App\Models\Usuario;
use App\Services\Auth\JwtService;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autenticación del panel gestor por JWT (§8, §9). Fija el tenant desde el propio
 * token (claim tid), no desde el path: aunque manipulen la URL, el JWT manda.
 * El acceso al local se comprueba en cada petición: un dueño entra a cualquiera de los
 * suyos; el resto del personal, solo a su restaurante.
 */
class AuthAdminJwt
{
    public function __construct(
        protected JwtService $jwt,
        protected TenantContext $tenantContext,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (! $token) {
            return response()->json(['message' => 'No autenticado.'], 401);
        }

        try {
            $claims = $this->jwt->verificar($token);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Token inválido o expirado.'], 401);
        }

        $usuario = Usuario::find($claims->sub ?? null);

        if (! $usuario || ! $usuario->estaActivo()) {
            return response()->json(['message' => 'Usuario no válido.'], 401);
        }

        if ($usuario->tenant_id) {
            $tenant = $usuario->locales()->whereKey($claims->tid ?? $usuario->tenant_id)->first();
            if (! $tenant) {
                return response()->json(['message' => 'Ya no tienes acceso a este local.'], 401);
            }
            $this->tenantContext->set($tenant);
        }

        $request->setUserResolver(fn () => $usuario);
        $request->attributes->set('usuario', $usuario);

        return $next($request);
    }
}
