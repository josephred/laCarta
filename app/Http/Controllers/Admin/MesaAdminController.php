<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Mesa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MesaAdminController extends Controller
{
    public function __construct(protected \App\Support\TenantContext $ctx) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'mesas' => Mesa::get()->sortBy('nombre', SORT_NATURAL | SORT_FLAG_CASE)->values()->map(fn (Mesa $m) => $this->conQr($m)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:80'],
            'sector' => ['nullable', 'string', 'max:80'],
            'capacidad' => ['nullable', 'integer', 'min:1'],
            'usuario_id' => ['nullable', 'integer'],
            'tipo' => ['nullable', 'string', 'in:local,takeaway'],
        ]);

        if (array_key_exists('usuario_id', $data)) {
            $data['usuario_id'] = $this->garzonValido($data['usuario_id']);
        }

        $mesa = Mesa::create([
            ...$data,
            'token_qr' => (string) Str::uuid(),
            'estado' => 'libre',
        ]);

        return response()->json(['mesa' => $this->conQr($mesa)], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $mesa = Mesa::findOrFail($id);

        $data = $request->validate([
            'nombre' => ['sometimes', 'string', 'max:80'],
            'sector' => ['nullable', 'string', 'max:80'],
            'capacidad' => ['nullable', 'integer', 'min:1'],
            'estado' => ['sometimes', 'in:libre,ocupada,inactiva'],
            'usuario_id' => ['nullable', 'integer'],
        ]);

        if (array_key_exists('usuario_id', $data)) {
            $data['usuario_id'] = $this->garzonValido($data['usuario_id']);
        }

        $mesa->update($data);

        return response()->json(['mesa' => $this->conQr($mesa)]);
    }

    /**
     * Elimina una mesa. Si tiene historial de ventas se desactiva en su lugar
     * (borrarla arrastraría sus cuentas y pedidos por la FK en cascada).
     */
    public function destroy(int $id): JsonResponse
    {
        $mesa = Mesa::findOrFail($id);

        $activa = $mesa->cuentas()->whereIn('estado', ['abierta', 'solicita_pago'])->exists();
        abort_if($activa, 422, 'La mesa tiene una cuenta activa: ciérrala o cóbrala antes de eliminarla.');

        if ($mesa->cuentas()->exists()) {
            $mesa->update(['estado' => 'inactiva', 'usuario_id' => null]);

            return response()->json([
                'ok' => true,
                'eliminada' => false,
                'mensaje' => 'La mesa tiene historial de ventas, así que se desactivó en lugar de borrarse: su QR deja de funcionar y no acepta pedidos, pero conserva el historial para los reportes.',
            ]);
        }

        $mesa->delete();    // sin historial: borrado real (las llamadas caen en cascada)

        return response()->json(['ok' => true, 'eliminada' => true]);
    }

    /** Rota el token QR (invalida el impreso anterior) (§8). */
    public function regenerarQr(int $id): JsonResponse
    {
        $mesa = Mesa::findOrFail($id);
        $mesa->update(['token_qr' => (string) Str::uuid()]);

        return response()->json(['mesa' => $this->conQr($mesa)]);
    }

    protected function conQr(Mesa $mesa): array
    {
        return [
            'id' => $mesa->id,
            'nombre' => $mesa->nombre,
            'sector' => $mesa->sector,
            'tipo' => $mesa->tipo,
            'estado' => $mesa->estado,
            'capacidad' => $mesa->capacidad,
            'qr_url' => url('/m/'.$mesa->token_qr),
            'usuario_id' => $mesa->usuario_id,
        ];
    }

    /** Valida que el usuario pertenezca al tenant y sea asignable; null = quitar asignación. */
    private function garzonValido(?int $usuarioId): ?int
    {
        if ($usuarioId === null) {
            return null;
        }

        $existe = \App\Models\Usuario::where('tenant_id', $this->ctx->id())
            ->whereIn('rol', ['staff', 'admin_restaurante'])
            ->whereKey($usuarioId)
            ->exists();

        abort_unless($existe, 422, 'Garzón inválido para este restaurante.');

        return $usuarioId;
    }
}
