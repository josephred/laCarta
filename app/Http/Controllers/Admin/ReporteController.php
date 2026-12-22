<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cuenta;
use App\Models\ItemPedido;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Reportes básicos de ventas del tenant (§9.2). Todo scoped por tenant.
 */
class ReporteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $desde = $request->date('desde') ?? now()->startOfDay();
        $hasta = $request->date('hasta') ?? now()->endOfDay();

        $pagadas = Cuenta::where('estado', 'pagada')->whereBetween('cerrada_at', [$desde, $hasta]);
        $ventas = (int) (clone $pagadas)->sum('total');
        $num = (clone $pagadas)->count();

        $topItems = ItemPedido::selectRaw('nombre_snapshot, SUM(cantidad) as unidades, SUM(precio_total) as importe')
            ->whereBetween('created_at', [$desde, $hasta])
            ->groupBy('nombre_snapshot')
            ->orderByDesc('unidades')
            ->limit(10)
            ->get();

        return response()->json([
            'desde' => $desde->toDateString(),
            'hasta' => $hasta->toDateString(),
            'ventas' => $ventas,
            'cuentas_pagadas' => $num,
            'ticket_medio' => $num ? (int) round($ventas / $num) : 0,
            'top_items' => $topItems,
        ]);
    }
}
