<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Services\PedidoService;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PedidoController extends Controller
{
    public function __construct(protected PedidoService $pedidos) {}

    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'estado' => ['required', Rule::in(['recibido', 'en_preparacion', 'listo', 'servido', 'cancelado'])],
        ]);

        $pedido = Pedido::findOrFail($id); // scoped al tenant
        $this->pedidos->cambiarEstado($pedido, $data['estado']);

        return response()->json(['pedido' => Presenter::pedido($pedido->fresh())]);
    }
}
