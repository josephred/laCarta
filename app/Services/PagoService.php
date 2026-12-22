<?php

namespace App\Services;

use App\Models\Cuenta;
use App\Models\Pago;
use App\Services\Pagos\PasarelaPago;
use Illuminate\Support\Facades\DB;

/**
 * Orquesta el cobro de una cuenta (§11). Confirma siempre por webhook/servidor,
 * nunca por el retorno del navegador.
 */
class PagoService
{
    public function __construct(
        protected PasarelaPago $pasarela,
        protected CuentaService $cuentas,
        protected EventoService $eventos,
    ) {}

    /** Inicia el checkout hospedado y devuelve la URL de pago. */
    public function iniciar(Cuenta $cuenta, ?int $clienteId = null, ?int $monto = null): array
    {
        $metodo = $this->pasarela instanceof \App\Services\Pagos\WebpayGateway ? 'webpay' : 'mercadopago';

        $pago = Pago::create([
            'cuenta_id' => $cuenta->id,
            'cliente_id' => $clienteId,
            'metodo' => $metodo,
            'monto' => $monto ?? $cuenta->total,
            'moneda' => $cuenta->moneda,
            'estado' => 'pendiente',
        ]);

        $res = $this->pasarela->iniciar($pago);

        $pago->update([
            'proveedor_pago_id' => $res['proveedor_pago_id'] ?? null,
            'payload' => $res['payload'] ?? null,
        ]);

        return ['pago' => $pago, 'checkout_url' => $res['url'] ?? null];
    }

    /** Confirma un pago (desde webhook). Aprobado ⇒ cuenta pagada + evento. */
    public function confirmar(Pago $pago, string $estado, array $payload = []): Pago
    {
        return DB::transaction(function () use ($pago, $estado, $payload) {
            $pago->update(['estado' => $estado, 'payload' => $payload]);

            if ($estado === 'aprobado' && $pago->cuenta->estado !== 'pagada') {
                $cuenta = $pago->cuenta;
                $saldoPendiente = $cuenta->total - $cuenta->pagos()->where('estado', 'aprobado')->sum('monto');
                
                if ($saldoPendiente <= 0) {
                    $this->cuentas->marcarPagada($cuenta);
                }
                $this->eventos->registrar('pago.aprobado', $cuenta, ['pago_id' => $pago->id, 'monto' => $pago->monto]);
            }

            return $pago;
        });
    }

    /** Cobro manual en efectivo por el staff: solo lo que falta por pagar. */
    public function efectivo(Cuenta $cuenta): Pago
    {
        return DB::transaction(function () use ($cuenta) {
            $pagado = (int) $cuenta->pagos()->where('estado', 'aprobado')->sum('monto');
            $pago = Pago::create([
                'cuenta_id' => $cuenta->id,
                'metodo' => 'efectivo',
                'monto' => max(0, $cuenta->total - $pagado),
                'moneda' => $cuenta->moneda,
                'estado' => 'aprobado',
            ]);

            $this->cuentas->marcarPagada($cuenta);
            $this->eventos->registrar('pago.aprobado', $cuenta, ['pago_id' => $pago->id, 'metodo' => 'efectivo']);

            return $pago;
        });
    }
}
