<?php

namespace App\Services\Pagos;

use App\Models\Pago;

/**
 * Abstracción de pasarela de pago (§11). Cada implementación cobra con las credenciales
 * del local dueño del pago, nunca con unas globales.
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
     * Averigua servidor a servidor cómo terminó el pago tras un webhook o el retorno del navegador.
     *
     * @return array{proveedor_pago_id:?string, estado:string, external_reference:?string, payload:array}
     */
    public function procesarWebhook(Pago $pago, array $data): array;
}
