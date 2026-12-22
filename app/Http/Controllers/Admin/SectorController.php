<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Mesa;
use App\Models\Usuario;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Administración de sectores/salones y asignación de garzones (§3).
 * Los sectores son un atributo (string) de la mesa; se gestionan agrupando por ese valor.
 */
class SectorController extends Controller
{
    public function __construct(protected TenantContext $ctx) {}

    /** Lista los sectores del tenant con sus mesas y el garzón asignado a cada una. */
    public function index(): JsonResponse
    {
        $mesas = Mesa::with('garzon')->where('estado', '!=', 'inactiva')
            ->get()->sortBy('nombre', SORT_NATURAL | SORT_FLAG_CASE);

        $sectores = $mesas->groupBy(fn (Mesa $m) => $m->sector ?: 'Sin sector')
            ->map(fn ($grupo, $nombre) => [
                'nombre' => $nombre,
                'num_mesas' => $grupo->count(),
                'mesas' => $grupo->map(fn (Mesa $m) => [
                    'id' => $m->id,
                    'nombre' => $m->nombre,
                    'garzon' => $m->garzon ? ['id' => $m->garzon->id, 'nombre' => $m->garzon->nombre] : null,
                ])->values(),
            ])->values();

        return response()->json(['sectores' => $sectores]);
    }

    /** Personal asignable como garzón (staff y admin del restaurante). */
    public function garzones(): JsonResponse
    {
        $garzones = Usuario::where('tenant_id', $this->ctx->id())
            ->whereIn('rol', ['staff', 'admin_restaurante'])
            ->where('estado', 'activo')
            ->get(['id', 'nombre', 'rol']);

        return response()->json(['garzones' => $garzones]);
    }

    /** Asigna (o quita) un garzón a TODAS las mesas de un sector. */
    public function asignarGarzonSector(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sector' => ['required', 'string', 'max:80'],
            'usuario_id' => ['nullable', 'integer'],
        ]);

        $usuarioId = $this->garzonValido($data['usuario_id'] ?? null);
        $n = Mesa::where('sector', $data['sector'])->update(['usuario_id' => $usuarioId]);

        return response()->json(['ok' => true, 'mesas_actualizadas' => $n]);
    }

    /** Asigna (o quita) un garzón a una mesa concreta. */
    public function asignarGarzonMesa(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['usuario_id' => ['nullable', 'integer']]);

        $mesa = Mesa::findOrFail($id); // scoped al tenant
        $mesa->update(['usuario_id' => $this->garzonValido($data['usuario_id'] ?? null)]);

        return response()->json(['ok' => true]);
    }

    /** Renombra un sector: actualiza todas las mesas que lo tienen. */
    public function renombrar(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sector' => ['required', 'string', 'max:80'],
            'nuevo' => ['required', 'string', 'max:80'],
        ]);

        $n = Mesa::where('sector', $data['sector'])->update(['sector' => $data['nuevo']]);

        return response()->json(['ok' => true, 'mesas_actualizadas' => $n]);
    }

    /** Valida que el usuario pertenezca al tenant y sea asignable; null = quitar asignación. */
    private function garzonValido(?int $usuarioId): ?int
    {
        if ($usuarioId === null) {
            return null;
        }

        $existe = Usuario::where('tenant_id', $this->ctx->id())
            ->whereIn('rol', ['staff', 'admin_restaurante'])
            ->whereKey($usuarioId)
            ->exists();

        abort_unless($existe, 422, 'Garzón inválido para este restaurante.');

        return $usuarioId;
    }
}
