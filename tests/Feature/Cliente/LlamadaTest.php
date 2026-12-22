<?php

namespace Tests\Feature\Cliente;

use App\Models\LlamadaMesa;
use App\Models\Scopes\TenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * Timbre/campanilla y mensaje directo de la mesa al mozo (§13).
 */
class LlamadaTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    private function llamadas()
    {
        return LlamadaMesa::withoutGlobalScope(TenantScope::class);
    }

    public function test_timbre_crea_llamada_pendiente_y_evento(): void
    {
        ['mesa' => $mesa] = $this->crearEscenario();
        $ap = $this->abrirMesa($mesa);

        $this->postJson('/api/v1/llamadas', ['tipo' => 'timbre'], $this->headersSesion($ap['sesion_mesa']))
            ->assertCreated()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseHas('llamadas_mesa', ['mesa_id' => $mesa->id, 'tipo' => 'timbre', 'estado' => 'pendiente']);
        $this->assertDatabaseHas('eventos', ['tipo' => 'mesa.llamada', 'mesa_id' => $mesa->id]);
    }

    public function test_timbre_repetido_no_duplica_llamada_pendiente(): void
    {
        ['mesa' => $mesa] = $this->crearEscenario();
        $ap = $this->abrirMesa($mesa);
        $h = $this->headersSesion($ap['sesion_mesa']);

        $this->postJson('/api/v1/llamadas', ['tipo' => 'timbre'], $h)->assertCreated();
        $this->postJson('/api/v1/llamadas', ['tipo' => 'timbre'], $h)->assertOk()->assertJsonPath('repetida', true);

        $this->assertSame(1, $this->llamadas()->where('mesa_id', $mesa->id)->where('tipo', 'timbre')->count());
    }

    public function test_mensaje_directo_guarda_el_texto(): void
    {
        ['mesa' => $mesa] = $this->crearEscenario();
        $ap = $this->abrirMesa($mesa);

        $this->postJson('/api/v1/llamadas', ['tipo' => 'mensaje', 'mensaje' => '¿Nos traes más pan?'], $this->headersSesion($ap['sesion_mesa']))
            ->assertCreated();

        $this->assertDatabaseHas('llamadas_mesa', ['mesa_id' => $mesa->id, 'tipo' => 'mensaje', 'mensaje' => '¿Nos traes más pan?']);
    }

    public function test_mensaje_sin_texto_es_rechazado(): void
    {
        ['mesa' => $mesa] = $this->crearEscenario();
        $ap = $this->abrirMesa($mesa);

        $this->postJson('/api/v1/llamadas', ['tipo' => 'mensaje'], $this->headersSesion($ap['sesion_mesa']))
            ->assertStatus(422)->assertJsonValidationErrors('mensaje');
    }

    public function test_la_llamada_apunta_al_garzon_asignado_a_la_mesa(): void
    {
        ['mesa' => $mesa, 'tenant' => $tenant] = $this->crearEscenario();
        $garzon = $this->crearAdmin($tenant, 'staff');
        $mesa->update(['usuario_id' => $garzon->id]);

        $ap = $this->abrirMesa($mesa);
        $this->postJson('/api/v1/llamadas', ['tipo' => 'timbre'], $this->headersSesion($ap['sesion_mesa']))->assertCreated();

        $this->assertSame($garzon->id, $this->llamadas()->where('mesa_id', $mesa->id)->first()->usuario_id);
    }

    public function test_llamada_sin_sesion_de_mesa_es_rechazada(): void
    {
        $this->postJson('/api/v1/llamadas', ['tipo' => 'timbre'])->assertStatus(401);
    }
}
