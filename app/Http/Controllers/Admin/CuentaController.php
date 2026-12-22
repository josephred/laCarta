<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cuenta;
use App\Services\CuentaService;
use App\Services\PagoService;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;

class CuentaController extends Controller
{
    public function __construct(
        protected CuentaService $cuentas,
        protected PagoService $pagos,
    ) {}

    public function cerrar(int $id): JsonResponse
    {
        $cuenta = Cuenta::findOrFail($id); // scoped al tenant
        $this->cuentas->cerrar($cuenta);

        return response()->json(['cuenta' => Presenter::cuenta($cuenta->fresh())]);
    }

    /** Cobro manual en efectivo por el staff (§11). */
    public function cobrarEfectivo(int $id): JsonResponse
    {
        $cuenta = Cuenta::findOrFail($id);

        if (! $cuenta->estaAbierta()) {
            return response()->json(['message' => 'La cuenta no admite cobro.'], 422);
        }

        $pago = $this->pagos->efectivo($cuenta);

        return response()->json([
            'pago_id' => $pago->id,
            'cuenta' => Presenter::cuenta($cuenta->fresh()),
        ]);
    }
}
