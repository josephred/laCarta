<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Evento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Polling con cursor del tenant para el panel (§10).
 */
class EventoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $since = (int) $request->query('since', 0);

        $eventos = Evento::where('id', '>', $since)
            ->orderBy('id')
            ->limit(200)
            ->get(['id', 'tipo', 'mesa_id', 'cuenta_id', 'payload', 'created_at']);

        return response()->json([
            'eventos' => $eventos,
            'cursor' => $eventos->max('id') ?? $since,
        ]);
    }
}
