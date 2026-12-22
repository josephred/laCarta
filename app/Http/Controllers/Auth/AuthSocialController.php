<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Cuenta;
use App\Models\Mesa;
use App\Models\Scopes\TenantScope;
use App\Models\SesionMesa;
use App\Models\Tenant;
use App\Services\ClienteSocialService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;

/**
 * Login social del cliente (§7). Flujo OAuth por navegador (rutas web con sesión).
 * El token de sesión de mesa viaja en la sesión PHP (no en la URL) durante el round-trip.
 */
class AuthSocialController extends Controller
{
    private const PROVEEDORES = ['google', 'facebook', 'instagram', 'tiktok'];

    /** Paso 1: redirige al proveedor. Guarda el token de sesión de mesa para vincularlo al volver. */
    public function redirect(Request $request, string $proveedor): mixed
    {
        abort_unless(in_array($proveedor, self::PROVEEDORES, true), 404);

        if ($sesion = $request->query('sesion')) {
            $request->session()->put('lc_sesion_mesa', $sesion);
        }

        return Socialite::driver($proveedor)->redirect();
    }

    /** Paso 2: recibe al usuario, crea/vincula el cliente y lo asocia a la sesión de mesa. */
    public function callback(Request $request, string $proveedor, ClienteSocialService $svc, TenantContext $ctx): RedirectResponse
    {
        abort_unless(in_array($proveedor, self::PROVEEDORES, true), 404);

        try {
            $social = Socialite::driver($proveedor)->user();
        } catch (\Throwable $e) {
            return redirect('/')->withErrors(['social' => 'No se pudo iniciar sesión con '.$proveedor.'.']);
        }

        $cliente = $svc->encontrarOCrear($proveedor, $social);

        $sesionToken = $request->session()->pull('lc_sesion_mesa');
        if (! $sesionToken) {
            return redirect('/');
        }

        $sesion = SesionMesa::withoutGlobalScope(TenantScope::class)->where('token', $sesionToken)->first();
        if (! $sesion || ! $sesion->estaVigente()) {
            return redirect('/');
        }

        if ($tenant = Tenant::find($sesion->tenant_id)) {
            $ctx->set($tenant);
        }

        $sesion->update([
            'cliente_id' => $cliente->id,
            'nombre_display' => $sesion->nombre_display ?: $cliente->nombre,
        ]);

        // Volver a la carta de la mesa (misma sesión, ya vinculada).
        $cuenta = Cuenta::withoutGlobalScope(TenantScope::class)->find($sesion->cuenta_id);
        $mesa = Mesa::withoutGlobalScope(TenantScope::class)->find($cuenta->mesa_id);

        return redirect('/m/'.$mesa->token_qr.'?login=ok');
    }
}
