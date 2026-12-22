<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Categoria;
use App\Models\Mesa;
use App\Models\Tenant;
use App\Models\Usuario;
use App\Services\Auth\JwtService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Alta self-service de un restaurante (§1, §2, §3). Público: crea el tenant, su
 * usuario administrador y datos iniciales (carta base + mesas con QR) en una sola
 * transacción, y devuelve un JWT para entrar directo al panel.
 */
class RegistroController extends Controller
{
    /** País → moneda / zona horaria / IVA (§2 localización). CL primero, AR después. */
    private const PAISES = [
        'CL' => ['moneda' => 'CLP', 'zona' => 'America/Santiago', 'iva' => 0.19],
        'AR' => ['moneda' => 'ARS', 'zona' => 'America/Argentina/Buenos_Aires', 'iva' => 0.21],
    ];

    private const CARTA_BASE = ['Entradas', 'Principales', 'Bebidas', 'Postres'];

    public function __construct(
        protected JwtService $jwt,
        protected TenantContext $ctx,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'restaurante' => ['required', 'string', 'max:120'],
            'pais' => ['required', Rule::in(array_keys(self::PAISES))],
            'nombre' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:usuarios,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'num_mesas' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $pais = self::PAISES[$data['pais']];
        $numMesas = (int) ($data['num_mesas'] ?? 4);

        $usuario = DB::transaction(function () use ($data, $pais, $numMesas) {
            $tenant = Tenant::create([
                'nombre' => $data['restaurante'],
                'slug' => $this->slugUnico($data['restaurante']),
                'moneda' => $pais['moneda'],
                'zona_horaria' => $pais['zona'],
                'config' => ['iva' => $pais['iva']],
                'estado' => 'activo',
            ]);

            // Fija el tenant en contexto: los modelos con BelongsToTenant autocompletan tenant_id.
            $this->ctx->set($tenant);

            $usuario = Usuario::create([
                'tenant_id' => $tenant->id,
                'rol' => 'admin_restaurante',
                'nombre' => $data['nombre'],
                'email' => $data['email'],
                'password_hash' => Hash::make($data['password']),
                'estado' => 'activo',
            ]);

            foreach (self::CARTA_BASE as $i => $nombre) {
                Categoria::create(['nombre' => $nombre, 'orden' => $i + 1, 'activa' => true]);
            }

            for ($i = 1; $i <= $numMesas; $i++) {
                Mesa::create(['nombre' => "Mesa {$i}", 'token_qr' => (string) Str::uuid(), 'estado' => 'libre', 'capacidad' => 4]);
            }

            return $usuario;
        });

        return response()->json(array_merge($this->jwt->emitir($usuario), [
            'usuario' => $this->perfil($usuario),
        ]), 201);
    }

    /** Genera un slug único a partir del nombre (añade sufijo numérico si colisiona). */
    private function slugUnico(string $nombre): string
    {
        $base = Str::slug($nombre) ?: 'restaurante';
        $slug = $base;
        $n = 1;

        while (Tenant::where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$n);
        }

        return $slug;
    }

    private function perfil(Usuario $u): array
    {
        $t = $u->tenant_id ? Tenant::find($u->tenant_id) : null;

        return [
            'id' => $u->id,
            'nombre' => $u->nombre,
            'rol' => $u->rol,
            'tenant_id' => $u->tenant_id,
            'restaurante' => $t ? ['nombre' => $t->nombre, 'moneda' => $t->moneda, 'decimales' => $t->decimales()] : null,
        ];
    }
}
