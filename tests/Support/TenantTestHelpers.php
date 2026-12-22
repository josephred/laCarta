<?php

namespace Tests\Support;

use App\Models\Categoria;
use App\Models\Mesa;
use App\Models\MenuItem;
use App\Models\Tenant;
use App\Models\Usuario;
use App\Services\Auth\JwtService;

/**
 * Helpers comunes para los Feature tests (§16 de Objetivo.md): construir un tenant
 * con carta y mesa, abrir mesa por QR y emitir JWT de admin sin pasar por HTTP.
 */
trait TenantTestHelpers
{
    protected function crearAdmin(Tenant $tenant, string $rol = 'admin_restaurante'): Usuario
    {
        return Usuario::factory()->create(['tenant_id' => $tenant->id, 'rol' => $rol]);
    }

    protected function jwtPara(Usuario $usuario): string
    {
        return app(JwtService::class)->emitir($usuario)['access_token'];
    }

    protected function headersAdmin(Usuario $usuario): array
    {
        return ['Authorization' => 'Bearer '.$this->jwtPara($usuario)];
    }

    protected function headersSesion(string $token): array
    {
        return ['X-Sesion-Mesa' => $token];
    }

    /** Crea tenant + categoría + ítem de carta + mesa libre. */
    protected function crearEscenario(array $tenantAttrs = []): array
    {
        $tenant = Tenant::factory()->create($tenantAttrs);
        $categoria = Categoria::factory()->create(['tenant_id' => $tenant->id]);
        $item = MenuItem::factory()->create([
            'tenant_id' => $tenant->id,
            'categoria_id' => $categoria->id,
            'precio' => 5000,
        ]);
        $mesa = Mesa::factory()->create(['tenant_id' => $tenant->id]);

        return compact('tenant', 'categoria', 'item', 'mesa');
    }

    /** Simula el escaneo del QR: abre/recupera la cuenta y devuelve el JSON de respuesta. */
    protected function abrirMesa(Mesa $mesa, array $query = []): array
    {
        $qs = $query ? ('?'.http_build_query($query)) : '';
        $resp = $this->getJson('/api/v1/m/'.$mesa->token_qr.$qs);
        $resp->assertOk();

        return $resp->json();
    }
}
