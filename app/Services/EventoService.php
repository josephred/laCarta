<?php

namespace App\Services;

use App\Models\Cuenta;
use App\Models\Evento;
use App\Models\Pedido;

/**
 * Emisión de eventos de dominio para tiempo real por polling (§10).
 * La misma cola alimentará Pusher/Echo en fase 2 sin cambiar la lógica de negocio.
 */
class EventoService
{
    public function registrar(string $tipo, ?Cuenta $cuenta = null, array $payload = [], ?int $mesaId = null): Evento
    {
        $evento = Evento::create([
            'mesa_id' => $mesaId ?? $cuenta?->mesa_id,
            'cuenta_id' => $cuenta?->id,
            'tipo' => $tipo,
            'payload' => $payload,
            'created_at' => now(),
        ]);

        try {
            broadcast(new \App\Events\DomainEventBroadcast($evento))->toOthers();
        } catch (\Throwable $e) {
            // Ignorar fallos de broadcast en desarrollo o si no hay driver configurado
        }

        return $evento;
    }

    public function desdePedido(string $tipo, Pedido $pedido, array $payload = []): Evento
    {
        return $this->registrar($tipo, $pedido->cuenta, array_merge(['pedido_id' => $pedido->id], $payload));
    }
}
