<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\Pago;
use App\Models\PagoEvento;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Services\PagoService;
use App\Services\Pagos\PasarelaPago;
use App\Support\TenantContext;
use Illuminate\Http\Request;

/**
 * Controlador para gestionar el flujo de redirecciones y retorno de Webpay Plus (§11).
 */
class WebpayController extends Controller
{
    public function __construct(
        protected PasarelaPago $pasarela,
        protected PagoService $pagos,
        protected TenantContext $ctx,
    ) {}

    /** Renders intermediate auto-submit form for Webpay (POST redirect) */
    public function redirect(Request $request)
    {
        $url = $request->query('url');
        $token = $request->query('token');

        if (! $url || ! $token) {
            abort(400, 'Faltan parámetros de redirección.');
        }

        return view('webpay-redirect', compact('url', 'token'));
    }

    /** Retorno / Callback de Webpay */
    public function handleCallback(Request $request)
    {
        $data = $request->all();
        
        $result = $this->pasarela->procesarWebhook($data, $request->headers->all());

        $ref = $result['external_reference'] ?? null;

        if (! $ref) {
            return redirect('/');
        }

        $pago = Pago::withoutGlobalScope(TenantScope::class)->find($ref);
        if (! $pago) {
            return redirect('/');
        }

        // Fijar tenant para que los servicios operen aislados en el tenant correcto
        if ($tenant = Tenant::find($pago->tenant_id)) {
            $this->ctx->set($tenant);
        }

        // Registramos el evento del pago
        PagoEvento::create([
            'pago_id' => $pago->id,
            'proveedor' => 'webpay',
            'tipo_evento' => 'callback',
            'payload' => $data,
            'firma_valida' => true,
            'recibido_at' => now(),
        ]);

        // Confirmamos el pago (aprobado o rechazado)
        $this->pagos->confirmar($pago, $result['estado'], $result['payload'] ?? []);

        // Redirigimos al cliente de vuelta a la mesa
        $mesaToken = $pago->cuenta->mesa->token_qr;
        return redirect('/m/' . $mesaToken);
    }
}
