<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Models\SesionMesa;
use App\Services\CuentaService;
use App\Services\PagoService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PagoController extends Controller
{
    public function __construct(
        protected PagoService $pagos,
        protected CuentaService $cuentas,
    ) {}

    /** Inicia el checkout hospedado y devuelve la URL de pago (§11). */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'monto' => ['nullable', 'integer', 'min:1'],
            'propina' => ['nullable', 'integer', 'min:0'],
        ]);

        /** @var SesionMesa $sesion */
        $sesion = $request->attributes->get('sesion_mesa');
        $cuenta = $sesion->cuenta;

        if (! $cuenta->estaAbierta()) {
            return response()->json(['message' => 'La cuenta no admite pago.'], 422);
        }

        if (! app(TenantContext::class)->get()->cobraEnLinea()) {
            return response()->json(['message' => 'Este local no recibe pagos en línea. Pídele al mozo que te cobre.'], 422);
        }

        // Si el cliente envía una propina sugerida, la aplicamos a la cuenta total
        if (isset($data['propina'])) {
            $cuenta = $this->cuentas->aplicarPropina($cuenta, $data['propina']);
        }

        $saldoPendiente = $cuenta->total - $cuenta->pagos()->where('estado', 'aprobado')->sum('monto');

        if ($saldoPendiente <= 0) {
            return response()->json(['message' => 'La cuenta ya está pagada.'], 422);
        }

        $montoAPagar = $data['monto'] ?? $saldoPendiente;
        if ($montoAPagar > $saldoPendiente) {
            $montoAPagar = $saldoPendiente;
        }

        $res = $this->pagos->iniciar($cuenta, $sesion->cliente_id, $montoAPagar);

        return response()->json([
            'pago_id' => $res['pago']->id,
            'checkout_url' => $res['checkout_url'],
            'estado' => $res['pago']->estado,
        ]);
    }
}
