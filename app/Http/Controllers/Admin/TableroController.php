<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Mesa;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;

/**
 * Tablero de mesas en tiempo real del gestor (§9.2, §13).
 */
class TableroController extends Controller
{
    public function mesas(): JsonResponse
    {
        $mesas = Mesa::with(['cuentaAbierta', 'garzon', 'llamadasPendientes'])
            ->get()->sortBy('nombre', SORT_NATURAL | SORT_FLAG_CASE)->values()->map(fn (Mesa $m) => [
                'id' => $m->id,
                'nombre' => $m->nombre,
                'sector' => $m->sector,
                'estado' => $m->estado,
                'garzon' => $m->garzon ? ['id' => $m->garzon->id, 'nombre' => $m->garzon->nombre] : null,
                'llamadas' => $m->llamadasPendientes->map(fn ($l) => [
                    'id' => $l->id,
                    'tipo' => $l->tipo,
                    'mensaje' => $l->mensaje,
                ]),
                'llamadas_pendientes' => $m->llamadasPendientes->count(),
                'cuenta' => $m->cuentaAbierta ? [
                    'id' => $m->cuentaAbierta->id,
                    'estado' => $m->cuentaAbierta->estado,
                    'total' => $m->cuentaAbierta->total,
                    'abierta_at' => $m->cuentaAbierta->abierta_at?->toIso8601String(),
                ] : null,
            ]);

        return response()->json(['mesas' => $mesas]);
    }

    public function cuenta(int $mesaId): JsonResponse
    {
        $mesa = Mesa::with(['cuentaAbierta', 'llamadasPendientes'])->findOrFail($mesaId);

        return response()->json([
            'mesa_nombre' => $mesa->nombre,
            'llamadas' => $mesa->llamadasPendientes->map(fn ($l) => [
                'id' => $l->id,
                'tipo' => $l->tipo,
                'mensaje' => $l->mensaje,
                'creado_at' => $l->created_at?->toIso8601String(),
            ]),
            'cuenta' => $mesa->cuentaAbierta ? Presenter::cuenta($mesa->cuentaAbierta) : null,
        ]);
    }
}
