<?php

namespace App\Services\Pagos;

use App\Models\Pago;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Integración con Mercado Pago vía Checkout Pro (checkout hospedado, sin datos de tarjeta) (§11).
 * Con MP_SANDBOX=true no se llama a Mercado Pago: el pago se simula para desarrollo.
 */
class MercadoPagoGateway implements PasarelaPago
{
    public function iniciar(Pago $pago): array
    {
        if (config('services.mercadopago.sandbox')) {
            return [
                'url' => url('/pago-simulado/'.$pago->id),
                'proveedor_pago_id' => 'SANDBOX-'.$pago->id,
                'payload' => ['modo' => 'sandbox'],
            ];
        }

        $resp = $this->http($pago)->post('/checkout/preferences', [
            'items' => [[
                'title' => 'Cuenta '.$pago->cuenta->codigo,
                'quantity' => 1,
                'currency_id' => $pago->moneda,
                'unit_price' => $this->montoDecimal($pago),
            ]],
            'external_reference' => (string) $pago->id,
            // El id en la URL dice de qué local es el pago antes de consultarlo con sus credenciales.
            'notification_url' => url('/api/v1/webhooks/mercadopago/'.$pago->id),
        ])->throw()->json();

        return [
            'url' => $resp['init_point'] ?? $resp['sandbox_init_point'] ?? null,
            'proveedor_pago_id' => isset($resp['id']) ? (string) $resp['id'] : null,
            'payload' => $resp,
        ];
    }

    public function procesarWebhook(Pago $pago, array $data): array
    {
        $paymentId = $data['data']['id'] ?? $data['id'] ?? null;

        // Simulado: se asume aprobado.
        if (config('services.mercadopago.sandbox')) {
            return [
                'proveedor_pago_id' => $paymentId,
                'estado' => 'aprobado',
                'external_reference' => (string) $pago->id,
                'payload' => $data,
            ];
        }

        // Se consulta el pago servidor a servidor: el aviso por sí solo no prueba nada.
        $mp = $this->http($pago)->get('/v1/payments/'.rawurlencode((string) $paymentId))->throw()->json();

        return [
            'proveedor_pago_id' => (string) ($mp['id'] ?? $paymentId),
            'estado' => $this->mapEstado($mp['status'] ?? ''),
            'external_reference' => $mp['external_reference'] ?? null,
            'payload' => $mp,
        ];
    }

    protected function mapEstado(string $status): string
    {
        return match ($status) {
            'approved' => 'aprobado',
            'rejected', 'cancelled' => 'rechazado',
            'refunded', 'charged_back' => 'reembolsado',
            default => 'pendiente',
        };
    }

    /** Convierte el entero guardado al importe que espera MP (CLP y COP sin decimales; ARS y PEN con 2). */
    protected function montoDecimal(Pago $pago): float
    {
        return $pago->tenant->decimales() === 0 ? (float) $pago->monto : $pago->monto / 100;
    }

    private function http(Pago $pago): PendingRequest
    {
        $c = $pago->tenant->credencial('mercadopago') ?? throw new \RuntimeException("El local {$pago->tenant_id} no tiene credenciales de Mercado Pago.");

        return Http::baseUrl(config('services.mercadopago.base_uri'))->withToken($c['access_token'])->acceptJson()->timeout(20);
    }
}
