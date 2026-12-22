<?php

namespace Tests\Feature\Pagos;

use App\Models\Cuenta;
use App\Models\Pago;
use App\Services\Pagos\MercadoPagoGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakePasarelaPago;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * Una cuenta que ya pidió pagar sigue siendo la cuenta de la mesa hasta saldarse:
 * no desaparece del panel ni se duplica al recargar la carta.
 */
class CuentaEnPagoTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->bind(MercadoPagoGateway::class, fn () => new FakePasarelaPago('aprobado')); // sin red
    }

    /** Mesa con un pedido de 10.000 y el pago ya solicitado. */
    private function mesaPidiendoPagar(int $propina = 0): array
    {
        $e = $this->crearEscenario();
        $apertura = $this->abrirMesa($e['mesa']);
        $sesion = $this->headersSesion($apertura['sesion_mesa']);
        $this->postJson('/api/v1/pedidos', ['items' => [['menu_item_id' => $e['item']->id, 'cantidad' => 2]]], $sesion)->assertCreated();
        $this->postJson('/api/v1/cuenta/solicitar-pago', ['propina' => $propina], $sesion)->assertOk();

        return $e + ['sesion' => $sesion, 'cuentaId' => $apertura['cuenta']['id'], 'admin' => $this->headersAdmin($this->crearAdmin($e['tenant']))];
    }

    private function pagar(int $monto, array $sesion): void
    {
        $id = $this->postJson('/api/v1/pagos', ['monto' => $monto], $sesion)->assertOk()->json('pago_id');
        $this->postJson('/api/v1/webhooks/mercadopago', ['type' => 'payment', 'id' => 'T-'.$id, 'external_reference' => (string) $id])->assertOk();
    }

    public function test_la_cuenta_que_pide_pagar_sigue_en_el_tablero_y_en_su_detalle(): void
    {
        ['mesa' => $mesa, 'cuentaId' => $id, 'admin' => $admin] = $this->mesaPidiendoPagar();

        $this->getJson('/api/v1/admin/mesas', $admin)->assertOk()
            ->assertJsonPath('mesas.0.cuenta.id', $id)
            ->assertJsonPath('mesas.0.cuenta.estado', 'solicita_pago');
        $this->getJson("/api/v1/admin/mesas/{$mesa->id}/cuenta", $admin)->assertOk()->assertJsonPath('cuenta.id', $id);
    }

    public function test_recargar_tras_un_pago_parcial_conserva_la_cuenta_y_el_saldo(): void
    {
        ['mesa' => $mesa, 'cuentaId' => $id, 'sesion' => $sesion] = $this->mesaPidiendoPagar();
        $this->pagar(4000, $sesion);

        // Con la sesión guardada y también al escanear el QR desde otro teléfono.
        foreach ([$sesion, []] as $headers) {
            $this->getJson('/api/v1/m/'.$mesa->token_qr, $headers)->assertOk()
                ->assertJsonPath('cuenta.id', $id)
                ->assertJsonPath('cuenta.saldo_pendiente', 6000);
        }
        $this->assertSame(1, Cuenta::withoutGlobalScopes()->where('mesa_id', $mesa->id)->count());

        $this->pagar(6000, $sesion);
        $this->assertDatabaseHas('cuentas', ['id' => $id, 'estado' => 'pagada']);
    }

    public function test_el_efectivo_cobra_solo_lo_que_falta(): void
    {
        ['cuentaId' => $id, 'sesion' => $sesion, 'admin' => $admin] = $this->mesaPidiendoPagar();
        $this->pagar(4000, $sesion);

        $this->postJson("/api/v1/admin/cuentas/{$id}/cobrar-efectivo", [], $admin)->assertOk();

        $this->assertDatabaseHas('pagos', ['cuenta_id' => $id, 'metodo' => 'efectivo', 'monto' => 6000]);
        $this->assertSame(10000, (int) Pago::withoutGlobalScopes()->where('cuenta_id', $id)->where('estado', 'aprobado')->sum('monto'));
        $this->assertDatabaseHas('cuentas', ['id' => $id, 'estado' => 'pagada']);
    }

    public function test_la_propina_enviada_con_el_pago_no_suma_el_iva_otra_vez(): void
    {
        ['cuentaId' => $id, 'sesion' => $sesion] = $this->mesaPidiendoPagar();

        $this->postJson('/api/v1/pagos', ['propina' => 1000], $sesion)->assertOk();

        $this->assertDatabaseHas('cuentas', ['id' => $id, 'subtotal' => 10000, 'propina' => 1000, 'total' => 11000]);
        $this->assertDatabaseHas('pagos', ['cuenta_id' => $id, 'monto' => 11000]);
    }
}
