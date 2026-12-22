<?php

namespace App\Services;

use App\Models\Cuenta;
use App\Models\Mesa;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ciclo de vida y totales de la cuenta (§12).
 * Precios interpretados con IVA incluido (Chile/Argentina): `impuestos` es la parte
 * de IVA contenida en el subtotal; `total` = subtotal + propina − descuento.
 */
class CuentaService
{
    public function __construct(protected EventoService $eventos) {}

    /** Devuelve la cuenta en curso de la mesa (aunque ya haya pedido pagar) o crea una nueva (transacción con lock). */
    public function obtenerOAbrir(Mesa $mesa, Tenant $tenant): Cuenta
    {
        return DB::transaction(function () use ($mesa, $tenant) {
            $abierta = Cuenta::where('mesa_id', $mesa->id)
                ->whereIn('estado', Cuenta::EN_CURSO)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($abierta && $mesa->tipo !== 'takeaway') {
                return $abierta;
            }

            $cuenta = Cuenta::create([
                'mesa_id' => $mesa->id,
                'codigo' => strtoupper(Str::random(6)),
                'estado' => 'abierta',
                'moneda' => $tenant->moneda,
                'abierta_at' => now(),
            ]);

            $mesa->update(['estado' => 'ocupada']);
            $this->eventos->registrar('cuenta.abierta', $cuenta);

            return $cuenta;
        });
    }

    /** Recalcula totales sumando pedidos no cancelados. Correr dentro de transacción con lock. */
    public function recalcular(Cuenta $cuenta): Cuenta
    {
        $subtotal = (int) $cuenta->pedidos()->where('estado', '!=', 'cancelado')->sum('subtotal');
        $iva = $cuenta->tenant->ivaRate();
        $impuestos = $iva > 0 ? (int) round($subtotal - $subtotal / (1 + $iva)) : 0;

        $cuenta->update([
            'subtotal' => $subtotal,
            'impuestos' => $impuestos,
            'total' => max(0, $subtotal + $cuenta->propina - $cuenta->descuento),
        ]);

        return $cuenta;
    }

    /** Cambia la propina y recalcula el total con la misma regla que el resto (IVA ya incluido). */
    public function aplicarPropina(Cuenta $cuenta, int $propina): Cuenta
    {
        return DB::transaction(function () use ($cuenta, $propina) {
            $c = Cuenta::whereKey($cuenta->id)->lockForUpdate()->first();
            $c->update(['propina' => $propina]);

            return $this->recalcular($c);
        });
    }

    public function solicitarPago(Cuenta $cuenta, int $propina = 0): Cuenta
    {
        return DB::transaction(function () use ($cuenta, $propina) {
            $c = Cuenta::whereKey($cuenta->id)->lockForUpdate()->first();
            $c->update(['estado' => 'solicita_pago', 'propina' => $propina]);
            $this->recalcular($c);
            $this->eventos->registrar('cuenta.solicita_pago', $c, ['total' => $c->total]);

            return $c->fresh();
        });
    }

    public function cerrar(Cuenta $cuenta): Cuenta
    {
        return DB::transaction(function () use ($cuenta) {
            $cuenta->update(['estado' => 'cerrada', 'cerrada_at' => now()]);
            $cuenta->mesa->update(['estado' => 'libre']);
            $cuenta->sesiones()->update(['estado' => 'cerrada']);
            $this->eventos->registrar('cuenta.cerrada', $cuenta);

            return $cuenta;
        });
    }

    public function marcarPagada(Cuenta $cuenta): Cuenta
    {
        return DB::transaction(function () use ($cuenta) {
            $cuenta->update(['estado' => 'pagada', 'cerrada_at' => now()]);
            $cuenta->mesa->update(['estado' => 'libre']);
            $cuenta->sesiones()->update(['estado' => 'cerrada']);

            return $cuenta;
        });
    }
}
