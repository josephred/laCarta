<?php

namespace App\Services\Pagos;

use App\Models\Pago;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Transbank Webpay Plus REST v1.2 (§11). Referencia: transbankdevelopers.cl/referencia/webpay
 * Con WEBPAY_SANDBOX=true no se llama a Transbank: el pago se simula para desarrollo.
 */
class WebpayGateway implements PasarelaPago
{
    /** Comercio público de integración de Transbank: sus pagos nunca son reales. */
    public const COMERCIO_PRUEBAS = '597055555532';

    private const RUTA = '/rswebpaytransaction/api/webpay/v1.2/transactions';

    public function iniciar(Pago $pago): array
    {
        if (config('services.webpay.sandbox')) {
            return [
                'url' => url('/pago-simulado/'.$pago->id),
                'proveedor_pago_id' => 'SANDBOX-WEBPAY-'.$pago->id,
                'payload' => ['modo' => 'sandbox'],
            ];
        }

        $resp = $this->http($pago)->post(self::RUTA, [
            'buy_order' => self::ordenCompra($pago),
            'session_id' => (string) $pago->cuenta->codigo,
            'amount' => (int) $pago->monto,
            'return_url' => route('webpay.callback'),
        ])->throw()->json();

        return [
            // Página intermedia: Webpay exige llegar con un POST.
            'url' => route('webpay.redirect', ['token' => $resp['token']]),
            'proveedor_pago_id' => $resp['token'],
            'payload' => $resp,
        ];
    }

    /**
     * Cierra la transacción (commit). Sin commit Transbank no cobra, así que un retorno
     * anulado o vencido se da por rechazado sin consultarla.
     */
    public function procesarWebhook(Pago $pago, array $data): array
    {
        if (! empty($data['TBK_TOKEN']) || empty($data['token_ws'])) {
            return $this->resultado($pago, 'rechazado', $data);
        }

        if (config('services.webpay.sandbox')) {
            return $this->resultado($pago, 'aprobado', $data);
        }

        $ruta = self::RUTA.'/'.$pago->proveedor_pago_id;
        try {
            $resp = $this->http($pago)->put($ruta)->throw()->json();
        } catch (RequestException $e) {
            // Ya confirmada (recarga de la página) o vencida: manda el estado que tenga Transbank.
            $resp = $this->http($pago)->get($ruta)->throw()->json();
        }

        $status = $resp['status'] ?? '';
        $aprobado = $status === 'AUTHORIZED'
            && ($resp['response_code'] ?? null) === 0
            && ($resp['buy_order'] ?? null) === self::ordenCompra($pago)
            && (int) ($resp['amount'] ?? 0) === $pago->monto;

        return $this->resultado($pago, $aprobado ? 'aprobado' : ($status === 'INITIALIZED' ? 'pendiente' : 'rechazado'), $resp);
    }

    /**
     * Orden de compra (máx. 26 caracteres). El sufijo impide adivinar la de otro pago:
     * al vencer el formulario Transbank vuelve solo con este dato.
     */
    public static function ordenCompra(Pago $pago): string
    {
        return $pago->id.'-'.substr(hash_hmac('sha256', $pago->id.'|'.$pago->created_at?->timestamp, (string) config('app.key')), 0, 12);
    }

    private function resultado(Pago $pago, string $estado, array $payload): array
    {
        return [
            'proveedor_pago_id' => $pago->proveedor_pago_id,
            'estado' => $estado,
            'external_reference' => (string) $pago->id,
            'payload' => $payload,
        ];
    }

    private function http(Pago $pago): PendingRequest
    {
        $c = $pago->tenant->credencial('webpay') ?? throw new \RuntimeException("El local {$pago->tenant_id} no tiene credenciales de Webpay.");

        return Http::baseUrl($c['commerce_code'] === self::COMERCIO_PRUEBAS ? 'https://webpay3gint.transbank.cl' : 'https://webpay3g.transbank.cl')
            ->withHeaders(['Tbk-Api-Key-Id' => $c['commerce_code'], 'Tbk-Api-Key-Secret' => $c['api_key']])
            ->acceptJson()->asJson()->timeout(20);
    }
}
