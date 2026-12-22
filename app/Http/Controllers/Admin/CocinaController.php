<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use Illuminate\Http\JsonResponse;

/**
 * KDS — pantalla de cocina (§13). Reúne en una sola vista todas las comandas con líneas
 * pendientes de preparar de las cuentas activas del local, ordenadas por hora (la más
 * antigua primero). El estado por línea se cambia con PATCH /items-pedido/{id}.
 */
class CocinaController extends Controller
{
    private const EN_COCINA = ['pendiente', 'preparando'];

    public function index(): JsonResponse
    {
        $comandas = Pedido::where('estado', '!=', 'cancelado')
            ->whereHas('cuenta', fn ($q) => $q->whereIn('estado', ['abierta', 'solicita_pago']))
            ->whereHas('items', fn ($q) => $q->whereIn('estado_cocina', self::EN_COCINA))
            ->with([
                'cuenta.mesa',
                'items' => fn ($q) => $q->whereIn('estado_cocina', self::EN_COCINA)->orderBy('id'),
                'items.modificadores',
            ])
            ->orderBy('created_at')   // FIFO: la comanda más antigua primero
            ->get()
            ->map(fn (Pedido $p) => [
                'pedido_id' => $p->id,
                'mesa' => $p->cuenta?->mesa?->nombre,
                'sector' => $p->cuenta?->mesa?->sector,
                'creado_at' => $p->created_at?->toIso8601String(),
                'minutos' => $p->created_at ? (int) $p->created_at->diffInMinutes(now()) : 0,
                'items' => $p->items->map(fn ($it) => [
                    'id' => $it->id,
                    'nombre' => $it->nombre_snapshot,
                    'cantidad' => $it->cantidad,
                    'notas' => $it->notas,
                    'estado_cocina' => $it->estado_cocina,
                    'modificadores' => $it->modificadores->map(fn ($m) => $m->nombre_snapshot)->values(),
                ])->values(),
            ]);

        return response()->json([
            'comandas' => $comandas,
            'total_lineas' => $comandas->sum(fn ($c) => count($c['items'])),
        ]);
    }
}
