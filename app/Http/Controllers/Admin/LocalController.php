<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cuenta;
use App\Services\AltaLocalService;
use App\Services\Auth\JwtService;
use App\Support\Presenter;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Locales de una empresa: crear, cambiar de local y ventas de todos. Solo el dueño. */
class LocalController extends Controller
{
    public function __construct(
        protected TenantContext $ctx,
        protected JwtService $jwt,
        protected AltaLocalService $alta,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'locales' => $request->attributes->get('usuario')->locales()->withCount(['mesas' => fn ($q) => $q->withoutGlobalScopes()->where('estado', '!=', 'inactiva')])->get()
                ->map(fn ($t) => [
                    'id' => $t->id, 'nombre' => $t->nombre, 'pais' => config("paises.{$t->pais}.nombre"),
                    'mesas' => $t->mesas_count, 'actual' => $t->id === $this->ctx->id(),
                ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'pais' => ['required', Rule::in(array_keys(config('paises')))],
            'num_mesas' => ['required', 'integer', 'min:1', 'max:100'],
            'copiar_carta' => ['boolean'],
            'copiar_pagos' => ['boolean'],
            'copiar_marca' => ['boolean'],
        ]);

        $actual = $this->ctx->get();
        $carta = $data['copiar_carta'] ?? false;
        $pagos = $data['copiar_pagos'] ?? false;
        abort_if(($carta || $pagos) && $data['pais'] !== $actual->pais, 422, 'Los precios y las cuentas de cobro solo se pueden copiar entre locales del mismo país.');

        $local = $this->alta->crear($request->attributes->get('usuario')->empresa, $data['nombre'], $data['pais'], (int) $data['num_mesas'], $actual, $carta, $pagos, $data['copiar_marca'] ?? false);

        return response()->json(['local' => ['id' => $local->id, 'nombre' => $local->nombre]], 201);
    }

    /** Emite un JWT para trabajar en otro local propio. */
    public function entrar(Request $request, int $id): JsonResponse
    {
        $usuario = $request->attributes->get('usuario');
        $local = $usuario->locales()->findOrFail($id);

        return response()->json(array_merge($this->jwt->emitir($usuario, $local->id), [
            'usuario' => Presenter::perfil($usuario, $local),
        ]));
    }

    /** Ventas del día por local. Cada uno en su moneda: no se suman importes de monedas distintas. */
    public function ventas(Request $request): JsonResponse
    {
        $desde = $request->date('desde') ?? now()->startOfDay();
        $hasta = $request->date('hasta') ?? now()->endOfDay();
        $locales = $request->attributes->get('usuario')->locales()->get();

        $ventas = Cuenta::withoutGlobalScopes()->whereIn('tenant_id', $locales->pluck('id'))
            ->where('estado', 'pagada')->whereBetween('cerrada_at', [$desde, $hasta])
            ->selectRaw('tenant_id, SUM(total) as total, COUNT(*) as cuentas')
            ->groupBy('tenant_id')->get()->keyBy('tenant_id');

        return response()->json([
            'locales' => $locales->map(fn ($t) => [
                'id' => $t->id, 'nombre' => $t->nombre, 'moneda' => $t->moneda, 'decimales' => $t->decimales(),
                'ventas' => (int) ($ventas[$t->id]->total ?? 0), 'cuentas_pagadas' => (int) ($ventas[$t->id]->cuentas ?? 0),
            ]),
        ]);
    }
}
