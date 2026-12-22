<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\Pago;
use App\Models\PagoEvento;
use App\Models\Scopes\TenantScope;
use App\Services\PagoService;
use App\Services\Pagos\MercadoPagoGateway;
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
        protected PagoService $pagos,
        protected TenantContext $ctx,
    ) {}

    public function handle(Request $request, ?string $pago = null): JsonResponse
    {
        $data = $request->all();

        // Mercado Pago también avisa de otros recursos (merchant_order…) que aquí no se usan.
        if (! in_array($data['type'] ?? $data['topic'] ?? 'payment', ['payment'], true)) {
            return response()->json(['message' => 'Aviso ignorado.']);
        }

        $ref = $pago ?? $data['external_reference'] ?? null;
        if (! $ref) {
            return response()->json(['message' => 'Sin referencia.']);
        }

        $pago = Pago::withoutGlobalScope(TenantScope::class)->where('metodo', 'mercadopago')->find($ref);
        if (! $pago) {
            return response()->json(['message' => 'Pago no encontrado.']);
        }

        // Fijar el local: de él salen las credenciales y así los servicios operan aislados.
        $this->ctx->set($pago->tenant);
        $result = app(MercadoPagoGateway::class)->procesarWebhook($pago, $data);

        // El pago consultado debe ser el de esta cuenta, no otro del mismo local.
        if ((string) ($result['external_reference'] ?? '') !== (string) $pago->id) {
            return response()->json(['message' => 'La referencia no coincide.']);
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
