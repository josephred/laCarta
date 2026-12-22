<?php

namespace Tests\Feature\Pagos;

use App\Models\CredencialPago;
use App\Models\Empresa;
use App\Models\Pago;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/** Cada local cobra con sus credenciales, y solo su dueño las administra. */
class CredencialesPorLocalTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.mercadopago.sandbox' => false, 'services.webpay.sandbox' => false]);
    }

    private function dueno($tenant): array
    {
        $empresa = Empresa::create(['nombre' => 'E']);
        $tenant->update(['empresa_id' => $empresa->id]);
        $u = $this->crearAdmin($tenant);
        $u->update(['empresa_id' => $empresa->id]);

        return $this->headersAdmin($u);
    }

    private function pagar(array $e)
    {
        $sesion = $this->headersSesion($this->abrirMesa($e['mesa'])['sesion_mesa']);
        $this->postJson('/api/v1/pedidos', ['items' => [['menu_item_id' => $e['item']->id, 'cantidad' => 1]]], $sesion)->assertCreated();

        return $this->postJson('/api/v1/pagos', [], $sesion);
    }

    public function test_cada_local_cobra_y_confirma_con_su_propia_cuenta(): void
    {
        $a = $this->crearEscenario();
        $b = $this->crearEscenario();
        $this->putJson('/api/v1/admin/cobros/mercadopago', ['access_token' => 'APP_USR-a'], $this->dueno($a['tenant']))->assertOk();
        $this->putJson('/api/v1/admin/cobros/mercadopago', ['access_token' => 'APP_USR-b'], $this->dueno($b['tenant']))->assertOk();
        Http::fake(['*/checkout/preferences' => Http::response(['id' => 'pref', 'init_point' => 'https://mp.test/x'])]);

        $this->pagar($a)->assertOk();
        $pagoB = $this->pagar($b)->assertOk()->json('pago_id');
        foreach (['a', 'b'] as $x) {
            Http::assertSent(fn ($r) => $r->hasHeader('Authorization', "Bearer APP_USR-$x"));
        }

        app(TenantContext::class)->clear();
        Http::fake(['*/v1/payments/77' => fn ($r) => Http::response($r->hasHeader('Authorization', 'Bearer APP_USR-b')
            ? ['id' => 77, 'status' => 'approved', 'external_reference' => (string) $pagoB] : [], $r->hasHeader('Authorization', 'Bearer APP_USR-b') ? 200 : 404)]);
        $this->postJson("/api/v1/webhooks/mercadopago/$pagoB", ['type' => 'payment', 'data' => ['id' => '77']])->assertOk();

        $this->assertSame('aprobado', Pago::withoutGlobalScopes()->find($pagoB)->estado);
    }

    public function test_un_pago_ajeno_del_mismo_local_no_aprueba_la_cuenta(): void
    {
        $e = $this->crearEscenario();
        CredencialPago::create(['tenant_id' => $e['tenant']->id, 'pasarela' => 'mercadopago', 'datos' => ['access_token' => 'APP_USR-a']]);
        Http::fake(['*/checkout/preferences' => Http::response(['id' => 'p', 'init_point' => 'x']),
            '*/v1/payments/77' => Http::response(['id' => 77, 'status' => 'approved', 'external_reference' => '99999'])]);
        $id = $this->pagar($e)->json('pago_id');

        $this->postJson("/api/v1/webhooks/mercadopago/$id", ['type' => 'payment', 'data' => ['id' => '77']])->assertOk();
        $this->assertDatabaseHas('pagos', ['id' => $id, 'estado' => 'pendiente']);
    }

    public function test_sin_credenciales_no_se_cobra_en_linea(): void
    {
        $e = $this->crearEscenario();
        $this->getJson('/api/v1/m/'.$e['mesa']->token_qr)->assertJsonPath('restaurante.pago_en_linea', false);
        $this->pagar($e)->assertStatus(422);
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_las_claves_se_guardan_cifradas_y_no_salen_por_la_api(): void
    {
        $e = $this->crearEscenario();
        $h = $this->dueno($e['tenant']);
        $clave = 'APP_USR-xyzzy-9876';

        $r = $this->putJson('/api/v1/admin/cobros/mercadopago', ['access_token' => $clave], $h)->assertOk()
            ->assertJsonPath('pasarelas.0.termina_en', '9876')->assertJsonPath('cobra_en_linea', true);
        $this->assertStringNotContainsString('xyzzy', $r->getContent());
        $this->assertStringNotContainsString('xyzzy', DB::table('credenciales_pago')->value('datos'));
        $this->assertStringNotContainsString('xyzzy', $this->getJson('/api/v1/m/'.$e['mesa']->token_qr)->getContent());
    }

    public function test_solo_el_dueno_y_solo_pasarelas_del_pais(): void
    {
        $e = $this->crearEscenario();
        $this->getJson('/api/v1/admin/cobros', $this->headersAdmin($this->crearAdmin($e['tenant'])))->assertForbidden();

        $e['tenant']->update(['pais' => 'AR', 'moneda' => 'ARS']);
        $h = $this->dueno($e['tenant']);
        $this->putJson('/api/v1/admin/cobros', ['pasarela' => 'webpay'], $h)->assertStatus(422);
        $this->putJson('/api/v1/admin/cobros/webpay', ['commerce_code' => '597055555532', 'api_key' => str_repeat('A', 64)], $h)->assertStatus(422);
        $this->putJson('/api/v1/admin/cobros', ['impuesto' => 10.5], $h)->assertOk()->assertJsonPath('impuesto.porcentaje', 10.5);
    }
}
