<?php

namespace Tests\Feature\Admin;

use App\Models\Tenant;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * Mantenedor de garzones/personal: alta, listado, edición y baja (§3).
 */
class GarzonMantenedorTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    public function test_admin_da_de_alta_un_garzon(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = $this->crearAdmin($tenant);

        $this->postJson('/api/v1/admin/usuarios', [
            'nombre' => 'Pedro Mozo', 'email' => 'pedro@resto.cl', 'password' => 'secret123', 'rol' => 'staff',
        ], $this->headersAdmin($admin))->assertCreated()->assertJsonPath('usuario.rol', 'staff');

        $this->assertDatabaseHas('usuarios', ['email' => 'pedro@resto.cl', 'tenant_id' => $tenant->id, 'rol' => 'staff', 'estado' => 'activo']);
    }

    public function test_el_garzon_creado_puede_iniciar_sesion(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = $this->crearAdmin($tenant);

        $this->postJson('/api/v1/admin/usuarios', [
            'nombre' => 'Pedro', 'email' => 'pedro@resto.cl', 'password' => 'secret123', 'rol' => 'staff',
        ], $this->headersAdmin($admin))->assertCreated();

        $this->postJson('/api/v1/admin/login', ['email' => 'pedro@resto.cl', 'password' => 'secret123'])
            ->assertOk()->assertJsonPath('usuario.rol', 'staff');
    }

    public function test_listado_solo_muestra_personal_del_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = $this->crearAdmin($tenant);
        $this->crearAdmin($tenant, 'staff');
        $this->crearAdmin(Tenant::factory()->create(), 'staff'); // otro tenant

        $usuarios = collect($this->getJson('/api/v1/admin/usuarios', $this->headersAdmin($admin))->json('usuarios'));

        $this->assertCount(2, $usuarios); // admin + 1 garzón del propio tenant
        $this->assertTrue($usuarios->every(fn ($u) => in_array($u['rol'], ['admin_restaurante', 'staff'], true)));
    }

    public function test_email_duplicado_es_rechazado(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = $this->crearAdmin($tenant);
        $existente = $this->crearAdmin($tenant, 'staff');

        $this->postJson('/api/v1/admin/usuarios', [
            'nombre' => 'Otro', 'email' => $existente->email, 'password' => 'secret123', 'rol' => 'staff',
        ], $this->headersAdmin($admin))->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_password_corta_es_rechazada(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = $this->crearAdmin($tenant);

        $this->postJson('/api/v1/admin/usuarios', [
            'nombre' => 'X', 'email' => 'x@resto.cl', 'password' => '123', 'rol' => 'staff',
        ], $this->headersAdmin($admin))->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_editar_garzon_actualiza_nombre_rol_y_estado(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = $this->crearAdmin($tenant);
        $garzon = $this->crearAdmin($tenant, 'staff');

        $this->putJson("/api/v1/admin/usuarios/{$garzon->id}", [
            'nombre' => 'Nuevo Nombre', 'rol' => 'admin_restaurante', 'estado' => 'inactivo',
        ], $this->headersAdmin($admin))->assertOk();

        $this->assertDatabaseHas('usuarios', ['id' => $garzon->id, 'nombre' => 'Nuevo Nombre', 'rol' => 'admin_restaurante', 'estado' => 'inactivo']);
    }

    public function test_cambiar_password_permite_entrar_con_la_nueva(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = $this->crearAdmin($tenant);
        $garzon = $this->crearAdmin($tenant, 'staff');

        $this->putJson("/api/v1/admin/usuarios/{$garzon->id}", ['password' => 'nuevaclave1'], $this->headersAdmin($admin))->assertOk();

        $this->postJson('/api/v1/admin/login', ['email' => $garzon->email, 'password' => 'nuevaclave1'])->assertOk();
    }

    public function test_desactivar_garzon_lo_deja_inactivo(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = $this->crearAdmin($tenant);
        $garzon = $this->crearAdmin($tenant, 'staff');

        $this->deleteJson("/api/v1/admin/usuarios/{$garzon->id}", [], $this->headersAdmin($admin))->assertOk();

        $this->assertDatabaseHas('usuarios', ['id' => $garzon->id, 'estado' => 'inactivo']);
    }

    public function test_no_se_puede_editar_personal_de_otro_tenant(): void
    {
        $admin = $this->crearAdmin(Tenant::factory()->create());
        $ajeno = $this->crearAdmin(Tenant::factory()->create(), 'staff');

        $this->putJson("/api/v1/admin/usuarios/{$ajeno->id}", ['nombre' => 'hack'], $this->headersAdmin($admin))->assertNotFound();
    }

    public function test_un_garzon_no_puede_administrar_personal(): void
    {
        $tenant = Tenant::factory()->create();
        $staff = $this->crearAdmin($tenant, 'staff');

        $this->getJson('/api/v1/admin/usuarios', $this->headersAdmin($staff))->assertStatus(403);
        $this->postJson('/api/v1/admin/usuarios', [
            'nombre' => 'X', 'email' => 'x@y.cl', 'password' => 'secret123', 'rol' => 'staff',
        ], $this->headersAdmin($staff))->assertStatus(403);
    }
}
