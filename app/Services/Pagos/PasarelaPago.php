<?php

namespace App\Services\Pagos;

use App\Models\Pago;

/**
 * Abstracción de pasarela de pago (§11). MVP: MercadoPagoGateway.
 * Fase 2: WebpayGateway implementa esta misma interfaz sin tocar el resto del flujo.
 */
interface PasarelaPago
{
    /**
     * Inicia el cobro (checkout hospedado).
     *
     * @return array{url:?string, proveedor_pago_id:?string, payload:array}
     */
    public function iniciar(Pago $pago): array;

    /**
     * Procesa una notificación (webhook) y normaliza el resultado.
     *
     * @return array{proveedor_pago_id:?string, estado:string, external_reference:?string, payload:array}
     */
    public function procesarWebhook(array $data, array $headers = []): array;
}
