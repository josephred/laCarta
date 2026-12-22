<?php

namespace Tests\Feature\Admin;

use App\Models\Categoria;
use App\Models\MenuItem;
use App\Models\MenuItemImagen;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * Carta enriquecida (§5.2 extendido): descripción breve + detallada y varias imágenes
 * por ítem (subidas o por URL), con aislamiento cross-tenant.
 */
class CartaImagenesTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    public function test_guarda_descripcion_breve_y_detallada_en_el_menu_item(): void
    {
        $tenant = Tenant::factory()->create();
        $cat = Categoria::factory()->create(['tenant_id' => $tenant->id]);
        $admin = $this->crearAdmin($tenant);

        $resp = $this->postJson('/api/v1/admin/menu-items', [
            'categoria_id' => $cat->id,
            'nombre' => 'Lomo a lo pobre',
            'precio' => 12900,
            'descripcion' => 'Con papas fritas y huevo',
            'descripcion_detallada' => 'Lomo liso a la plancha sobre papas fritas, cebolla caramelizada y dos huevos.',
        ], $this->headersAdmin($admin));

        $resp->assertCreated()
            ->assertJsonPath('item.descripcion', 'Con papas fritas y huevo')
            ->assertJsonPath('item.descripcion_detallada', 'Lomo liso a la plancha sobre papas fritas, cebolla caramelizada y dos huevos.');
    }

    public function test_subir_imagen_por_archivo_la_guarda_en_disco_y_la_asocia(): void
    {
        Storage::fake('public');
        $tenant = Tenant::factory()->create();
        $item = MenuItem::factory()->create(['tenant_id' => $tenant->id, 'categoria_id' => Categoria::factory()->create(['tenant_id' => $tenant->id])->id]);
        $admin = $this->crearAdmin($tenant);

        $resp = $this->postJson("/api/v1/admin/menu-items/{$item->id}/imagenes", [
            'file' => UploadedFile::fake()->create('plato.jpg', 500, 'image/jpeg'),
        ], $this->headersAdmin($admin));

        $resp->assertCreated();
        $this->assertSame(1, $item->imagenes()->count());
        $ruta = MenuItemImagen::withoutGlobalScope(TenantScope::class)->first()->ruta;
        Storage::disk('public')->assertExists($ruta);
    }

    public function test_agregar_imagen_por_url_externa(): void
    {
        $tenant = Tenant::factory()->create();
        $item = MenuItem::factory()->create(['tenant_id' => $tenant->id, 'categoria_id' => Categoria::factory()->create(['tenant_id' => $tenant->id])->id]);
        $admin = $this->crearAdmin($tenant);

        $this->postJson("/api/v1/admin/menu-items/{$item->id}/imagenes", [
            'url' => 'https://cdn.example.com/plato.jpg',
        ], $this->headersAdmin($admin))->assertCreated()->assertJsonPath('imagen.url', 'https://cdn.example.com/plato.jpg');

        $this->assertDatabaseHas('menu_item_imagenes', ['menu_item_id' => $item->id, 'url' => 'https://cdn.example.com/plato.jpg', 'ruta' => null]);
    }

    public function test_la_carta_del_cliente_expone_imagenes_y_descripcion_detallada(): void
    {
        ['mesa' => $mesa, 'item' => $item] = $this->crearEscenario();
        $item->update(['descripcion' => 'Breve', 'descripcion_detallada' => 'Texto largo del plato.']);
        $item->imagenes()->create(['tenant_id' => $item->tenant_id, 'url' => 'https://cdn.example.com/a.jpg', 'orden' => 1]);
        $item->imagenes()->create(['tenant_id' => $item->tenant_id, 'url' => 'https://cdn.example.com/b.jpg', 'orden' => 2]);

        $carta = $this->abrirMesa($mesa)['carta'];
        $itemJson = collect($carta)->flatMap(fn ($c) => $c['items'])->firstWhere('id', $item->id);

        $this->assertSame('Breve', $itemJson['descripcion']);
        $this->assertSame('Texto largo del plato.', $itemJson['descripcion_detallada']);
        $this->assertSame(['https://cdn.example.com/a.jpg', 'https://cdn.example.com/b.jpg'], $itemJson['imagenes']);
        $this->assertSame('https://cdn.example.com/a.jpg', $itemJson['imagen_url']); // portada
    }

    public function test_imagen_url_legado_se_usa_como_portada_si_no_hay_imagenes(): void
    {
        ['mesa' => $mesa, 'item' => $item] = $this->crearEscenario();
        $item->update(['imagen_url' => 'https://cdn.example.com/legado.jpg']);

        $carta = $this->abrirMesa($mesa)['carta'];
        $itemJson = collect($carta)->flatMap(fn ($c) => $c['items'])->firstWhere('id', $item->id);

        $this->assertSame(['https://cdn.example.com/legado.jpg'], $itemJson['imagenes']);
    }

    public function test_borrar_imagen_elimina_registro_y_archivo(): void
    {
        Storage::fake('public');
        $tenant = Tenant::factory()->create();
        $item = MenuItem::factory()->create(['tenant_id' => $tenant->id, 'categoria_id' => Categoria::factory()->create(['tenant_id' => $tenant->id])->id]);
        $admin = $this->crearAdmin($tenant);

        $imgId = $this->postJson("/api/v1/admin/menu-items/{$item->id}/imagenes", [
            'file' => UploadedFile::fake()->create('x.png', 300, 'image/png'),
        ], $this->headersAdmin($admin))->json('imagen.id');
        $ruta = MenuItemImagen::withoutGlobalScope(TenantScope::class)->find($imgId)->ruta;

        $this->deleteJson("/api/v1/admin/menu-items/{$item->id}/imagenes/{$imgId}", [], $this->headersAdmin($admin))
            ->assertOk();

        $this->assertDatabaseMissing('menu_item_imagenes', ['id' => $imgId]);
        Storage::disk('public')->assertMissing($ruta);
    }

    public function test_no_se_puede_agregar_imagen_a_un_item_de_otro_tenant(): void
    {
        ['item' => $itemOtroTenant] = $this->crearEscenario();
        $tenantPropio = Tenant::factory()->create();
        $admin = $this->crearAdmin($tenantPropio);

        $this->postJson("/api/v1/admin/menu-items/{$itemOtroTenant->id}/imagenes", [
            'url' => 'https://cdn.example.com/hack.jpg',
        ], $this->headersAdmin($admin))->assertNotFound();

        $this->assertSame(0, MenuItemImagen::withoutGlobalScope(TenantScope::class)->count());
    }

    public function test_rechaza_archivo_que_no_es_imagen(): void
    {
        Storage::fake('public');
        $tenant = Tenant::factory()->create();
        $item = MenuItem::factory()->create(['tenant_id' => $tenant->id, 'categoria_id' => Categoria::factory()->create(['tenant_id' => $tenant->id])->id]);
        $admin = $this->crearAdmin($tenant);

        $this->postJson("/api/v1/admin/menu-items/{$item->id}/imagenes", [
            'file' => UploadedFile::fake()->create('malicioso.pdf', 100, 'application/pdf'),
        ], $this->headersAdmin($admin))->assertStatus(422)->assertJsonValidationErrors('file');
    }
}
