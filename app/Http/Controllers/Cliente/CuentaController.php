<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Models\SesionMesa;
use App\Services\CuentaService;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CuentaController extends Controller
{
    public function __construct(protected CuentaService $cuentas) {}

    public function show(Request $request): JsonResponse
    {
        $sesion = $request->attributes->get('sesion_mesa');

        return response()->json(['cuenta' => Presenter::cuenta($sesion->cuenta)]);
    }

    public function solicitarPago(Request $request): JsonResponse
    {
        $data = $request->validate([
            'propina' => ['nullable', 'integer', 'min:0'],
        ]);

        /** @var SesionMesa $sesion */
        $sesion = $request->attributes->get('sesion_mesa');
        $cuenta = $this->cuentas->solicitarPago($sesion->cuenta, (int) ($data['propina'] ?? 0));

        return response()->json(['cuenta' => Presenter::cuenta($cuenta)]);
    }
}
