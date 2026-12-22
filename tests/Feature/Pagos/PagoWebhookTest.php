<?php

namespace Tests\Feature\Pagos;

use App\Models\Pago;
use App\Services\Pagos\MercadoPagoGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakePasarelaPago;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * §16 casos 8, 9: confirmación de pago por webhook (nunca por el retorno del navegador).
 * Aprobado ⇒ cuenta pagada + evento. Rechazado ⇒ la cuenta sigue en solicita_pago y admite reintento.
 */
class PagoWebhookTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    public function test_webhook_aprobado_marca_la_cuenta_como_pagada_y_emite_evento(): void
    {
        ['mesa' => $mesa, 'item' => $item] = $this->crearEscenario();
        $apertura = $this->abrirMesa($mesa);
        $sesionHeaders = $this->headersSesion($apertura['sesion_mesa']);

        $this->postJson('/api/v1/pedidos', [
            'items' => [['menu_item_id' => $item->id, 'cantidad' => 1]],
        ], $sesionHeaders)->assertCreated();

        $this->postJson('/api/v1/cuenta/solicitar-pago', [], $sesionHeaders)->assertOk();

        $pagoId = $this->postJson('/api/v1/pagos', [], $sesionHeaders)
            ->assertOk()
            ->json('pago_id');

        // Notificación server-to-server de Mercado Pago (modo sandbox de la app: siempre aprobado).
        $this->postJson('/api/v1/webhooks/mercadopago', [
            'type' => 'payment',
            'id' => 'MP-123',
            'external_reference' => (string) $pagoId,
        ])->assertOk();

        $this->assertDatabaseHas('pagos', ['id' => $pagoId, 'estado' => 'aprobado']);
        $this->assertDatabaseHas('cuentas', ['id' => $apertura['cuenta']['id'], 'estado' => 'pagada']);
        $this->assertDatabaseHas('eventos', ['tipo' => 'pago.aprobado', 'cuenta_id' => $apertura['cuenta']['id']]);
    }

    public function test_webhook_rechazado_no_marca_la_cuenta_pagada_y_permite_reintentar(): void
    {
        $this->app->bind(MercadoPagoGateway::class, fn () => new FakePasarelaPago('rechazado'));

        ['mesa' => $mesa, 'item' => $item] = $this->crearEscenario();
        $apertura = $this->abrirMesa($mesa);
        $sesionHeaders = $this->headersSesion($apertura['sesion_mesa']);

        $this->postJson('/api/v1/pedidos', [
            'items' => [['menu_item_id' => $item->id, 'cantidad' => 1]],
        ], $sesionHeaders)->assertCreated();
        $this->postJson('/api/v1/cuenta/solicitar-pago', [], $sesionHeaders)->assertOk();

        $pagoId = $this->postJson('/api/v1/pagos', [], $sesionHeaders)->assertOk()->json('pago_id');

        $this->postJson('/api/v1/webhooks/mercadopago', [
            'type' => 'payment',
            'id' => 'MP-999',
            'external_reference' => (string) $pagoId,
        ])->assertOk();

        $this->assertDatabaseHas('pagos', ['id' => $pagoId, 'estado' => 'rechazado']);
        $this->assertDatabaseHas('cuentas', ['id' => $apertura['cuenta']['id'], 'estado' => 'solicita_pago']);

        // Reintento: un segundo pago para la misma cuenta puede iniciarse.
        $this->postJson('/api/v1/pagos', [], $sesionHeaders)->assertOk();
        $this->assertSame(2, Pago::where('cuenta_id', $apertura['cuenta']['id'])->count());
    }

    public function test_webhook_sin_referencia_es_ignorado_sin_alterar_pagos(): void
    {
        $this->postJson('/api/v1/webhooks/mercadopago', ['type' => 'payment', 'id' => 'MP-000'])
            ->assertOk();

        $this->assertSame(0, Pago::count());
    }
}
