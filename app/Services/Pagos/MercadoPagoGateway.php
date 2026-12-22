<?php

namespace App\Services\Pagos;

use App\Models\Pago;
use Illuminate\Support\Facades\Http;

/**
 * Integración con Mercado Pago vía Checkout Pro (checkout hospedado, sin datos de tarjeta) (§11).
 * Sin credenciales o con MP_SANDBOX=true funciona en modo simulado para desarrollo/pruebas.
 */
class MercadoPagoGateway implements PasarelaPago
{
    public function iniciar(Pago $pago): array
    {
        $token = config('services.mercadopago.access_token');
        $cuenta = $pago->cuenta;

        if (! $token || config('services.mercadopago.sandbox')) {
            return [
                'url' => url('/pago-simulado/'.$pago->id),
                'proveedor_pago_id' => 'SANDBOX-'.$pago->id,
                'payload' => ['modo' => 'sandbox'],
            ];
        }

        $resp = Http::withToken($token)->post(
            config('services.mercadopago.base_uri').'/checkout/preferences',
            [
                'items' => [[
                    'title' => 'Cuenta '.$cuenta->codigo,
                    'quantity' => 1,
                    'currency_id' => $pago->moneda,
                    'unit_price' => $this->montoDecimal($pago),
                ]],
                'external_reference' => (string) $pago->id,
                'notification_url' => url('/api/v1/webhooks/mercadopago'),
            ]
        )->throw()->json();

        return [
            'url' => $resp['init_point'] ?? $resp['sandbox_init_point'] ?? null,
            'proveedor_pago_id' => isset($resp['id']) ? (string) $resp['id'] : null,
            'payload' => $resp,
        ];
    }

    public function procesarWebhook(array $data, array $headers = []): array
    {
        $token = config('services.mercadopago.access_token');
        $paymentId = $data['data']['id'] ?? $data['id'] ?? null;

        // Sandbox: se asume aprobado (external_reference = id del Pago local).
        if (! $token || config('services.mercadopago.sandbox')) {
            return [
                'proveedor_pago_id' => $paymentId,
                'estado' => 'aprobado',
                'external_reference' => $data['external_reference'] ?? null,
                'payload' => $data,
            ];
        }

        // Producción: se consulta el pago server-to-server (nunca confiar solo en el navegador).
        $pago = Http::withToken($token)
            ->get(config('services.mercadopago.base_uri')."/v1/payments/{$paymentId}")
            ->throw()->json();

        return [
            'proveedor_pago_id' => (string) ($pago['id'] ?? $paymentId),
            'estado' => $this->mapEstado($pago['status'] ?? ''),
            'external_reference' => $pago['external_reference'] ?? null,
            'payload' => $pago,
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

    /** Convierte el entero (unidad mínima) al decimal que espera MP (CLP=0 dec, ARS=2 dec). */
    protected function montoDecimal(Pago $pago): float
    {
        $dec = $pago->cuenta->tenant->decimales();

        return $dec === 0 ? (float) $pago->monto : $pago->monto / 100;
    }
}
