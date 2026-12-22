<?php

namespace Tests\Feature\Cliente;

use App\Models\Cuenta;
use App\Models\Mesa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * §16 casos 1-3: apertura de mesa por QR.
 */
class AbrirMesaTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    public function test_abre_mesa_valida_y_devuelve_carta_y_sesion(): void
    {
        ['mesa' => $mesa, 'item' => $item, 'tenant' => $tenant] = $this->crearEscenario();

        $json = $this->abrirMesa($mesa);

        $this->assertSame($tenant->nombre, $json['restaurante']['nombre']);
        $this->assertSame($mesa->nombre, $json['mesa']['nombre']);
        $this->assertNotEmpty($json['sesion_mesa']);
        $this->assertSame('abierta', $json['cuenta']['estado']);
        $this->assertSame($item->nombre, $json['carta'][0]['items'][0]['nombre']);

        $this->assertDatabaseHas('cuentas', ['mesa_id' => $mesa->id, 'estado' => 'abierta']);
    }

    public function test_token_qr_inexistente_devuelve_404_generico(): void
    {
        $resp = $this->getJson('/api/v1/m/00000000-0000-0000-0000-000000000000');

        $resp->assertNotFound();
        $this->assertArrayNotHasKey('restaurante', $resp->json());
    }

    public function test_mesa_inactiva_devuelve_404(): void
    {
        ['mesa' => $mesa] = $this->crearEscenario();
        $mesa->update(['estado' => 'inactiva']);

        $this->getJson('/api/v1/m/'.$mesa->token_qr)->assertNotFound();
    }

    public function test_token_rotado_deja_de_resolver_la_mesa(): void
    {
        ['mesa' => $mesa] = $this->crearEscenario();
        $tokenViejo = $mesa->token_qr;

        // Rotación del QR (§8): el token impreso anteriormente queda inválido.
        $mesa->update(['token_qr' => (string) \Illuminate\Support\Str::uuid()]);

        $this->getJson('/api/v1/m/'.$tokenViejo)->assertNotFound();
        $this->getJson('/api/v1/m/'.$mesa->fresh()->token_qr)->assertOk();
    }

    public function test_reabrir_con_el_mismo_token_de_sesion_reutiliza_cuenta_y_sesion(): void
    {
        ['mesa' => $mesa] = $this->crearEscenario();

        $primero = $this->abrirMesa($mesa);
        $segundo = $this->abrirMesa($mesa, ['sesion' => $primero['sesion_mesa']]);

        $this->assertSame($primero['sesion_mesa'], $segundo['sesion_mesa']);
        $this->assertSame($primero['cuenta']['id'], $segundo['cuenta']['id']);
        $this->assertSame(1, Cuenta::where('mesa_id', $mesa->id)->count());
    }

    public function test_dos_dispositivos_en_la_misma_mesa_comparten_la_misma_cuenta(): void
    {
        ['mesa' => $mesa] = $this->crearEscenario();

        // Dos escaneos independientes (sin token previo) = dos dispositivos distintos.
        $dispositivoA = $this->abrirMesa($mesa);
        $dispositivoB = $this->abrirMesa($mesa);

        $this->assertNotSame($dispositivoA['sesion_mesa'], $dispositivoB['sesion_mesa']);
        $this->assertSame($dispositivoA['cuenta']['id'], $dispositivoB['cuenta']['id']);
        $this->assertSame(1, Cuenta::where('mesa_id', $mesa->id)->where('estado', 'abierta')->count());
    }
}
