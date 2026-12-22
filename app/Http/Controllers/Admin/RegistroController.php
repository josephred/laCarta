<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\Usuario;
use App\Services\AltaLocalService;
use App\Services\Auth\JwtService;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Alta self-service de un restaurante (§1, §2, §3). Público: crea la empresa, su primer
 * local con datos iniciales (carta base + mesas con QR) y el usuario dueño en una sola
 * transacción, y devuelve un JWT para entrar directo al panel.
 */
class RegistroController extends Controller
{
    public function __construct(
        protected JwtService $jwt,
        protected AltaLocalService $alta,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'restaurante' => ['required', 'string', 'max:120'],
            'pais' => ['required', Rule::in(array_keys(config('paises')))],
            'nombre' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:usuarios,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'num_mesas' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        [$usuario, $local] = DB::transaction(function () use ($data) {
            $empresa = Empresa::create(['nombre' => $data['restaurante']]);
            $local = $this->alta->crear($empresa, $data['restaurante'], $data['pais'], (int) ($data['num_mesas'] ?? 4));

            $usuario = Usuario::create([
                'tenant_id' => $local->id,
                'empresa_id' => $empresa->id,
                'rol' => 'admin_restaurante',
                'nombre' => $data['nombre'],
                'email' => $data['email'],
                'password_hash' => Hash::make($data['password']),
                'estado' => 'activo',
            ]);

            return [$usuario, $local];
        });

        return response()->json(array_merge($this->jwt->emitir($usuario), [
            'usuario' => Presenter::perfil($usuario, $local),
        ]), 201);
    }
}
