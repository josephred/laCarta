<?php

namespace Tests\Feature\Admin;

use App\Models\CredencialPago;
use App\Models\Cuenta;
use App\Models\MenuItem;
use App\Models\ModificadorGrupo;
use App\Models\ModificadorOpcion;
use App\Models\Tenant;
use App\Models\Usuario;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/** Un dueño administra varios locales con un acceso; nadie más sale del suyo. */
class VariosLocalesTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    private function registrar(string $email = 'ana@x.cl', string $pais = 'CL'): array
    {
        $r = $this->postJson('/api/v1/admin/registro', ['restaurante' => 'Centro', 'pais' => $pais, 'nombre' => 'Ana', 'email' => $email,
            'password' => 'secret123', 'password_confirmation' => 'secret123', 'num_mesas' => 2])->assertCreated();

        return ['h' => ['Authorization' => 'Bearer '.$r->json('access_token')], 'local' => Tenant::find($r->json('usuario.restaurante.id'))];
    }

    private function nuevoLocal(array $h, array $over = [])
    {
        return $this->postJson('/api/v1/admin/locales', $over + ['nombre' => 'Playa', 'pais' => 'CL', 'num_mesas' => 3], $h);
    }

    private function entrar(array $h, int $id): array
    {
        return ['Authorization' => 'Bearer '.$this->postJson("/api/v1/admin/locales/$id/entrar", [], $h)->assertOk()->json('access_token')];
    }

    public function test_el_dueno_crea_otro_local_y_trabaja_en_cada_uno_por_separado(): void
    {
        ['h' => $h] = $this->registrar();
        $id = $this->nuevoLocal($h)->assertCreated()->json('local.id');
        $playa = $this->entrar($h, $id);

        $this->getJson('/api/v1/admin/mesas', $h)->assertJsonCount(2, 'mesas');
        $this->getJson('/api/v1/admin/mesas', $playa)->assertJsonCount(3, 'mesas');
        $this->getJson('/api/v1/admin/me', $playa)->assertJsonPath('usuario.restaurante.nombre', 'Playa')->assertJsonCount(2, 'usuario.locales');
        $this->getJson('/api/v1/admin/locales', $h)->assertJsonPath('locales.1.mesas', 3)->assertJsonPath('locales.0.actual', true);

        // El personal y las etiquetas creados en Playa son de Playa.
        $this->postJson('/api/v1/admin/usuarios', ['nombre' => 'Leo', 'email' => 'leo@x.cl', 'password' => 'secret123', 'rol' => 'staff'], $playa)->assertCreated();
        $this->assertDatabaseHas('usuarios', ['email' => 'leo@x.cl', 'tenant_id' => $id]);
        $this->postJson('/api/v1/admin/config/dietary-tags', ['tags' => [['id' => 'v', 'label' => 'Vegano', 'icon' => 'V']]], $playa)->assertOk();
        $this->assertArrayHasKey('dietary_tags', Tenant::find($id)->config);
    }

    public function test_nadie_entra_a_locales_de_otra_empresa(): void
    {
        ['h' => $h, 'local' => $ajeno] = $this->registrar();
        ['h' => $otra] = $this->registrar('eva@x.cl');
        $this->postJson("/api/v1/admin/locales/{$ajeno->id}/entrar", [], $otra)->assertNotFound();

        // Un administrador contratado no es dueño: ni crea locales ni usa un token de otro.
        $admin = $this->crearAdmin($ajeno);
        $this->nuevoLocal($this->headersAdmin($admin))->assertForbidden();
        $id = $this->nuevoLocal($h)->json('local.id');
        $falso = app(\App\Services\Auth\JwtService::class)->emitir($admin, $id)['access_token'];
        $this->getJson('/api/v1/admin/mesas', ['Authorization' => 'Bearer '.$falso])->assertUnauthorized();
    }

    public function test_un_administrador_no_puede_tomar_la_cuenta_del_dueno(): void
    {
        ['local' => $local, 'h' => $h] = $this->registrar();
        $dueno = Usuario::where('email', 'ana@x.cl')->first();
        $admin = $this->headersAdmin($this->crearAdmin($local));

        $this->putJson("/api/v1/admin/usuarios/{$dueno->id}", ['password' => 'robada123'], $admin)->assertForbidden();
        $this->deleteJson("/api/v1/admin/usuarios/{$dueno->id}", [], $admin)->assertForbidden();
        $this->putJson("/api/v1/admin/usuarios/{$dueno->id}", ['nombre' => 'Ana B', 'rol' => 'staff'], $h)->assertOk()->assertJsonPath('usuario.rol', 'admin_restaurante');
    }

    public function test_copiar_carta_y_cobros_crea_copias_independientes(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('menu/1/a.jpg', 'x');
        ['h' => $h, 'local' => $local] = $this->registrar();
        app(TenantContext::class)->set($local);
        $item = MenuItem::create(['categoria_id' => $local->categorias()->first()->id, 'nombre' => 'Lomo', 'precio' => 9000, 'orden' => 1, 'traducciones' => ['en' => ['nombre' => 'Loin']]]);
        $item->imagenes()->create(['url' => '/storage/menu/1/a.jpg', 'ruta' => 'menu/1/a.jpg', 'orden' => 1]);
        $grupo = ModificadorGrupo::create(['menu_item_id' => $item->id, 'nombre' => 'Punto', 'tipo' => 'unico', 'min' => 1, 'max' => 1, 'obligatorio' => true, 'orden' => 1]);
        ModificadorOpcion::create(['grupo_id' => $grupo->id, 'nombre' => 'Jugoso', 'precio_extra' => 0, 'orden' => 1]);
        CredencialPago::create(['pasarela' => 'mercadopago', 'datos' => ['access_token' => 'APP_USR-1']]);

        $id = $this->nuevoLocal($h, ['copiar_carta' => true, 'copiar_pagos' => true])->assertCreated()->json('local.id');

        $nuevo = Tenant::find($id);
        app(TenantContext::class)->set($nuevo);
        $copia = MenuItem::with(['grupos.opciones', 'imagenes', 'categoria'])->sole();
        $this->assertSame(['Lomo', 9000, $id, 'Jugoso', ['en' => ['nombre' => 'Loin']]],
            [$copia->nombre, $copia->precio, $copia->categoria->tenant_id, $copia->grupos[0]->opciones[0]->nombre, $copia->traducciones]);
        $this->assertNotSame('menu/1/a.jpg', $copia->imagenes[0]->ruta);
        Storage::disk('public')->assertExists($copia->imagenes[0]->ruta);
        $this->assertSame(['access_token' => 'APP_USR-1'], $nuevo->credencial('mercadopago'));

        $this->nuevoLocal($h, ['pais' => 'PE', 'copiar_carta' => true])->assertStatus(422);
        $this->nuevoLocal($h, ['pais' => 'PE'])->assertCreated();
    }

    public function test_ventas_de_todos_los_locales(): void
    {
        ['h' => $h, 'local' => $local] = $this->registrar();
        $this->nuevoLocal($h)->assertCreated();
        $ajeno = $this->registrar('eva@x.cl')['local'];
        foreach ([$local, $ajeno] as $t) {
            app(TenantContext::class)->set($t);
            Cuenta::create(['mesa_id' => $t->mesas()->first()->id, 'codigo' => 'A', 'estado' => 'pagada', 'total' => 7000, 'moneda' => 'CLP', 'abierta_at' => now(), 'cerrada_at' => now()]);
        }

        $this->getJson('/api/v1/admin/locales/ventas', $h)->assertOk()->assertJsonCount(2, 'locales')
            ->assertJsonPath('locales.0.ventas', 7000)->assertJsonPath('locales.1.ventas', 0);
    }

    public function test_cada_pais_queda_con_su_moneda_impuesto_y_pasarelas(): void
    {
        // Impuesto contenido en 10.000 (unidad mínima) con la tasa inicial de cada país.
        $esperado = ['CL' => ['CLP', 0, 1597, 2], 'AR' => ['ARS', 2, 1736, 1], 'PE' => ['PEN', 2, 1525, 1], 'CO' => ['COP', 0, 741, 1], 'BO' => ['BOB', 2, 1300, 0], 'VE' => ['VES', 2, 1379, 0]];
        $this->assertSame(array_keys($esperado), array_keys(config('paises')));

        foreach ($esperado as $pais => [$moneda, $decimales, $impuesto, $pasarelas]) {
            ['local' => $t] = $this->registrar("$pais@x.com", $pais);
            $this->assertSame([$moneda, $decimales, $impuesto, $pasarelas], [$t->moneda, $t->decimales(), $t->impuestoIncluido(10000), count($t->pasarelas())], $pais);
            $this->assertSame($pasarelas > 0, $t->cobraEnLinea(), $pais);
        }
    }
}
