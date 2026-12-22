<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LlamadaMesa;
use App\Models\Mesa;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Módulo del garzón (§3, §13): sus mesas asignadas y las llamadas/mensajes que recibe
 * desde ellas en tiempo real (polling), con opción de marcarlas como atendidas.
 */
class MozoController extends Controller
{
    /** Mesas asignadas al garzón autenticado, con su cuenta y llamadas pendientes. */
    public function misMesas(Request $request): JsonResponse
    {
        /** @var Usuario $yo */
        $yo = $request->attributes->get('usuario');

        $mesas = Mesa::with('cuentaAbierta')
            ->withCount('llamadasPendientes')
            ->where('usuario_id', $yo->id)
            ->where('estado', '!=', 'inactiva')
            ->get()->sortBy('nombre', SORT_NATURAL | SORT_FLAG_CASE)->values()
            ->map(fn (Mesa $m) => [
                'id' => $m->id,
                'nombre' => $m->nombre,
                'sector' => $m->sector,
                'estado' => $m->estado,
                'llamadas_pendientes' => $m->llamadas_pendientes_count,
                'cuenta' => $m->cuentaAbierta ? [
                    'id' => $m->cuentaAbierta->id,
                    'estado' => $m->cuentaAbierta->estado,
                    'total' => $m->cuentaAbierta->total,
                ] : null,
            ]);

        return response()->json(['mesas' => $mesas]);
    }

    /**
     * Llamadas pendientes que debe atender el garzón: las de sus mesas y las de mesas
     * sin garzón asignado (para que no se pierdan). El admin ve todas las del tenant.
     */
    public function llamadas(Request $request): JsonResponse
    {
        /** @var Usuario $yo */
        $yo = $request->attributes->get('usuario');

        $q = LlamadaMesa::with('mesa')->where('estado', 'pendiente');

        if ($yo->rol !== 'admin_restaurante') {
            $q->where(fn ($sub) => $sub->where('usuario_id', $yo->id)->orWhereNull('usuario_id'));
        }

        $llamadas = $q->orderBy('id')->limit(100)->get()->map(fn (LlamadaMesa $l) => [
            'id' => $l->id,
            'mesa' => $l->mesa?->nombre,
            'mesa_id' => $l->mesa_id,
            'tipo' => $l->tipo,
            'mensaje' => $l->mensaje,
            'creado' => $l->created_at?->toIso8601String(),
        ]);

        return response()->json([
            'llamadas' => $llamadas,
            'cursor' => $llamadas->max('id') ?? 0,
        ]);
    }

    /** Marca una llamada como atendida. */
    public function atender(Request $request, int $id): JsonResponse
    {
        /** @var Usuario $yo */
        $yo = $request->attributes->get('usuario');

        $llamada = LlamadaMesa::findOrFail($id); // scoped al tenant

        // Un staff solo atiende llamadas de sus mesas o sin asignar.
        if ($yo->rol !== 'admin_restaurante' && $llamada->usuario_id && $llamada->usuario_id !== $yo->id) {
            return response()->json(['message' => 'Esta llamada es de otro garzón.'], 403);
        }

        $llamada->update(['estado' => 'atendida', 'atendida_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
