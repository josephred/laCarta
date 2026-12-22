<?php

namespace App\Services\Pagos;

use App\Models\Pago;
use Illuminate\Support\Facades\Http;

/**
 * Integración con Transbank Webpay Plus mediante redirección (checkout hospedado) (§11).
 * Soporta modo simulado (sandbox) si no se configuran credenciales o con WEBPAY_SANDBOX=true.
 */
class WebpayGateway implements PasarelaPago
{
    public function iniciar(Pago $pago): array
    {
        $token = config('services.webpay.api_key');
        $commerceCode = config('services.webpay.commerce_code');

        if (! $token || config('services.webpay.sandbox')) {
            return [
                'url' => url('/pago-simulado/'.$pago->id),
                'proveedor_pago_id' => 'SANDBOX-WEBPAY-'.$pago->id,
                'payload' => ['modo' => 'sandbox'],
            ];
        }

        $resp = Http::withHeaders([
            'Tbk-Api-Key-Id' => $commerceCode,
            'Tbk-Api-Key-Secret' => $token,
            'Content-Type' => 'application/json',
        ])->post(
            config('services.webpay.base_uri').'/rsallotment/api/webpay/v1.2/transactions',
            [
                'buy_order' => (string) $pago->id,
                'session_id' => (string) $pago->cuenta->codigo,
                'amount' => (int) $pago->monto,
                'return_url' => route('webpay.callback'),
            ]
        )->throw()->json();

        // Generamos la URL intermedia local que realiza el POST hacia Transbank
        $redirUrl = route('webpay.redirect', [
            'url' => $resp['url'] ?? null,
            'token' => $resp['token'] ?? null
        ]);

        return [
            'url' => $redirUrl,
            'proveedor_pago_id' => $resp['token'] ?? null,
            'payload' => $resp,
        ];
    }

    public function procesarWebhook(array $data, array $headers = []): array
    {
        $token = config('services.webpay.api_key');
        $commerceCode = config('services.webpay.commerce_code');
        $tokenWs = $data['token_ws'] ?? null;

        // Sandbox / Simulado
        if (! $token || config('services.webpay.sandbox')) {
            $pagoId = str_replace('SANDBOX-WEBPAY-', '', $tokenWs);
            return [
                'proveedor_pago_id' => $tokenWs,
                'estado' => 'aprobado',
                'external_reference' => $pagoId,
                'payload' => $data,
            ];
        }

        if (! $tokenWs) {
            // Cancelación del usuario en Webpay
            $tbkToken = $data['tbk_token'] ?? null;
            return [
                'proveedor_pago_id' => $tbkToken,
                'estado' => 'rechazado',
                'external_reference' => null,
                'payload' => $data,
            ];
        }

        // Transacción real: hacemos el commit server-to-server
        $resp = Http::withHeaders([
            'Tbk-Api-Key-Id' => $commerceCode,
            'Tbk-Api-Key-Secret' => $token,
            'Content-Type' => 'application/json',
        ])->put(
            config('services.webpay.base_uri')."/rsallotment/api/webpay/v1.2/transactions/{$tokenWs}"
        )->throw()->json();

        $estado = ($resp['status'] ?? '') === 'AUTHORIZED' ? 'aprobado' : 'rechazado';

        return [
            'proveedor_pago_id' => $tokenWs,
            'estado' => $estado,
            'external_reference' => $resp['buy_order'] ?? null,
            'payload' => $resp,
        ];
    }
}
