<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ItemPedido;
use App\Services\EventoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Cambios de estado de cocina (KDS) por línea de pedido (§13).
 */
class ItemPedidoController extends Controller
{
    public function __construct(protected EventoService $eventos) {}

    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'estado_cocina' => ['required', Rule::in(['pendiente', 'preparando', 'listo', 'servido'])],
        ]);

        $item = ItemPedido::findOrFail($id); // scoped al tenant
        $item->update(['estado_cocina' => $data['estado_cocina']]);

        $this->eventos->registrar('item.cocina', $item->pedido->cuenta, [
            'item_id' => $item->id,
            'estado_cocina' => $item->estado_cocina,
        ]);

        return response()->json(['item_id' => $item->id, 'estado_cocina' => $item->estado_cocina]);
    }
}
