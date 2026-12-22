<?php

namespace App\Events;

use App\Models\Evento;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class DomainEventBroadcast implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Evento $evento) {}

    public function broadcastOn(): array
    {
        return [
            new Channel('tenant.'.$this->evento->tenant_id)
        ];
    }

    public function broadcastAs(): string
    {
        return 'DomainEvent';
    }

    public function broadcastWith(): array
    {
        return [
            'evento' => [
                'id' => $this->evento->id,
                'tipo' => $this->evento->tipo,
                'mesa_id' => $this->evento->mesa_id,
                'cuenta_id' => $this->evento->cuenta_id,
                'payload' => $this->evento->payload,
                'created_at' => $this->evento->created_at?->toIso8601String(),
            ]
        ];
    }
}
