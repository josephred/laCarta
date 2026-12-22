<?php

namespace App\Services;

use App\Models\Cuenta;
use App\Models\ItemPedido;
use App\Models\MenuItem;
use App\Models\ModificadorOpcion;
use App\Models\Pedido;
use App\Models\SesionMesa;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creación de pedidos con snapshots de precio, control de concurrencia e idempotencia (§12).
 */
class PedidoService
{
    public function __construct(
        protected CuentaService $cuentas,
        protected EventoService $eventos,
    ) {}

    /**
     * @param  array  $items  [['menu_item_id'=>int,'cantidad'=>int,'notas'=>?string,'modificadores'=>[int,...]], ...]
     */
    public function crear(Cuenta $cuenta, SesionMesa $sesion, array $items, ?string $idempotencyKey = null): Pedido
    {
        // Idempotencia (§12): reintentos con la misma clave no duplican el pedido.
        if ($idempotencyKey) {
            $previo = Pedido::where('idempotency_key', $idempotencyKey)->first();
            if ($previo) {
                return $previo->load('items.modificadores');
            }
        }

        return DB::transaction(function () use ($cuenta, $sesion, $items, $idempotencyKey) {
            // Bloqueo de la cuenta: totales consistentes ante pedidos concurrentes.
            $cuenta = Cuenta::whereKey($cuenta->id)->lockForUpdate()->first();

            if (! $cuenta || ! $cuenta->estaAbierta()) {
                throw ValidationException::withMessages(['cuenta' => 'La cuenta no está abierta.']);
            }

            $cuenta->loadMissing('mesa');
            $notasPedido = null;
            if ($cuenta->mesa && $cuenta->mesa->tipo === 'takeaway' && $sesion->nombre_display) {
                $notasPedido = "Cliente (Takeaway): " . $sesion->nombre_display;
            }

            $pedido = Pedido::create([
                'cuenta_id' => $cuenta->id,
                'cliente_id' => $sesion->cliente_id,
                'sesion_mesa_id' => $sesion->id,
                'estado' => 'recibido',
                'subtotal' => 0,
                'total' => 0,
                'notas' => $notasPedido,
                'idempotency_key' => $idempotencyKey,
            ]);

            $subtotal = 0;

            foreach ($items as $linea) {
                $cantidad = max(1, (int) ($linea['cantidad'] ?? 1));
                $menuItem = MenuItem::find($linea['menu_item_id']); // scoped al tenant

                if (! $menuItem || ! $menuItem->pedible($cantidad)) {
                    throw ValidationException::withMessages([
                        'items' => "Ítem no disponible: {$linea['menu_item_id']}",
                    ]);
                }

                $extra = 0;
                $opciones = [];
                foreach ($linea['modificadores'] ?? [] as $opcionId) {
                    $op = ModificadorOpcion::find($opcionId); // scoped al tenant
                    if (! $op || ! $op->disponible) {
                        throw ValidationException::withMessages([
                            'modificadores' => "Opción no disponible: {$opcionId}",
                        ]);
                    }
                    $extra += $op->precio_extra;
                    $opciones[] = $op;
                }

                $precioUnitario = $menuItem->precio + $extra;   // snapshot
                $precioTotal = $precioUnitario * $cantidad;
                $subtotal += $precioTotal;

                $item = ItemPedido::create([
                    'pedido_id' => $pedido->id,
                    'menu_item_id' => $menuItem->id,
                    'nombre_snapshot' => $menuItem->nombre,
                    'cantidad' => $cantidad,
                    'precio_unitario' => $precioUnitario,
                    'precio_total' => $precioTotal,
                    'notas' => $linea['notas'] ?? null,
                    'estado_cocina' => 'pendiente',
                ]);

                foreach ($opciones as $op) {
                    $item->modificadores()->create([
                        'modificador_opcion_id' => $op->id,
                        'nombre_snapshot' => $op->nombre,
                        'precio_extra' => $op->precio_extra,
                    ]);
                }

                if ($menuItem->stock !== null) {
                    $menuItem->decrement('stock', $cantidad);
                }
            }

            $pedido->update(['subtotal' => $subtotal, 'total' => $subtotal]);
            $this->cuentas->recalcular($cuenta);
            $this->eventos->registrar('pedido.creado', $cuenta, ['pedido_id' => $pedido->id, 'total' => $subtotal]);

            return $pedido->load('items.modificadores');
        });
    }

    public function cambiarEstado(Pedido $pedido, string $estado): Pedido
    {
        $pedido->update(['estado' => $estado]);
        $this->eventos->registrar('pedido.estado', $pedido->cuenta, ['pedido_id' => $pedido->id, 'estado' => $estado]);

        return $pedido;
    }
}
