<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Models\LlamadaMesa;
use App\Models\SesionMesa;
use App\Services\EventoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * El comensal llama al mozo (timbre) o le envía un mensaje directo desde la mesa (§13).
 * Se autoriza por token de sesión de mesa; la llamada se dirige al garzón asignado a la mesa.
 */
class LlamadaController extends Controller
{
    public function __construct(protected EventoService $eventos) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tipo' => ['required', Rule::in(['timbre', 'mensaje'])],
            'mensaje' => ['nullable', 'string', 'max:500', 'required_if:tipo,mensaje'],
        ]);

        /** @var SesionMesa $sesion */
        $sesion = $request->attributes->get('sesion_mesa');
        $cuenta = $sesion->cuenta;
        $mesa = $cuenta->mesa;

        // El timbre no se duplica: si ya hay uno pendiente para la mesa, se reutiliza
        // (evita que el mozo reciba diez campanillas de la misma mesa).
        if ($data['tipo'] === 'timbre') {
            $pendiente = LlamadaMesa::where('mesa_id', $mesa->id)
                ->where('tipo', 'timbre')
                ->where('estado', 'pendiente')
                ->first();

            if ($pendiente) {
                return response()->json(['ok' => true, 'llamada_id' => $pendiente->id, 'repetida' => true]);
            }
        }

        $llamada = LlamadaMesa::create([
            'mesa_id' => $mesa->id,
            'cuenta_id' => $cuenta->id,
            'sesion_mesa_id' => $sesion->id,
            'usuario_id' => $mesa->usuario_id,     // garzón asignado (puede ser null → cualquier mozo)
            'tipo' => $data['tipo'],
            'mensaje' => $data['mensaje'] ?? null,
            'estado' => 'pendiente',
        ]);

        // Evento para el tablero/tiempo real (§10).
        $this->eventos->registrar('mesa.llamada', $cuenta, [
            'llamada_id' => $llamada->id,
            'tipo' => $llamada->tipo,
            'mesa' => $mesa->nombre,
        ], $mesa->id);

        return response()->json(['ok' => true, 'llamada_id' => $llamada->id], 201);
    }
}
