<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * §16 caso 6: el cambio de estado de un pedido en el panel debe quedar disponible
 * para el cliente vía polling con cursor (`GET /eventos?since=`).
 */
class PedidoEstadoTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    public function test_cambio_de_estado_de_pedido_es_visible_por_polling_para_cliente_y_panel(): void
    {
        ['mesa' => $mesa, 'item' => $item, 'tenant' => $tenant] = $this->crearEscenario();
        $apertura = $this->abrirMesa($mesa);
        $sesionHeaders = $this->headersSesion($apertura['sesion_mesa']);

        $pedido = $this->postJson('/api/v1/pedidos', [
            'items' => [['menu_item_id' => $item->id, 'cantidad' => 1]],
        ], $sesionHeaders)->assertCreated()->json('pedido');

        $cursorInicial = $this->getJson('/api/v1/eventos?since=0', $sesionHeaders)->json('cursor');

        $admin = $this->crearAdmin($tenant);
        $this->patchJson("/api/v1/admin/pedidos/{$pedido['id']}", ['estado' => 'en_preparacion'], $this->headersAdmin($admin))
            ->assertOk()
            ->assertJsonPath('pedido.estado', 'en_preparacion');

        $eventosCliente = $this->getJson('/api/v1/eventos?since='.$cursorInicial, $sesionHeaders)->json('eventos');
        $tipos = collect($eventosCliente)->pluck('tipo');

        $this->assertTrue($tipos->contains('pedido.estado'));

        $eventosPanel = $this->getJson('/api/v1/admin/eventos?since=0', $this->headersAdmin($admin))->json('eventos');
        $this->assertTrue(collect($eventosPanel)->pluck('tipo')->contains('pedido.estado'));
    }

    public function test_cambio_de_estado_de_cocina_kds_emite_evento(): void
    {
        ['mesa' => $mesa, 'item' => $item, 'tenant' => $tenant] = $this->crearEscenario();
        $apertura = $this->abrirMesa($mesa);

        $pedido = $this->postJson('/api/v1/pedidos', [
            'items' => [['menu_item_id' => $item->id, 'cantidad' => 1]],
        ], $this->headersSesion($apertura['sesion_mesa']))->assertCreated()->json('pedido');

        $itemId = $pedido['items'][0]['id'];
        $admin = $this->crearAdmin($tenant);

        $this->patchJson("/api/v1/admin/items-pedido/{$itemId}", ['estado_cocina' => 'preparando'], $this->headersAdmin($admin))
            ->assertOk()
            ->assertJsonPath('estado_cocina', 'preparando');

        $eventos = $this->getJson('/api/v1/admin/eventos?since=0', $this->headersAdmin($admin))->json('eventos');
        $this->assertTrue(collect($eventos)->pluck('tipo')->contains('item.cocina'));
    }
}
