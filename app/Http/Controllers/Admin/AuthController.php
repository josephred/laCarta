<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\Auth\JwtService;
use App\Support\Presenter;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(protected JwtService $jwt, protected TenantContext $ctx) {}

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
            'usuario' => Presenter::perfil($usuario, $usuario->tenant),
        ]));
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['usuario' => Presenter::perfil($request->attributes->get('usuario'), $this->ctx->get())]);
    }
}
