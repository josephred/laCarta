<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\Pago;
use App\Models\PagoEvento;
use App\Models\Scopes\TenantScope;
use App\Services\PagoService;
use App\Services\Pagos\WebpayGateway;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Ida y vuelta de Webpay Plus (§11). La URL de retorno recibe, según cómo termine el pago:
 *   token_ws                                        → aprobado o rechazado: hay que hacer commit
 *   TBK_TOKEN + TBK_ORDEN_COMPRA (+ token_ws)       → anulado por el comensal o error: sin commit
 *   TBK_ORDEN_COMPRA + TBK_ID_SESION                → venció el formulario: sin commit
 */
class WebpayController extends Controller
{
    public function __construct(
        protected WebpayGateway $webpay,
        protected PagoService $pagos,
        protected TenantContext $ctx,
    ) {}

    /** Formulario que se envía solo hacia Transbank. La URL sale de su respuesta, no de la petición. */
    public function redirect(string $token)
    {
        $pago = $this->pagosWebpay()->where('proveedor_pago_id', $token)->where('estado', 'pendiente')->firstOrFail();
        abort_unless(isset($pago->payload['url']), 404);

        return view('webpay-redirect', ['url' => $pago->payload['url'], 'token' => $token]);
    }

    public function handleCallback(Request $request)
    {
        $data = $request->only(['token_ws', 'TBK_TOKEN', 'TBK_ORDEN_COMPRA', 'TBK_ID_SESION']);
        $data = array_filter($data, 'is_string');
        $pago = $this->buscar($data);

        if (! $pago) {
            return response()->view('webpay-resultado', ['pago' => null], 404);
        }

        // Fijar el local: de él salen las credenciales y así los servicios operan aislados.
        $this->ctx->set($pago->tenant);

        // Al recargar la página de un pago ya aprobado solo se vuelve a mostrar.
        if ($pago->estado !== 'aprobado') {
            try {
                $result = $this->webpay->procesarWebhook($pago, $data);
            } catch (\Throwable $e) {
                report($e);   // sin respuesta de Transbank: queda pendiente y recargar lo reintenta

                return view('webpay-resultado', ['pago' => $pago]);
            }

            PagoEvento::create([
                'pago_id' => $pago->id,
                'proveedor' => 'webpay',
                'tipo_evento' => 'callback',
                'payload' => $data,
                'firma_valida' => true,   // el estado viene de Transbank, no de estos parámetros
                'recibido_at' => now(),
            ]);

            $pago = $this->pagos->confirmar($pago, $result['estado'], $result['payload']);
        }

        return view('webpay-resultado', ['pago' => $pago]);
    }

    private function buscar(array $data): ?Pago
    {
        if ($token = $data['TBK_TOKEN'] ?? $data['token_ws'] ?? null) {
            return $this->pagosWebpay()->where('proveedor_pago_id', $token)->first();
        }

        $orden = $data['TBK_ORDEN_COMPRA'] ?? '';
        $pago = $this->pagosWebpay()->find((int) $orden);   // "id-sufijo"

        return $pago && hash_equals(WebpayGateway::ordenCompra($pago), $orden) ? $pago : null;
    }

    private function pagosWebpay(): Builder
    {
        return Pago::withoutGlobalScope(TenantScope::class)->where('metodo', 'webpay');
    }
}
