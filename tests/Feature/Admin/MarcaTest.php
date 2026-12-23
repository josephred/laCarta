<?php

namespace Tests\Feature\Admin;

use App\Models\Empresa;
use App\Models\Tenant;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/** Cada local personaliza su nombre, imágenes y datos; el comensal los ve en la carta. */
class MarcaTest extends TestCase
{
    use RefreshDatabase, TenantTestHelpers;

    private const URL = '/api/v1/admin/marca';

    private function dueno(Tenant $local): array
    {
        $empresa = $local->empresa ?? Empresa::create(['nombre' => 'Grupo']);
        $local->update(['empresa_id' => $empresa->id]);

        return $this->headersAdmin(Usuario::factory()->create(['tenant_id' => $local->id, 'empresa_id' => $empresa->id, 'rol' => 'admin_restaurante']));
    }

    /** PNG real de 1×1: la validación lee el contenido, no la extensión. */
    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    }

    public function test_los_textos_se_guardan_normalizados_y_llegan_a_la_carta(): void
    {
        ['tenant' => $local, 'mesa' => $mesa] = $this->crearEscenario(['config' => ['iva' => 0.19, 'pasarela' => 'webpay']]);
        $h = $this->dueno($local);

        $this->putJson(self::URL, ['nombre' => 'Mar & Sal', 'frase' => 'Pesca del día', 'whatsapp' => '+56 9 1234 5678', 'horario' => '',
            'instagram' => 'https://www.instagram.com/mar.sal/?hl=es', 'web' => 'marysal.cl', 'wifi_red' => 'Clientes', 'wifi_clave' => '</script>"x'], $h)
            ->assertOk()->assertJsonPath('nombre', 'Mar & Sal')->assertJsonPath('marca.instagram', 'mar.sal')
            ->assertJsonPath('marca.web', 'https://marysal.cl')->assertJsonPath('marca.horario', null);

        $local->refresh();
        $this->assertSame([0.19, 'webpay'], [$local->config['iva'], $local->config['pasarela']]);   // no pisa el resto

        $this->get('/m/'.$mesa->token_qr)->assertOk()->assertSee('<title>Mar &amp; Sal</title>', false)
            ->assertSee('Pesca del día')->assertSee('Wifi y datos del local')->assertDontSee('</script>"x', false);
        $abierta = $this->abrirMesa($mesa)['restaurante'];
        $this->assertSame('Mar & Sal', $abierta['nombre']);
        $this->assertArrayNotHasKey('marca', $abierta['config']);

        // Vaciar un campo lo quita.
        $this->putJson(self::URL, ['nombre' => 'Mar & Sal', 'frase' => null], $h)->assertJsonPath('marca.frase', null)->assertJsonPath('marca.wifi_red', 'Clientes');
    }

    public function test_rechaza_datos_invalidos(): void
    {
        $h = $this->dueno(Tenant::factory()->create());

        $this->putJson(self::URL, ['nombre' => '', 'web' => 'javascript:alert(1)', 'whatsapp' => '912345678', 'instagram' => 'https://facebook.com/x', 'wifi_clave' => 'abc'], $h)
            ->assertStatus(422)->assertJsonValidationErrors(['nombre', 'web', 'whatsapp', 'instagram', 'wifi_red']);
        $this->postJson(self::URL.'/logo', ['file' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')], $h)
            ->assertStatus(422)->assertJsonPath('message', 'Sube una imagen JPG, PNG o WebP de hasta 5 MB.');
        $this->postJson(self::URL.'/fondo', ['file' => $this->png()], $h)->assertNotFound();
    }

    public function test_cambiar_y_quitar_el_logo_borra_el_archivo_anterior(): void
    {
        Storage::fake('public');
        ['tenant' => $local, 'mesa' => $mesa] = $this->crearEscenario();
        $h = $this->dueno($local);
        $ruta = fn () => $local->refresh()->config['marca']['logo'] ?? null;

        $url = $this->postJson(self::URL.'/logo', ['file' => $this->png()], $h)->assertOk()->json('marca.logo');
        $primera = $ruta();
        $this->assertStringEndsWith($primera, $url);
        $this->get('/m/'.$mesa->token_qr)->assertSee('<img class="lc-logo" src="'.$url.'"', false)->assertSee('og:image', false);
        $this->getJson('/api/v1/admin/me', $h)->assertJsonPath('usuario.restaurante.logo', $url);
        $this->get('/storage/'.$primera)->assertOk();   // también en hostings sin `storage:link`

        $this->postJson(self::URL.'/logo', ['file' => $this->png()], $h)->assertOk();
        Storage::disk('public')->assertMissing($primera)->assertExists($segunda = $ruta());

        $this->deleteJson(self::URL.'/logo', [], $h)->assertOk()->assertJsonPath('marca.logo', null);
        Storage::disk('public')->assertMissing($segunda);
        $this->assertNull($ruta());
    }

    public function test_solo_el_dueno_y_solo_en_su_local(): void
    {
        $local = Tenant::factory()->create();
        $ajeno = Tenant::factory()->create();
        $h = $this->dueno($local);

        $this->putJson(self::URL, ['nombre' => 'Otro'], $this->headersAdmin($this->crearAdmin($local)))->assertForbidden();
        $this->putJson(self::URL, ['nombre' => 'Mío'], $h)->assertOk();
        $this->assertSame($ajeno->nombre, $ajeno->fresh()->nombre);
    }

    public function test_una_sucursal_copia_la_imagen_del_negocio_pero_no_los_datos_del_lugar(): void
    {
        Storage::fake('public');
        $local = Tenant::factory()->create();
        $h = $this->dueno($local);
        $this->putJson(self::URL, ['nombre' => 'Centro', 'frase' => 'Desde 1987', 'instagram' => '@centro', 'direccion' => 'Calle 1', 'wifi_red' => 'Centro'], $h)->assertOk();
        $this->postJson(self::URL.'/logo', ['file' => $this->png()], $h)->assertOk();

        $crear = fn (bool $copiar) => Tenant::find($this->postJson('/api/v1/admin/locales',
            ['nombre' => 'Playa', 'pais' => 'PE', 'num_mesas' => 1, 'copiar_marca' => $copiar], $h)->assertCreated()->json('local.id'));

        $marca = $crear(true)->config['marca'];
        $this->assertEqualsCanonicalizing(['logo', 'frase', 'instagram'], array_keys($marca));
        $this->assertNotSame($local->refresh()->config['marca']['logo'], $marca['logo']);
        Storage::disk('public')->assertExists($marca['logo']);
        $this->assertArrayNotHasKey('marca', $crear(false)->config);
    }

    public function test_un_qr_desconocido_abre_la_pagina_sin_datos_de_nadie(): void
    {
        $this->get('/m/no-existe')->assertOk()->assertSee('<title>lacarta</title>', false)->assertSee('const LOCAL = null', false);
    }
}
