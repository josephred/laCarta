<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Models\Mesa;
use App\Models\Scopes\TenantScope;
use App\Models\SesionMesa;
use App\Models\Tenant;
use App\Services\CartaService;
use App\Services\CuentaService;
use App\Support\Presenter;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Apertura de mesa por QR (§8, §9.1). Resuelve tenant+mesa desde el token opaco,
 * abre/recupera la cuenta y emite un token de sesión de mesa.
 */
class MesaController extends Controller
{
    public function __construct(
        protected CuentaService $cuentas,
        protected CartaService $carta,
        protected TenantContext $ctx,
    ) {}

    public function abrir(Request $request, string $token): JsonResponse
    {
        // Búsqueda global por token opaco (aún no hay tenant en contexto).
        $mesa = Mesa::withoutGlobalScope(TenantScope::class)
            ->where('token_qr', $token)
            ->first();

        if (! $mesa || $mesa->estado === 'inactiva') {
            return response()->json(['message' => 'Mesa no encontrada.'], 404);
        }

        $tenant = Tenant::find($mesa->tenant_id);
        if (! $tenant || $tenant->estado !== 'activo') {
            return response()->json(['message' => 'Restaurante no disponible.'], 404);
        }

        $this->ctx->set($tenant);

        $cuenta = null;
        $sesion = null;

        // Si el cliente envía un token de sesión previo, intentamos retomarla para no duplicar cuentas (especialmente vital en Takeaway).
        if ($tokenPrevio = ($request->header('X-Sesion-Mesa') ?: $request->query('sesion'))) {
            $sesion = SesionMesa::with('cuenta')->where('token', $tokenPrevio)->first();
            if ($sesion && $sesion->estaVigente() && $sesion->cuenta->mesa_id === $mesa->id && $sesion->cuenta->estaAbierta()) {
                $cuenta = $sesion->cuenta;
            } else {
                $sesion = null;
            }
        }

        // Si no hay sesión válida recuperada, obtenemos la cuenta de la mesa (física) o abrimos una nueva (virtual).
        if (! $cuenta) {
            $cuenta = $this->cuentas->obtenerOAbrir($mesa, $tenant);
            
            $sesion = SesionMesa::create([
                'cuenta_id' => $cuenta->id,
                'token' => Str::random(64),
                'nombre_display' => $request->string('nombre')->limit(40)->value() ?: null,
                'estado' => 'activa',
                'expira_at' => now()->addHours((int) config('lacarta.sesion_mesa_horas')),
            ]);
        }

        return response()->json([
            'restaurante' => [
                'nombre' => $tenant->nombre,
                'moneda' => $tenant->moneda,
                'decimales' => $tenant->decimales(),
                'config' => $tenant->config,
                'pago_en_linea' => $tenant->cobraEnLinea(),
            ],
            'mesa' => ['nombre' => $mesa->nombre],
            'sesion_mesa' => $sesion->token,
            'cliente' => $sesion->cliente_id
                ? ['nombre' => optional($sesion->cliente)->nombre, 'avatar' => optional($sesion->cliente)->avatar_url]
                : null,
            'cuenta' => Presenter::cuenta($cuenta),
            'carta' => $this->carta->arbol($request->query('lang')),
            'polling' => config('lacarta.polling'),
        ]);
    }
}
