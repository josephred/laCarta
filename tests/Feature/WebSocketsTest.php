<?php

namespace Tests\Feature;

use App\Events\DomainEventBroadcast;
use App\Models\Mesa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class WebSocketsTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    public function test_registering_event_broadcasts_domain_event(): void
    {
        Event::fake([DomainEventBroadcast::class]);

        ['tenant' => $tenant, 'mesa' => $mesa] = $this->crearEscenario();

        $ap = $this->abrirMesa($mesa);
        $sesionHeaders = $this->headersSesion($ap['sesion_mesa']);

        // Al llamar al mozo se debe registrar un evento 'llamada.nueva'
        $this->postJson('/api/v1/llamadas', ['tipo' => 'timbre'], $sesionHeaders)
            ->assertCreated();

        Event::assertDispatched(DomainEventBroadcast::class, function ($event) use ($tenant, $mesa) {
            return $event->evento->tipo === 'mesa.llamada' 
                && (int) $event->evento->tenant_id === (int) $tenant->id
                && (int) $event->evento->mesa_id === (int) $mesa->id;
        });
    }
}
