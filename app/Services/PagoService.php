<?php

namespace App\Services;

use App\Models\Cuenta;
use App\Models\Pago;
use App\Services\Pagos\PasarelaPago;
use App\Services\Pagos\WebpayGateway;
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
        $metodo = $this->pasarela instanceof WebpayGateway ? 'webpay' : 'mercadopago';

        $pago = Pago::create([
            'cuenta_id' => $cuenta->id,
            'cliente_id' => $clienteId,
            'metodo' => $metodo,
            'monto' => $monto ?? $cuenta->total,
            'moneda' => $cuenta->moneda,
            'estado' => 'pendiente',
        ]);

        try {
            $res = $this->pasarela->iniciar($pago);
        } catch (\Throwable $e) {
            report($e);
            $pago->update(['estado' => 'rechazado']);
            abort(502, 'No pudimos abrir el pago en línea. Inténtalo de nuevo o pídele al mozo que te cobre.');
        }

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
            // Con bloqueo: el aviso puede llegar repetido o a la vez que el pago de otro comensal.
            $pago = Pago::whereKey($pago->id)->lockForUpdate()->firstOrFail();
            $cuenta = $pago->cuenta()->lockForUpdate()->firstOrFail();
            $pago->setRelation('cuenta', $cuenta);

            if ($pago->estado === 'aprobado' && $estado !== 'reembolsado') {
                return $pago;   // un pago aprobado solo cambia si se reembolsa
            }

            $pago->update(['estado' => $estado, 'payload' => $payload]);

            if ($estado === 'aprobado' && $cuenta->estado !== 'pagada') {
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
