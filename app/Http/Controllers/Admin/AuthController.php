<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\Usuario;
use App\Services\Auth\JwtService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(protected JwtService $jwt) {}

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $usuario = Usuario::where('email', $data['email'])->first();

        if (! $usuario || ! $usuario->estaActivo() || ! Hash::check($data['password'], $usuario->password_hash)) {
            throw ValidationException::withMessages(['email' => 'Credenciales inválidas.']);
        }

        return response()->json(array_merge($this->jwt->emitir($usuario), [
            'usuario' => $this->perfil($usuario),
        ]));
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['usuario' => $this->perfil($request->attributes->get('usuario'))]);
    }

    protected function perfil(Usuario $u): array
    {
        $t = $u->tenant_id ? Tenant::find($u->tenant_id) : null;

        return [
            'id' => $u->id,
            'nombre' => $u->nombre,
            'email' => $u->email,
            'rol' => $u->rol,
            'tenant_id' => $u->tenant_id,
            'restaurante' => $t ? ['id' => $t->id, 'nombre' => $t->nombre, 'moneda' => $t->moneda, 'decimales' => $t->decimales(), 'config' => $t->config] : null,
        ];
    }
}
