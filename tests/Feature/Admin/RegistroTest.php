<?php

namespace Tests\Feature\Admin;

use App\Models\Categoria;
use App\Models\Mesa;
use App\Models\Tenant;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * Alta self-service de un restaurante (§1, §2): crea tenant + admin + datos iniciales,
 * auto-loguea, aísla por tenant y valida entradas.
 */
class RegistroTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    private function payload(array $over = []): array
    {
        return array_merge([
            'restaurante' => 'La Parrilla',
            'pais' => 'CL',
            'nombre' => 'Ana Admin',
            'email' => 'ana@laparrilla.cl',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'num_mesas' => 3,
        ], $over);
    }

    public function test_registro_crea_tenant_admin_carta_y_mesas_y_devuelve_jwt(): void
    {
        $resp = $this->postJson('/api/v1/admin/registro', $this->payload());

        $resp->assertCreated();
        $resp->assertJsonPath('usuario.rol', 'admin_restaurante');
        $resp->assertJsonPath('usuario.restaurante.moneda', 'CLP');
        $this->assertNotEmpty($resp->json('access_token'));

        $tenant = Tenant::where('nombre', 'La Parrilla')->firstOrFail();
        $this->assertSame(0.19, $tenant->config['iva']);
        $this->assertSame('America/Santiago', $tenant->zona_horaria);

        $this->assertDatabaseHas('usuarios', ['email' => 'ana@laparrilla.cl', 'tenant_id' => $tenant->id, 'rol' => 'admin_restaurante']);
        $this->assertSame(4, Categoria::withoutGlobalScope(\App\Models\Scopes\TenantScope::class)->where('tenant_id', $tenant->id)->count());
        $this->assertSame(3, Mesa::withoutGlobalScope(\App\Models\Scopes\TenantScope::class)->where('tenant_id', $tenant->id)->count());
    }

    public function test_el_jwt_devuelto_permite_operar_el_panel_del_nuevo_tenant(): void
    {
        $resp = $this->postJson('/api/v1/admin/registro', $this->payload());
        $token = $resp->json('access_token');

        $mesas = $this->getJson('/api/v1/admin/mesas', ['Authorization' => 'Bearer '.$token]);
        $mesas->assertOk();
        $this->assertCount(3, $mesas->json('mesas'));
    }

    public function test_el_admin_registrado_puede_iniciar_sesion(): void
    {
        $this->postJson('/api/v1/admin/registro', $this->payload())->assertCreated();

        $this->postJson('/api/v1/admin/login', ['email' => 'ana@laparrilla.cl', 'password' => 'secret123'])
            ->assertOk()
            ->assertJsonPath('usuario.rol', 'admin_restaurante');
    }

    public function test_pais_argentina_configura_moneda_zona_e_iva(): void
    {
        $this->postJson('/api/v1/admin/registro', $this->payload(['pais' => 'AR', 'email' => 'ar@resto.com']))
            ->assertCreated()
            ->assertJsonPath('usuario.restaurante.moneda', 'ARS');

        $tenant = Tenant::firstOrFail();
        $this->assertSame(0.21, $tenant->config['iva']);
        $this->assertSame('America/Argentina/Buenos_Aires', $tenant->zona_horaria);
    }

    public function test_email_duplicado_es_rechazado(): void
    {
        $this->postJson('/api/v1/admin/registro', $this->payload())->assertCreated();

        $this->postJson('/api/v1/admin/registro', $this->payload(['restaurante' => 'Otro']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        $this->assertSame(1, Usuario::count());
        $this->assertSame(1, Tenant::count());
    }

    public function test_password_sin_confirmacion_es_rechazado(): void
    {
        $this->postJson('/api/v1/admin/registro', $this->payload(['password_confirmation' => 'distinta']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');

        $this->assertSame(0, Tenant::count());
    }

    public function test_pais_invalido_es_rechazado(): void
    {
        $this->postJson('/api/v1/admin/registro', $this->payload(['pais' => 'XX']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('pais');
    }

    public function test_restaurantes_con_el_mismo_nombre_reciben_slugs_distintos(): void
    {
        $this->postJson('/api/v1/admin/registro', $this->payload(['email' => 'a@x.com']))->assertCreated();
        $this->postJson('/api/v1/admin/registro', $this->payload(['email' => 'b@x.com']))->assertCreated();

        $slugs = Tenant::pluck('slug');
        $this->assertSame($slugs->count(), $slugs->unique()->count(), 'Los slugs deben ser únicos');
        $this->assertTrue($slugs->contains('la-parrilla'));
        $this->assertTrue($slugs->contains('la-parrilla-2'));
    }

    public function test_registro_es_atomico_no_deja_tenant_sin_admin_si_falla(): void
    {
        // Un tenant previo con el mismo slug no debe impedir el registro (se resuelve el slug),
        // pero un fallo de validación (email duplicado) no debe crear tenant huérfano.
        $this->postJson('/api/v1/admin/registro', $this->payload())->assertCreated();
        $tenantsAntes = Tenant::count();

        $this->postJson('/api/v1/admin/registro', $this->payload(['restaurante' => 'La Parrilla']))
            ->assertStatus(422);

        $this->assertSame($tenantsAntes, Tenant::count());
    }
}
