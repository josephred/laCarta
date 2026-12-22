<?php

namespace Tests\Support;

use App\Models\Pago;
use App\Services\Pagos\PasarelaPago;

/**
 * Doble de prueba de la pasarela de pago: permite forzar el estado que devuelve
 * un webhook (aprobado/rechazado) sin depender del modo sandbox real.
 */
class FakePasarelaPago implements PasarelaPago
{
    public function __construct(protected string $estadoWebhook = 'aprobado') {}

    public function iniciar(Pago $pago): array
    {
        return [
            'url' => 'https://fake.test/pago/'.$pago->id,
            'proveedor_pago_id' => 'FAKE-'.$pago->id,
            'payload' => [],
        ];
    }

    public function procesarWebhook(array $data, array $headers = []): array
    {
        return [
            'proveedor_pago_id' => $data['id'] ?? null,
            'estado' => $this->estadoWebhook,
            'external_reference' => $data['external_reference'] ?? null,
            'payload' => $data,
        ];
    }
}
