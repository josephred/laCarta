<?php

namespace Tests\Feature\Admin;

use App\Models\LlamadaMesa;
use App\Models\Mesa;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * Administración de sectores/garzones y módulo del mozo (§3, §13).
 */
class GarzonSectorTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    /** Crea tenant + admin + N mesas con sector. */
    private function conMesas(): array
    {
        $tenant = Tenant::factory()->create();
        $admin = $this->crearAdmin($tenant);
        $garzon = $this->crearAdmin($tenant, 'staff');
        $m1 = Mesa::factory()->create(['tenant_id' => $tenant->id, 'sector' => 'Terraza']);
        $m2 = Mesa::factory()->create(['tenant_id' => $tenant->id, 'sector' => 'Terraza']);
        $m3 = Mesa::factory()->create(['tenant_id' => $tenant->id, 'sector' => 'VIP']);

        return compact('tenant', 'admin', 'garzon', 'm1', 'm2', 'm3');
    }

    public function test_asignar_garzon_a_un_sector_actualiza_todas_sus_mesas(): void
    {
        ['admin' => $admin, 'garzon' => $g, 'm1' => $m1, 'm2' => $m2, 'm3' => $m3] = $this->conMesas();

        $this->postJson('/api/v1/admin/sectores/asignar-garzon', ['sector' => 'Terraza', 'usuario_id' => $g->id], $this->headersAdmin($admin))
            ->assertOk()->assertJsonPath('mesas_actualizadas', 2);

        $this->assertSame($g->id, $m1->fresh()->usuario_id);
        $this->assertSame($g->id, $m2->fresh()->usuario_id);
        $this->assertNull($m3->fresh()->usuario_id); // otro sector, intacto
    }

    public function test_asignar_garzon_a_una_mesa(): void
    {
        ['admin' => $admin, 'garzon' => $g, 'm1' => $m1] = $this->conMesas();

        $this->postJson("/api/v1/admin/mesas-admin/{$m1->id}/asignar-garzon", ['usuario_id' => $g->id], $this->headersAdmin($admin))
            ->assertOk();

        $this->assertSame($g->id, $m1->fresh()->usuario_id);
    }

    public function test_crear_mesa_con_garzon_asigna_correctamente(): void
    {
        ['admin' => $admin, 'garzon' => $g] = $this->conMesas();

        $resp = $this->postJson('/api/v1/admin/mesas-admin', [
            'nombre' => 'Mesa Nueva',
            'sector' => 'Terraza',
            'capacidad' => 4,
            'usuario_id' => $g->id
        ], $this->headersAdmin($admin))
            ->assertCreated()
            ->assertJsonPath('mesa.usuario_id', $g->id);

        $this->assertSame($g->id, Mesa::find($resp->json('mesa.id'))->usuario_id);
    }

    public function test_editar_mesa_con_garzon_asigna_correctamente(): void
    {
        ['admin' => $admin, 'garzon' => $g, 'm1' => $m1] = $this->conMesas();

        $this->putJson("/api/v1/admin/mesas-admin/{$m1->id}", [
            'nombre' => 'Mesa Modificada',
            'usuario_id' => $g->id
        ], $this->headersAdmin($admin))
            ->assertOk()
            ->assertJsonPath('mesa.usuario_id', $g->id);

        $this->assertSame($g->id, $m1->fresh()->usuario_id);
    }

    public function test_crear_mesa_con_garzon_ajeno_retorna_422(): void
    {
        ['admin' => $admin] = $this->conMesas();
        $ajeno = $this->crearAdmin(Tenant::factory()->create(), 'staff');

        $this->postJson('/api/v1/admin/mesas-admin', [
            'nombre' => 'Mesa Invalida',
            'usuario_id' => $ajeno->id
        ], $this->headersAdmin($admin))
            ->assertStatus(422);
    }

    public function test_editar_mesa_con_garzon_ajeno_retorna_422(): void
    {
        ['admin' => $admin, 'm1' => $m1] = $this->conMesas();
        $ajeno = $this->crearAdmin(Tenant::factory()->create(), 'staff');

        $this->putJson("/api/v1/admin/mesas-admin/{$m1->id}", [
            'usuario_id' => $ajeno->id
        ], $this->headersAdmin($admin))
            ->assertStatus(422);

        $this->assertNull($m1->fresh()->usuario_id);
    }

    public function test_no_se_puede_asignar_un_garzon_de_otro_tenant(): void
    {
        ['admin' => $admin, 'm1' => $m1] = $this->conMesas();
        $ajeno = $this->crearAdmin(Tenant::factory()->create(), 'staff');

        $this->postJson("/api/v1/admin/mesas-admin/{$m1->id}/asignar-garzon", ['usuario_id' => $ajeno->id], $this->headersAdmin($admin))
            ->assertStatus(422);

        $this->assertNull($m1->fresh()->usuario_id);
    }

    public function test_renombrar_sector_actualiza_las_mesas(): void
    {
        ['admin' => $admin, 'm1' => $m1] = $this->conMesas();

        $this->postJson('/api/v1/admin/sectores/renombrar', ['sector' => 'Terraza', 'nuevo' => 'Terraza Norte'], $this->headersAdmin($admin))
            ->assertOk()->assertJsonPath('mesas_actualizadas', 2);

        $this->assertSame('Terraza Norte', $m1->fresh()->sector);
    }

    public function test_sectores_index_agrupa_mesas_por_sector(): void
    {
        ['admin' => $admin] = $this->conMesas();

        $resp = $this->getJson('/api/v1/admin/sectores', $this->headersAdmin($admin))->assertOk();
        $sectores = collect($resp->json('sectores'));

        $this->assertEqualsCanonicalizing(['Terraza', 'VIP'], $sectores->pluck('nombre')->all());
        $this->assertSame(2, $sectores->firstWhere('nombre', 'Terraza')['num_mesas']);
    }

    public function test_staff_no_puede_administrar_sectores(): void
    {
        ['garzon' => $g] = $this->conMesas();

        $this->getJson('/api/v1/admin/sectores', $this->headersAdmin($g))->assertStatus(403);
        $this->postJson('/api/v1/admin/sectores/renombrar', ['sector' => 'x', 'nuevo' => 'y'], $this->headersAdmin($g))->assertStatus(403);
    }

    public function test_mis_mesas_solo_devuelve_las_asignadas_al_garzon(): void
    {
        ['garzon' => $g, 'm1' => $m1, 'm2' => $m2, 'm3' => $m3] = $this->conMesas();
        $m1->update(['usuario_id' => $g->id]);
        $m2->update(['usuario_id' => $g->id]);

        $resp = $this->getJson('/api/v1/admin/mis-mesas', $this->headersAdmin($g))->assertOk();
        $ids = collect($resp->json('mesas'))->pluck('id');

        $this->assertEqualsCanonicalizing([$m1->id, $m2->id], $ids->all());
        $this->assertFalse($ids->contains($m3->id));
    }

    public function test_garzon_ve_las_llamadas_de_sus_mesas_y_no_las_de_otro(): void
    {
        ['tenant' => $tenant, 'garzon' => $gA, 'm1' => $mA, 'm3' => $mB] = $this->conMesas();
        $gB = $this->crearAdmin($tenant, 'staff');
        $mA->update(['usuario_id' => $gA->id]);
        $mB->update(['usuario_id' => $gB->id]);

        // Cada mesa toca su campanilla.
        $this->postJson('/api/v1/llamadas', ['tipo' => 'timbre'], $this->headersSesion($this->abrirMesa($mA)['sesion_mesa']))->assertCreated();
        $this->postJson('/api/v1/llamadas', ['tipo' => 'timbre'], $this->headersSesion($this->abrirMesa($mB)['sesion_mesa']))->assertCreated();

        $llamadasA = collect($this->getJson('/api/v1/admin/llamadas', $this->headersAdmin($gA))->json('llamadas'));

        $this->assertCount(1, $llamadasA);
        $this->assertSame($mA->id, $llamadasA->first()['mesa_id']);
    }

    public function test_atender_marca_la_llamada_como_atendida(): void
    {
        ['garzon' => $g, 'm1' => $m1] = $this->conMesas();
        $m1->update(['usuario_id' => $g->id]);
        $this->postJson('/api/v1/llamadas', ['tipo' => 'timbre'], $this->headersSesion($this->abrirMesa($m1)['sesion_mesa']))->assertCreated();
        $llamadaId = LlamadaMesa::withoutGlobalScope(TenantScope::class)->first()->id;

        $this->postJson("/api/v1/admin/llamadas/{$llamadaId}/atender", [], $this->headersAdmin($g))->assertOk();

        $this->assertDatabaseHas('llamadas_mesa', ['id' => $llamadaId, 'estado' => 'atendida']);
    }

    public function test_staff_no_puede_atender_llamada_de_otro_garzon(): void
    {
        ['tenant' => $tenant, 'garzon' => $gA, 'm3' => $mB] = $this->conMesas();
        $gB = $this->crearAdmin($tenant, 'staff');
        $mB->update(['usuario_id' => $gB->id]);
        $this->postJson('/api/v1/llamadas', ['tipo' => 'timbre'], $this->headersSesion($this->abrirMesa($mB)['sesion_mesa']))->assertCreated();
        $llamadaId = LlamadaMesa::withoutGlobalScope(TenantScope::class)->first()->id;

        $this->postJson("/api/v1/admin/llamadas/{$llamadaId}/atender", [], $this->headersAdmin($gA))->assertStatus(403);
    }

    public function test_el_tablero_expone_garzon_y_llamadas_pendientes(): void
    {
        ['admin' => $admin, 'garzon' => $g, 'm1' => $m1] = $this->conMesas();
        $m1->update(['usuario_id' => $g->id]);
        $this->postJson('/api/v1/llamadas', ['tipo' => 'timbre'], $this->headersSesion($this->abrirMesa($m1)['sesion_mesa']))->assertCreated();

        $mesas = collect($this->getJson('/api/v1/admin/mesas', $this->headersAdmin($admin))->json('mesas'));
        $mesaJson = $mesas->firstWhere('id', $m1->id);

        $this->assertSame($g->id, $mesaJson['garzon']['id']);
        $this->assertSame(1, $mesaJson['llamadas_pendientes']);
    }
}
