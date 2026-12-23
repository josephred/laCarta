<?php

namespace App\Support;

use App\Models\Cuenta;
use App\Models\Pedido;
use App\Models\Tenant;
use App\Models\Usuario;

/**
 * Serialización consistente de cuenta/pedido para las respuestas JSON.
 */
class Presenter
{
    public static function cuenta(Cuenta $c): array
    {
        $c->loadMissing(['pedidos.items.modificadores']);

        $pagado = $c->pagos()->where('estado', 'aprobado')->sum('monto');
        $saldo_pendiente = max(0, $c->total - $pagado);

        return [
            'id' => $c->id,
            'codigo' => $c->codigo,
            'estado' => $c->estado,
            'subtotal' => $c->subtotal,
            'impuestos' => $c->impuestos,
            'propina' => $c->propina,
            'descuento' => $c->descuento,
            'total' => $c->total,
            'pagado' => $pagado,
            'saldo_pendiente' => $saldo_pendiente,
            'moneda' => $c->moneda,
            'pedidos' => $c->pedidos->map(fn (Pedido $p) => self::pedido($p))->values(),
        ];
    }

    /** Usuario del panel con el local en el que está trabajando y los demás a los que puede entrar. */
    public static function perfil(Usuario $u, ?Tenant $t): array
    {
        return [
            'id' => $u->id,
            'nombre' => $u->nombre,
            'email' => $u->email,
            'rol' => $u->rol,
            'dueno' => $u->esDueno(),
            'tenant_id' => $t?->id,
            'restaurante' => $t ? ['id' => $t->id, 'nombre' => $t->nombre, 'logo' => $t->marca()['logo'], 'pais' => $t->pais, 'moneda' => $t->moneda, 'decimales' => $t->decimales(), 'config' => $t->config, 'impuesto' => config("paises.{$t->pais}.impuesto.nombre")] : null,
            'locales' => $u->tenant_id ? $u->locales()->get(['id', 'nombre'])->map->only(['id', 'nombre'])->all() : [],
        ];
    }

    public static function pedido(Pedido $p): array
    {
        $p->loadMissing('items.modificadores');

        return [
            'id' => $p->id,
            'estado' => $p->estado,
            'total' => $p->total,
            'notas' => $p->notas,
            'creado' => $p->created_at?->toIso8601String(),
            'items' => $p->items->map(fn ($i) => [
                'id' => $i->id,
                'nombre' => $i->nombre_snapshot,
                'cantidad' => $i->cantidad,
                'precio_unitario' => $i->precio_unitario,
                'precio_total' => $i->precio_total,
                'estado_cocina' => $i->estado_cocina,
                'notas' => $i->notas,
                'modificadores' => $i->modificadores->map(fn ($m) => [
                    'nombre' => $m->nombre_snapshot,
                    'precio_extra' => $m->precio_extra,
                ])->values(),
            ])->values(),
        ];
    }
}
