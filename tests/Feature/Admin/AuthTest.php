<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * §16 caso 13: acceso a rutas admin sin JWT o con rol insuficiente → 401/403.
 * Además: aislamiento multi-tenant en el panel (§6, §18).
 */
class AuthTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    public function test_login_admin_devuelve_jwt_y_perfil(): void
    {
        $tenant = \App\Models\Tenant::factory()->create();
        $admin = $this->crearAdmin($tenant);

        $resp = $this->postJson('/api/v1/admin/login', [
            'email' => $admin->email,
            'password' => 'secret123',
        ]);

        $resp->assertOk();
        $this->assertNotEmpty($resp->json('access_token'));
        $this->assertSame($tenant->id, $resp->json('usuario.tenant_id'));
    }

    public function test_login_con_credenciales_invalidas_es_rechazado(): void
    {
        $tenant = \App\Models\Tenant::factory()->create();
        $admin = $this->crearAdmin($tenant);

        $this->postJson('/api/v1/admin/login', [
            'email' => $admin->email,
            'password' => 'incorrecta',
        ])->assertStatus(422);
    }

    public function test_ruta_admin_sin_token_devuelve_401(): void
    {
        $this->getJson('/api/v1/admin/mesas')->assertStatus(401);
    }

    public function test_ruta_admin_con_token_invalido_devuelve_401(): void
    {
        $this->getJson('/api/v1/admin/mesas', ['Authorization' => 'Bearer token-invalido'])
            ->assertStatus(401);
    }

    public function test_staff_no_puede_acceder_a_configuracion_de_categorias(): void
    {
        $tenant = \App\Models\Tenant::factory()->create();
        $staff = $this->crearAdmin($tenant, 'staff');

        $this->getJson('/api/v1/admin/categorias', $this->headersAdmin($staff))
            ->assertStatus(403);
    }

    public function test_staff_si_puede_operar_el_tablero_de_mesas(): void
    {
        $tenant = \App\Models\Tenant::factory()->create();
        $staff = $this->crearAdmin($tenant, 'staff');

        $this->getJson('/api/v1/admin/mesas', $this->headersAdmin($staff))->assertOk();
    }

    public function test_admin_no_ve_mesas_ni_pedidos_de_otro_tenant(): void
    {
        ['mesa' => $mesaOtroTenant] = $this->crearEscenario();
        $tenantPropio = \App\Models\Tenant::factory()->create();
        $admin = $this->crearAdmin($tenantPropio);

        $resp = $this->getJson('/api/v1/admin/mesas', $this->headersAdmin($admin));
        $resp->assertOk();
        $ids = collect($resp->json('mesas'))->pluck('id');
        $this->assertFalse($ids->contains($mesaOtroTenant->id));

        // Intentar operar directamente por id sobre la mesa de otro tenant: no debe resolver (404).
        $this->getJson("/api/v1/admin/mesas/{$mesaOtroTenant->id}/cuenta", $this->headersAdmin($admin))
            ->assertNotFound();
    }
}
