<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Categoria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CategoriaController extends Controller
{
    public function index(): JsonResponse
    {
        // withCount deja ver de un vistazo cuántos platos hay en cada sección (para el gestor del panel).
        return response()->json([
            'categorias' => Categoria::withCount('items')->orderBy('orden')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'traducciones' => ['nullable', 'array'],
            'orden' => ['nullable', 'integer'],
            'activa' => ['boolean'],
        ]);

        // Por defecto, la nueva sección va al final del orden actual del tenant.
        $data['orden'] ??= (int) Categoria::max('orden') + 1;
        $data['activa'] ??= true;

        return response()->json(['categoria' => Categoria::create($data)->loadCount('items')], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $categoria = Categoria::findOrFail($id);

        $categoria->update($request->validate([
            'nombre' => ['sometimes', 'string', 'max:120'],
            'traducciones' => ['nullable', 'array'],
            'orden' => ['nullable', 'integer'],
            'activa' => ['boolean'],
        ]));

        return response()->json(['categoria' => $categoria->loadCount('items')]);
    }

    /**
     * Reordena las secciones de la carta en bloque.
     * Recibe la lista de ids en el orden deseado y les asigna orden 1..n.
     */
    public function reordenar(Request $request): JsonResponse
    {
        $data = $request->validate([
            'orden' => ['required', 'array', 'min:1'],
            'orden.*' => ['integer'],
        ]);

        // Solo se reordenan categorías del tenant activo (el scope global filtra el whereIn).
        $ids = Categoria::whereIn('id', $data['orden'])->pluck('id')->all();

        DB::transaction(function () use ($data, $ids) {
            foreach ($data['orden'] as $pos => $id) {
                if (in_array($id, $ids, true)) {
                    Categoria::whereKey($id)->update(['orden' => $pos + 1]);
                }
            }
        });

        return response()->json([
            'categorias' => Categoria::withCount('items')->orderBy('orden')->get(),
        ]);
    }

    /**
     * Elimina una sección. La FK de menu_items es cascadeOnDelete, así que borrar
     * una categoría con platos arrastraría toda la sección: lo bloqueamos para
     * evitar pérdidas accidentales (§6). Hay que vaciar o mover los platos antes.
     */
    public function destroy(int $id): JsonResponse
    {
        $categoria = Categoria::withCount('items')->findOrFail($id);

        abort_if(
            $categoria->items_count > 0,
            422,
            "La sección «{$categoria->nombre}» tiene {$categoria->items_count} plato(s). Muévelos o elimínalos antes de borrar la sección."
        );

        $categoria->delete();

        return response()->json(['ok' => true]);
    }
}
