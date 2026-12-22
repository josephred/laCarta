<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Models\SesionMesa;
use App\Services\PedidoService;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PedidoController extends Controller
{
    public function __construct(protected PedidoService $pedidos) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.menu_item_id' => ['required', 'integer'],
            'items.*.cantidad' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.notas' => ['nullable', 'string', 'max:255'],
            'items.*.modificadores' => ['nullable', 'array'],
            'items.*.modificadores.*' => ['integer'],
        ]);

        /** @var SesionMesa $sesion */
        $sesion = $request->attributes->get('sesion_mesa');

        // Idempotencia (§12): cabecera Idempotency-Key.
        $idempotencyKey = $request->header('Idempotency-Key');

        $pedido = $this->pedidos->crear($sesion->cuenta, $sesion, $data['items'], $idempotencyKey);

        return response()->json([
            'pedido' => Presenter::pedido($pedido),
            'cuenta' => Presenter::cuenta($sesion->cuenta->fresh()),
        ], 201);
    }
}
