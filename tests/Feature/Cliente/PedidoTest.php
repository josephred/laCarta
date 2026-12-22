<?php

namespace Tests\Feature\Cliente;

use App\Models\Pedido;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * §16 casos 4, 5, 12, 14: creación de pedidos, concurrencia/totales, idempotencia
 * y defensas (IDOR de ítem entre tenants, precio manipulado por el cliente).
 */
class PedidoTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    public function test_crea_pedido_con_snapshot_de_precio_e_ignora_precio_manipulado_por_el_cliente(): void
    {
        ['mesa' => $mesa, 'item' => $item] = $this->crearEscenario();
        $apertura = $this->abrirMesa($mesa);

        $resp = $this->postJson('/api/v1/pedidos', [
            'items' => [
                // 'precio' no existe en la validación: el cliente intenta pagar 1 en vez del real.
                ['menu_item_id' => $item->id, 'cantidad' => 2, 'precio' => 1],
            ],
        ], $this->headersSesion($apertura['sesion_mesa']));

        $resp->assertCreated();
        $esperado = $item->precio * 2;
        $this->assertSame($esperado, $resp->json('pedido.total'));
        $this->assertSame($item->precio, $resp->json('pedido.items.0.precio_unitario'));
        $this->assertSame($esperado, $resp->json('cuenta.total'));
    }

    public function test_menu_item_de_otro_tenant_es_rechazado(): void
    {
        ['mesa' => $mesaA] = $this->crearEscenario();
        ['item' => $itemDeOtroTenant] = $this->crearEscenario();

        $apertura = $this->abrirMesa($mesaA);

        $resp = $this->postJson('/api/v1/pedidos', [
            'items' => [['menu_item_id' => $itemDeOtroTenant->id, 'cantidad' => 1]],
        ], $this->headersSesion($apertura['sesion_mesa']));

        $resp->assertStatus(422);
        $this->assertSame(0, Pedido::count());
    }

    public function test_reintento_con_misma_idempotency_key_no_duplica_el_pedido(): void
    {
        ['mesa' => $mesa, 'item' => $item] = $this->crearEscenario();
        $apertura = $this->abrirMesa($mesa);
        $headers = $this->headersSesion($apertura['sesion_mesa']) + ['Idempotency-Key' => 'clave-fija-123'];
        $body = ['items' => [['menu_item_id' => $item->id, 'cantidad' => 1]]];

        $primero = $this->postJson('/api/v1/pedidos', $body, $headers)->assertCreated();
        $segundo = $this->postJson('/api/v1/pedidos', $body, $headers)->assertCreated();

        $this->assertSame($primero->json('pedido.id'), $segundo->json('pedido.id'));
        $this->assertSame(1, Pedido::count());
        $this->assertSame($item->precio, $segundo->json('cuenta.total'));
    }

    public function test_varios_pedidos_sobre_la_misma_cuenta_mantienen_el_total_consistente(): void
    {
        ['mesa' => $mesa, 'item' => $item] = $this->crearEscenario();

        // Dos comensales (dispositivos) distintos en la misma mesa (§16 caso 3+4).
        $dispositivoA = $this->abrirMesa($mesa);
        $dispositivoB = $this->abrirMesa($mesa, ['sesion' => 'otro-dispositivo-no-existe']);

        $this->postJson('/api/v1/pedidos',
            ['items' => [['menu_item_id' => $item->id, 'cantidad' => 1]]],
            $this->headersSesion($dispositivoA['sesion_mesa'])
        )->assertCreated();

        $this->postJson('/api/v1/pedidos',
            ['items' => [['menu_item_id' => $item->id, 'cantidad' => 3]]],
            $this->headersSesion($dispositivoB['sesion_mesa'])
        )->assertCreated();

        $cuenta = $this->getJson('/api/v1/cuenta', $this->headersSesion($dispositivoA['sesion_mesa']))->json('cuenta');

        $this->assertSame($item->precio * 4, $cuenta['total']);
        $this->assertCount(2, $cuenta['pedidos']);
    }

    public function test_pedido_sin_token_de_sesion_es_rechazado(): void
    {
        ['item' => $item] = $this->crearEscenario();

        $this->postJson('/api/v1/pedidos', [
            'items' => [['menu_item_id' => $item->id, 'cantidad' => 1]],
        ])->assertStatus(401);
    }
}
