<?php

namespace Tests\Feature\Admin;

use App\Models\ItemPedido;
use App\Models\Pedido;
use App\Models\Scopes\TenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * KDS — pantalla de cocina: comandas pendientes del local (§13).
 */
class CocinaKdsTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    /** Crea un pedido real (vía flujo del cliente) sobre la mesa dada. */
    private function pedirEn($mesa, $item, int $cantidad = 1): void
    {
        $ap = $this->abrirMesa($mesa);
        $this->postJson('/api/v1/pedidos', ['items' => [['menu_item_id' => $item->id, 'cantidad' => $cantidad]]], $this->headersSesion($ap['sesion_mesa']))
            ->assertCreated();
    }

    public function test_lista_las_comandas_pendientes_del_local(): void
    {
        ['mesa' => $mesa, 'item' => $item, 'tenant' => $tenant] = $this->crearEscenario();
        $this->pedirEn($mesa, $item, 2);
        $admin = $this->crearAdmin($tenant);

        $resp = $this->getJson('/api/v1/admin/cocina', $this->headersAdmin($admin))->assertOk();

        $this->assertCount(1, $resp->json('comandas'));
        $this->assertSame(1, $resp->json('total_lineas'));
        $this->assertSame($mesa->nombre, $resp->json('comandas.0.mesa'));
        $this->assertSame(2, $resp->json('comandas.0.items.0.cantidad'));
        $this->assertSame('pendiente', $resp->json('comandas.0.items.0.estado_cocina'));
    }

    public function test_los_platos_listos_desaparecen_de_cocina(): void
    {
        ['mesa' => $mesa, 'item' => $item, 'tenant' => $tenant] = $this->crearEscenario();
        $this->pedirEn($mesa, $item);
        $admin = $this->crearAdmin($tenant);
        $itemId = ItemPedido::withoutGlobalScope(TenantScope::class)->first()->id;

        // La cocina marca el plato como listo.
        $this->patchJson("/api/v1/admin/items-pedido/{$itemId}", ['estado_cocina' => 'listo'], $this->headersAdmin($admin))->assertOk();

        $resp = $this->getJson('/api/v1/admin/cocina', $this->headersAdmin($admin))->assertOk();
        $this->assertCount(0, $resp->json('comandas'));
        $this->assertSame(0, $resp->json('total_lineas'));
    }

    public function test_las_comandas_de_cuentas_cerradas_no_aparecen(): void
    {
        ['mesa' => $mesa, 'item' => $item, 'tenant' => $tenant] = $this->crearEscenario();
        $ap = $this->abrirMesa($mesa);
        $this->postJson('/api/v1/pedidos', ['items' => [['menu_item_id' => $item->id, 'cantidad' => 1]]], $this->headersSesion($ap['sesion_mesa']))->assertCreated();
        $admin = $this->crearAdmin($tenant);

        $this->postJson("/api/v1/admin/cuentas/{$ap['cuenta']['id']}/cerrar", [], $this->headersAdmin($admin))->assertOk();

        $this->assertCount(0, $this->getJson('/api/v1/admin/cocina', $this->headersAdmin($admin))->json('comandas'));
    }

    public function test_orden_fifo_la_comanda_mas_antigua_primero(): void
    {
        ['mesa' => $mesaA, 'item' => $item, 'tenant' => $tenant] = $this->crearEscenario();
        $mesaB = \App\Models\Mesa::factory()->create(['tenant_id' => $tenant->id]);

        $this->pedirEn($mesaA, $item);
        $this->pedirEn($mesaB, $item);

        // La comanda de A es más antigua (created_at no es fillable → update directo a la tabla).
        $pedidoA = Pedido::withoutGlobalScope(TenantScope::class)->orderBy('id')->first();
        \DB::table('pedidos')->where('id', $pedidoA->id)->update(['created_at' => now()->subMinutes(20)]);

        $admin = $this->crearAdmin($tenant);
        $comandas = $this->getJson('/api/v1/admin/cocina', $this->headersAdmin($admin))->json('comandas');

        $this->assertCount(2, $comandas);
        $this->assertSame($mesaA->nombre, $comandas[0]['mesa']);
        $this->assertGreaterThanOrEqual(20, $comandas[0]['minutos']);
    }

    public function test_aislamiento_cross_tenant(): void
    {
        ['mesa' => $mesa, 'item' => $item] = $this->crearEscenario();
        $this->pedirEn($mesa, $item);
        $adminAjeno = $this->crearAdmin(\App\Models\Tenant::factory()->create());

        $this->assertCount(0, $this->getJson('/api/v1/admin/cocina', $this->headersAdmin($adminAjeno))->json('comandas'));
    }

    public function test_el_staff_de_cocina_puede_ver_el_kds(): void
    {
        ['mesa' => $mesa, 'item' => $item, 'tenant' => $tenant] = $this->crearEscenario();
        $this->pedirEn($mesa, $item);
        $staff = $this->crearAdmin($tenant, 'staff');

        $this->getJson('/api/v1/admin/cocina', $this->headersAdmin($staff))->assertOk()->assertJsonCount(1, 'comandas');
    }
}
