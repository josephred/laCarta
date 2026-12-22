<?php

namespace App\Services\Auth;

use App\Models\Usuario;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * Emisión/verificación de JWT para el panel gestor (§8). Firmado con la APP_KEY.
 */
class JwtService
{
    protected string $secret;

    protected string $alg = 'HS256';

    public function __construct()
    {
        $key = (string) config('app.key');
        $this->secret = str_starts_with($key, 'base64:')
            ? base64_decode(substr($key, 7))
            : $key;
    }

    /** $tenantId: local en el que se trabaja; por defecto, el propio del usuario. */
    public function emitir(Usuario $usuario, ?int $tenantId = null): array
    {
        $now = time();
        $ttl = (int) config('lacarta.jwt_ttl_min') * 60;

        $token = JWT::encode([
            'iss' => config('app.url'),
            'sub' => $usuario->id,
            'tid' => $tenantId ?? $usuario->tenant_id,
            'rol' => $usuario->rol,
            'iat' => $now,
            'exp' => $now + $ttl,
        ], $this->secret, $this->alg);

        return ['access_token' => $token, 'token_type' => 'Bearer', 'expira_en' => $ttl];
    }

    public function verificar(string $token): object
    {
        return JWT::decode($token, new Key($this->secret, $this->alg));
    }
}
