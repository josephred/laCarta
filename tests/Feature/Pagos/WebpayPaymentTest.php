<?php

namespace Tests\Feature\Pagos;

use App\Models\Mesa;
use App\Models\Pago;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Services\Pagos\PasarelaPago;
use App\Services\Pagos\WebpayGateway;
use App\Services\Pagos\MercadoPagoGateway;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class WebpayPaymentTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    public function test_dynamic_binding_resolves_webpay_when_configured(): void
    {
        $tenant = Tenant::factory()->create(['config' => ['pasarela' => 'webpay']]);
        app(TenantContext::class)->set($tenant);

        $pasarela = app(PasarelaPago::class);
        $this->assertInstanceOf(WebpayGateway::class, $pasarela);
    }

    public function test_dynamic_binding_resolves_mercadopago_by_default(): void
    {
        $tenant = Tenant::factory()->create();
        app(TenantContext::class)->set($tenant);

        $pasarela = app(PasarelaPago::class);
        $this->assertInstanceOf(MercadoPagoGateway::class, $pasarela);
    }

    public function test_iniciar_pago_webpay_returns_redirection_and_sets_correct_method(): void
    {
        ['tenant' => $tenant, 'mesa' => $mesa, 'item' => $item] = $this->crearEscenario(['config' => ['pasarela' => 'webpay']]);
        app(TenantContext::class)->set($tenant);

        $ap = $this->abrirMesa($mesa);
        $sesionHeaders = $this->headersSesion($ap['sesion_mesa']);

        // Agregar pedido
        $this->postJson('/api/v1/pedidos', [
            'items' => [['menu_item_id' => $item->id, 'cantidad' => 1]],
        ], $sesionHeaders)->assertCreated();

        // Solicitar pago
        $this->postJson('/api/v1/cuenta/solicitar-pago', [], $sesionHeaders)->assertOk();

        // Crear pago
        $resp = $this->postJson('/api/v1/pagos', [], $sesionHeaders)
            ->assertOk()
            ->assertJsonStructure(['pago_id', 'checkout_url', 'estado']);

        $pagoId = $resp->json('pago_id');
        $checkoutUrl = $resp->json('checkout_url');

        $this->assertStringContainsString('/pago-simulado/' . $pagoId, $checkoutUrl);

        $pago = Pago::withoutGlobalScope(TenantScope::class)->find($pagoId);
        $this->assertSame('webpay', $pago->metodo);
        $this->assertSame('pendiente', $pago->estado);
    }

    public function test_callback_webpay_confirms_payment_and_redirects(): void
    {
        ['tenant' => $tenant, 'mesa' => $mesa, 'item' => $item] = $this->crearEscenario(['config' => ['pasarela' => 'webpay']]);
        app(TenantContext::class)->set($tenant);

        $ap = $this->abrirMesa($mesa);
        $sesionHeaders = $this->headersSesion($ap['sesion_mesa']);

        $this->postJson('/api/v1/pedidos', [
            'items' => [['menu_item_id' => $item->id, 'cantidad' => 1]],
        ], $sesionHeaders)->assertCreated();

        $this->postJson('/api/v1/cuenta/solicitar-pago', [], $sesionHeaders)->assertOk();

        $pagoId = $this->postJson('/api/v1/pagos', [], $sesionHeaders)->assertOk()->json('pago_id');

        // Simular redirección de vuelta desde Webpay
        $this->get('/webpay/callback?token_ws=SANDBOX-WEBPAY-' . $pagoId)
            ->assertRedirect('/m/' . $mesa->token_qr);

        $this->assertDatabaseHas('pagos', [
            'id' => $pagoId,
            'estado' => 'aprobado',
            'metodo' => 'webpay'
        ]);

        $this->assertDatabaseHas('cuentas', [
            'id' => $ap['cuenta']['id'],
            'estado' => 'pagada'
        ]);
    }
}
