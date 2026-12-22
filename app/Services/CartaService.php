<?php

namespace App\Services;

use App\Models\Categoria;

/**
 * Construye el árbol de carta del tenant activo (categorías → ítems → modificadores).
 * Filtra por scope de tenant automáticamente (§6).
 */
class CartaService
{
    public function arbol(?string $lang = null): array
    {
        $tr = fn ($modelo, $campo) => ($lang && isset($modelo->traducciones[$lang][$campo]))
            ? $modelo->traducciones[$lang][$campo]
            : $modelo->{$campo};

        return Categoria::where('activa', true)
            ->with([
                'items' => fn ($q) => $q->where('activo', true)->orderBy('orden'),
                'items.grupos.opciones',
                'items.imagenes',
            ])
            ->orderBy('orden')
            ->get()
            ->map(fn (Categoria $c) => [
                'id' => $c->id,
                'nombre' => $tr($c, 'nombre'),
                'items' => $c->items->map(fn ($i) => [
                    'id' => $i->id,
                    'nombre' => $tr($i, 'nombre'),
                    'descripcion' => $tr($i, 'descripcion'),
                    'descripcion_detallada' => $tr($i, 'descripcion_detallada'),
                    'precio' => $i->precio,
                    'imagenes' => $i->imagenesUrls(),
                    'imagen_url' => $i->imagenesUrls()[0] ?? null,
                    'disponible' => $i->disponible,
                    'stock' => $i->stock,
                    'alergenos' => $i->alergenos ?? [],
                    'grupos' => $i->grupos->map(fn ($g) => [
                        'id' => $g->id,
                        'nombre' => $tr($g, 'nombre'),
                        'tipo' => $g->tipo,
                        'min' => $g->min,
                        'max' => $g->max,
                        'obligatorio' => $g->obligatorio,
                        'opciones' => $g->opciones->map(fn ($o) => [
                            'id' => $o->id,
                            'nombre' => $tr($o, 'nombre'),
                            'precio_extra' => $o->precio_extra,
                            'disponible' => $o->disponible,
                        ])->values(),
                    ])->values(),
                ])->values(),
            ])->values()->all();
    }
}
