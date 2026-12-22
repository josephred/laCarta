<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Models\Evento;
use App\Models\SesionMesa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Polling con cursor de la cuenta del cliente (§10). Devuelve solo lo nuevo (id > since).
 */
class EventoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var SesionMesa $sesion */
        $sesion = $request->attributes->get('sesion_mesa');
        $since = (int) $request->query('since', 0);

        $eventos = Evento::where('cuenta_id', $sesion->cuenta_id)
            ->where('id', '>', $since)
            ->orderBy('id')
            ->limit(100)
            ->get(['id', 'tipo', 'payload', 'created_at']);

        return response()->json([
            'eventos' => $eventos,
            'cursor' => $eventos->max('id') ?? $since,
        ]);
    }
}
