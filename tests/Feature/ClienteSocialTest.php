<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\ClienteIdentidad;
use App\Services\ClienteSocialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Two\User as SocialUser;
use Tests\TestCase;

/**
 * §16 caso 10: login social nuevo crea el cliente global; un segundo restaurante
 * reconoce al mismo cliente sin volver a registrarse (§7).
 */
class ClienteSocialTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_social_nuevo_crea_cliente_e_identidad(): void
    {
        $svc = app(ClienteSocialService::class);
        $social = SocialUser::fake(['id' => 'google-uid-1', 'email' => 'ana@example.com', 'name' => 'Ana']);

        $cliente = $svc->encontrarOCrear('google', $social);

        $this->assertDatabaseHas('clientes', ['id' => $cliente->id, 'email' => 'ana@example.com']);
        $this->assertDatabaseHas('cliente_identidades', [
            'cliente_id' => $cliente->id,
            'proveedor' => 'google',
            'proveedor_uid' => 'google-uid-1',
        ]);
        $this->assertSame(1, Cliente::count());
    }

    public function test_mismo_cliente_es_reconocido_en_otro_restaurante_sin_duplicarse(): void
    {
        $svc = app(ClienteSocialService::class);
        $social = SocialUser::fake(['id' => 'google-uid-1', 'email' => 'ana@example.com', 'name' => 'Ana']);

        // Primer restaurante.
        $clienteEnTenantA = $svc->encontrarOCrear('google', $social);

        // Segundo restaurante: mismo cliente global reconocido, ningún registro nuevo.
        $clienteEnTenantB = $svc->encontrarOCrear('google', $social);

        $this->assertSame($clienteEnTenantA->id, $clienteEnTenantB->id);
        $this->assertSame(1, Cliente::count());
        $this->assertSame(1, ClienteIdentidad::count());
    }

    public function test_login_con_otro_proveedor_y_mismo_email_se_vincula_al_cliente_existente(): void
    {
        $svc = app(ClienteSocialService::class);

        $porGoogle = $svc->encontrarOCrear('google', SocialUser::fake([
            'id' => 'google-uid-1', 'email' => 'ana@example.com', 'name' => 'Ana',
        ]));

        $porFacebook = $svc->encontrarOCrear('facebook', SocialUser::fake([
            'id' => 'fb-uid-9', 'email' => 'ana@example.com', 'name' => 'Ana',
        ]));

        $this->assertSame($porGoogle->id, $porFacebook->id);
        $this->assertSame(1, Cliente::count());
        $this->assertSame(2, ClienteIdentidad::count());
    }
}
