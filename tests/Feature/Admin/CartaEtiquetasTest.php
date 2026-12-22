<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/** El editor recibe y guarda etiquetas dietéticas y textos en inglés, y la carta los muestra. */
class CartaEtiquetasTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    public function test_guarda_y_devuelve_alergenos_y_traducciones(): void
    {
        ['tenant' => $tenant, 'mesa' => $mesa, 'item' => $item] = $this->crearEscenario();
        $admin = $this->headersAdmin($this->crearAdmin($tenant));
        $datos = ['alergenos' => ['gluten'], 'traducciones' => ['en' => ['nombre' => 'Beef pie']]];

        $this->putJson("/api/v1/admin/menu-items/{$item->id}", $datos, $admin)->assertOk()
            ->assertJsonPath('item.alergenos', ['gluten'])
            ->assertJsonPath('item.traducciones.en.nombre', 'Beef pie');
        // El editor se llena con el listado: si no trajera las traducciones, el siguiente guardado las borraría.
        $this->getJson('/api/v1/admin/menu-items', $admin)->assertOk()
            ->assertJsonPath('items.0.traducciones.en.nombre', 'Beef pie');

        $carta = $this->abrirMesa($mesa, ['lang' => 'en'])['carta'];
        $this->assertSame('Beef pie', $carta[0]['items'][0]['nombre']);
        $this->assertSame(['gluten'], $carta[0]['items'][0]['alergenos']);
    }
}
