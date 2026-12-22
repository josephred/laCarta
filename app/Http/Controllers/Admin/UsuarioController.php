<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Gestión de personal del restaurante (solo admin_restaurante). Usuario no lleva
 * scope automático: se filtra por tenant_id explícitamente.
 */
class UsuarioController extends Controller
{
    public function __construct(protected TenantContext $ctx) {}

    public function index(Request $request): JsonResponse
    {
        $tid = $this->ctx->id();

        return response()->json([
            'usuarios' => Usuario::where('tenant_id', $tid)->get()
                ->map(fn (Usuario $u) => $u->only(['id', 'nombre', 'email', 'rol', 'estado']) + ['dueno' => $u->esDueno()]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $tid = $this->ctx->id();

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'unique:usuarios,email'],
            'password' => ['required', 'string', 'min:8'],
            'rol' => ['required', Rule::in(['admin_restaurante', 'staff'])],
        ]);

        $u = Usuario::create([
            'tenant_id' => $tid,
            'nombre' => $data['nombre'],
            'email' => $data['email'],
            'password_hash' => Hash::make($data['password']),
            'rol' => $data['rol'],
            'estado' => 'activo',
        ]);

        return response()->json(['usuario' => ['id' => $u->id, 'nombre' => $u->nombre, 'email' => $u->email, 'rol' => $u->rol]], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $tid = $this->ctx->id();
        $u = Usuario::where('tenant_id', $tid)->findOrFail($id);
        $this->protegerDueno($request, $u);

        $data = $request->validate([
            'nombre' => ['sometimes', 'string', 'max:120'],
            'rol' => ['sometimes', Rule::in(['admin_restaurante', 'staff'])],
            'estado' => ['sometimes', Rule::in(['activo', 'inactivo'])],
            'password' => ['nullable', 'string', 'min:8'],
        ]);

        if ($u->esDueno()) {
            unset($data['rol'], $data['estado']);   // un dueño no puede quitarse su propio acceso
        }

        if (! empty($data['password'])) {
            $u->password_hash = Hash::make($data['password']);
        }
        $u->fill(collect($data)->except('password')->all())->save();

        return response()->json(['usuario' => ['id' => $u->id, 'nombre' => $u->nombre, 'email' => $u->email, 'rol' => $u->rol, 'estado' => $u->estado]]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $tid = $this->ctx->id();
        $u = Usuario::where('tenant_id', $tid)->findOrFail($id);
        abort_if($u->esDueno(), 403, 'La cuenta del dueño no se puede desactivar.');
        $u->update(['estado' => 'inactivo']);

        return response()->json(['ok' => true]);
    }

    /** La cuenta del dueño abre todos sus locales: un administrador de uno no puede tomarla. */
    private function protegerDueno(Request $request, Usuario $u): void
    {
        abort_if($u->esDueno() && $u->id !== $request->attributes->get('usuario')->id, 403, 'Solo el dueño puede cambiar su propia cuenta.');
    }
}
