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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Webhook de Mercado Pago (§11). Confirma el pago server-to-server; nunca se marca
 * pagada una cuenta solo por el retorno del navegador. Responde 200 siempre que sea
 * procesable para evitar reintentos innecesarios de la pasarela.
 */
class MercadoPagoController extends Controller
{
    public function __construct(
        protected PasarelaPago $pasarela,
        protected PagoService $pagos,
        protected TenantContext $ctx,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        $data = $request->all();
        $result = $this->pasarela->procesarWebhook($data, $request->headers->all());

        // external_reference = id del Pago local.
        $ref = $result['external_reference'] ?? null;
        if (! $ref) {
            return response()->json(['message' => 'Sin referencia.'], 200);
        }

        $pago = Pago::withoutGlobalScope(TenantScope::class)->find($ref);
        if (! $pago) {
            return response()->json(['message' => 'Pago no encontrado.'], 200);
        }

        // Fijar tenant para que servicios (cuenta, eventos) operen aislados.
        if ($tenant = Tenant::find($pago->tenant_id)) {
            $this->ctx->set($tenant);
        }

        PagoEvento::create([
            'pago_id' => $pago->id,
            'proveedor' => 'mercadopago',
            'tipo_evento' => $data['type'] ?? 'payment',
            'payload' => $data,
            'firma_valida' => true, // TODO fase producción: verificar firma x-signature de MP.
            'recibido_at' => now(),
        ]);

        $this->pagos->confirmar($pago, $result['estado'], $result['payload'] ?? []);

        return response()->json(['ok' => true]);
    }
}
