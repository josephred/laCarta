<?php

namespace Tests\Feature\Cliente;

use App\Models\Cuenta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * §16 casos 7, 11: cierre de cuenta invalida sesiones; el token de sesión de mesa
 * solo autoriza su propia cuenta (imposible pedir/consultar otra mesa).
 */
class CuentaSesionTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    public function test_cerrar_cuenta_invalida_la_sesion_y_no_se_puede_pedir_mas(): void
    {
        ['mesa' => $mesa, 'item' => $item, 'tenant' => $tenant] = $this->crearEscenario();
        $apertura = $this->abrirMesa($mesa);
        $cuentaId = $apertura['cuenta']['id'];

        $admin = $this->crearAdmin($tenant);
        $this->postJson("/api/v1/admin/cuentas/{$cuentaId}/cerrar", [], $this->headersAdmin($admin))
            ->assertOk();

        $this->assertDatabaseHas('cuentas', ['id' => $cuentaId, 'estado' => 'cerrada']);

        $this->getJson('/api/v1/cuenta', $this->headersSesion($apertura['sesion_mesa']))
            ->assertStatus(401);

        $this->postJson('/api/v1/pedidos', [
            'items' => [['menu_item_id' => $item->id, 'cantidad' => 1]],
        ], $this->headersSesion($apertura['sesion_mesa']))->assertStatus(401);
    }

    public function test_el_token_de_sesion_solo_autoriza_su_propia_cuenta(): void
    {
        ['mesa' => $mesaA] = $this->crearEscenario();
        ['mesa' => $mesaB] = $this->crearEscenario();

        $sesionA = $this->abrirMesa($mesaA);
        $sesionB = $this->abrirMesa($mesaB);

        $this->assertNotSame($sesionA['cuenta']['id'], $sesionB['cuenta']['id']);

        $cuentaVistaConTokenA = $this->getJson('/api/v1/cuenta', $this->headersSesion($sesionA['sesion_mesa']))->json('cuenta');
        $cuentaVistaConTokenB = $this->getJson('/api/v1/cuenta', $this->headersSesion($sesionB['sesion_mesa']))->json('cuenta');

        // El token de A jamás puede resolver la cuenta de B (no hay mesa_id/cuenta_id en el input).
        $this->assertSame($sesionA['cuenta']['id'], $cuentaVistaConTokenA['id']);
        $this->assertSame($sesionB['cuenta']['id'], $cuentaVistaConTokenB['id']);
        $this->assertNotSame($cuentaVistaConTokenA['id'], $cuentaVistaConTokenB['id']);
    }

    public function test_token_de_sesion_inexistente_o_invalido_es_rechazado(): void
    {
        $this->getJson('/api/v1/cuenta', $this->headersSesion('token-que-no-existe'))
            ->assertStatus(401);
    }

    public function test_token_de_sesion_expirado_es_rechazado(): void
    {
        ['mesa' => $mesa] = $this->crearEscenario();
        $apertura = $this->abrirMesa($mesa);

        $cuenta = Cuenta::find($apertura['cuenta']['id']);
        $cuenta->sesiones()->update(['expira_at' => now()->subMinute()]);

        $this->getJson('/api/v1/cuenta', $this->headersSesion($apertura['sesion_mesa']))
            ->assertStatus(401);
    }
}
