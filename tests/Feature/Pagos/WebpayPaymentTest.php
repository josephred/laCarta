<?php

namespace Tests\Feature\Pagos;

use App\Models\CredencialPago;
use App\Models\Pago;
use App\Models\Tenant;
use App\Services\Pagos\MercadoPagoGateway;
use App\Services\Pagos\PasarelaPago;
use App\Services\Pagos\WebpayGateway;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/** Webpay Plus de punta a punta, con las respuestas de Transbank simuladas (sin red). */
class WebpayPaymentTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    private const API = 'https://webpay3gint.transbank.cl/rswebpaytransaction/api/webpay/v1.2/transactions';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    /** Mesa con una cuenta de 5.000 y un pago Webpay iniciado con las credenciales del local. */
    private function pagoIniciado(array $body = []): array
    {
        config(['services.webpay.sandbox' => false]);
        $e = $this->crearEscenario(['config' => ['iva' => 0.19, 'pasarela' => 'webpay']]);
        CredencialPago::create(['tenant_id' => $e['tenant']->id, 'pasarela' => 'webpay', 'datos' => [
            'commerce_code' => WebpayGateway::COMERCIO_PRUEBAS, 'api_key' => str_repeat('A', 64),
        ]]);
        Http::fake([self::API => Http::response(['token' => 'tok123', 'url' => 'https://webpay3gint.transbank.cl/webpayserver/initTransaction'])]);

        $ap = $this->abrirMesa($e['mesa']);
        $sesion = $this->headersSesion($ap['sesion_mesa']);
        $this->postJson('/api/v1/pedidos', ['items' => [['menu_item_id' => $e['item']->id, 'cantidad' => 1]]], $sesion)->assertCreated();
        $resp = $this->postJson('/api/v1/pagos', $body, $sesion)->assertOk();

        // El retorno llega en otra petición, sin local en contexto (así fallaba antes).
        app(TenantContext::class)->clear();

        return $e + ['pago' => Pago::withoutGlobalScopes()->find($resp->json('pago_id')), 'url' => $resp->json('checkout_url')];
    }

    private function transbankResponde(Pago $pago, array $over = []): void
    {
        Http::fake([self::API.'/tok123' => Http::response($over + [
            'status' => 'AUTHORIZED', 'response_code' => 0, 'amount' => $pago->monto, 'buy_order' => WebpayGateway::ordenCompra($pago),
            'authorization_code' => '1213', 'payment_type_code' => 'VD', 'card_detail' => ['card_number' => '6623'],
        ])]);
    }

    public function test_la_pasarela_depende_de_la_eleccion_y_del_pais(): void
    {
        $resolver = function (Tenant $t) {
            app(TenantContext::class)->set($t);

            return app(PasarelaPago::class);
        };

        $this->assertInstanceOf(WebpayGateway::class, $resolver(Tenant::factory()->create(['config' => ['pasarela' => 'webpay']])));
        $this->assertInstanceOf(MercadoPagoGateway::class, $resolver(Tenant::factory()->create()));
        $this->assertInstanceOf(MercadoPagoGateway::class, $resolver(Tenant::factory()->argentino()->create(['config' => ['pasarela' => 'webpay']])));
    }

    public function test_iniciar_crea_la_transaccion_y_lleva_al_formulario_de_transbank(): void
    {
        ['pago' => $pago, 'url' => $url] = $this->pagoIniciado();

        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->url() === self::API
            && $r->hasHeader('Tbk-Api-Key-Id', WebpayGateway::COMERCIO_PRUEBAS)
            && $r['amount'] === 5000 && strlen($r['buy_order']) <= 26 && $r['return_url'] === route('webpay.callback'));
        $this->assertSame('webpay', $pago->metodo);
        $this->get($url)->assertOk()->assertSee('https://webpay3gint.transbank.cl/webpayserver/initTransaction')->assertSee('tok123');
        $this->get('/webpay/redirect/otro')->assertNotFound();
    }

    public function test_el_retorno_aprobado_confirma_y_recargar_no_lo_duplica(): void
    {
        ['pago' => $pago] = $this->pagoIniciado();
        $this->transbankResponde($pago);

        $this->get('/webpay/callback?token_ws=tok123')->assertOk()->assertSee('Pago aprobado')->assertSee('1213');
        $this->get('/webpay/callback?token_ws=tok123')->assertOk()->assertSee('Pago aprobado');

        $this->assertDatabaseHas('pagos', ['id' => $pago->id, 'estado' => 'aprobado']);
        $this->assertDatabaseHas('cuentas', ['id' => $pago->cuenta_id, 'estado' => 'pagada']);
        $this->assertDatabaseCount('eventos', 3);   // cuenta.abierta, pedido.creado, pago.aprobado
        Http::assertSentCount(1);                    // un solo commit
    }

    public function test_un_pago_parcial_deja_la_cuenta_abierta(): void
    {
        ['pago' => $pago] = $this->pagoIniciado(['monto' => 2000]);
        $this->transbankResponde($pago);

        $this->get('/webpay/callback?token_ws=tok123')->assertOk()->assertSee('saldo pendiente')->assertSee('Volver a la mesa');
        $this->assertDatabaseHas('cuentas', ['id' => $pago->cuenta_id, 'estado' => 'abierta']);
    }

    public function test_solo_aprueba_si_transbank_autoriza_este_pago(): void
    {
        ['pago' => $pago] = $this->pagoIniciado();

        foreach ([['response_code' => -1], ['status' => 'FAILED'], ['buy_order' => '999-otro'], ['amount' => 1]] as $caso) {
            Http::swap(new \Illuminate\Http\Client\Factory);
            $this->transbankResponde($pago, $caso);
            $this->get('/webpay/callback?token_ws=tok123')->assertOk()->assertSee('El pago no se realizó');
            $this->assertDatabaseHas('pagos', ['id' => $pago->id, 'estado' => 'rechazado']);
        }
        $this->assertDatabaseHas('cuentas', ['id' => $pago->cuenta_id, 'estado' => 'abierta']);
    }

    public function test_anular_o_dejar_vencer_no_cobra_ni_consulta_a_transbank(): void
    {
        ['pago' => $pago] = $this->pagoIniciado();
        $orden = WebpayGateway::ordenCompra($pago);

        foreach (["TBK_TOKEN=tok123&TBK_ORDEN_COMPRA=$orden&TBK_ID_SESION=x", "TBK_ORDEN_COMPRA=$orden&TBK_ID_SESION=x", 'TBK_TOKEN=tok123&token_ws=tok123'] as $qs) {
            $pago->update(['estado' => 'pendiente']);
            $this->get('/webpay/callback?'.$qs)->assertOk()->assertSee('El pago no se realizó');
            $this->assertDatabaseHas('pagos', ['id' => $pago->id, 'estado' => 'rechazado']);
        }
        Http::assertSentCount(1);

        // En integración Transbank vuelve por POST.
        $this->post('/webpay/callback', ['TBK_TOKEN' => 'tok123'])->assertOk();
        // Adivinar el número de otro pago no sirve.
        $this->get("/webpay/callback?TBK_ORDEN_COMPRA={$pago->id}-000000000000")->assertNotFound();
    }

    public function test_si_transbank_no_responde_queda_pendiente_y_recargar_lo_resuelve(): void
    {
        ['pago' => $pago] = $this->pagoIniciado();
        Http::fake([self::API.'/tok123' => Http::sequence()->push([], 500)->push([], 500)
            ->push(['error_message' => 'ya confirmada'], 422)
            ->push(['status' => 'AUTHORIZED', 'response_code' => 0, 'amount' => 5000, 'buy_order' => WebpayGateway::ordenCompra($pago)])]);

        $this->get('/webpay/callback?token_ws=tok123')->assertOk()->assertSee('Estamos confirmando tu pago');
        $this->assertDatabaseHas('pagos', ['id' => $pago->id, 'estado' => 'pendiente']);

        $this->get('/webpay/callback?token_ws=tok123')->assertOk()->assertSee('Pago aprobado');
    }

    public function test_si_no_se_puede_abrir_webpay_el_comensal_recibe_un_aviso(): void
    {
        config(['services.webpay.sandbox' => false]);
        $e = $this->crearEscenario(['config' => ['pasarela' => 'webpay']]);
        CredencialPago::create(['tenant_id' => $e['tenant']->id, 'pasarela' => 'webpay', 'datos' => ['commerce_code' => '597012345678', 'api_key' => 'x']]);
        Http::fake(['https://webpay3g.transbank.cl/*' => Http::response(['error_message' => 'Not Authorized'], 401)]);   // código real ⇒ producción

        $sesion = $this->headersSesion($this->abrirMesa($e['mesa'])['sesion_mesa']);
        $this->postJson('/api/v1/pedidos', ['items' => [['menu_item_id' => $e['item']->id, 'cantidad' => 1]]], $sesion)->assertCreated();
        $this->postJson('/api/v1/pagos', [], $sesion)->assertStatus(502)->assertJsonPath('message', fn ($m) => str_contains($m, 'mozo'));
        $this->assertDatabaseHas('pagos', ['estado' => 'rechazado']);
    }
}
