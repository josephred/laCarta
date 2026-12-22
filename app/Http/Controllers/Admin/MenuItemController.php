<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Categoria;
use App\Models\MenuItem;
use App\Models\MenuItemImagen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MenuItemController extends Controller
{
    public function index(): JsonResponse
    {
        $items = MenuItem::with(['categoria', 'imagenes'])->orderBy('orden')->get()
            ->map(fn (MenuItem $i) => $this->presentar($i));

        return response()->json(['items' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validar($request);
        $this->verificarCategoria($data['categoria_id']);

        $item = MenuItem::create($data);

        return response()->json(['item' => $this->presentar($item->load(['categoria', 'imagenes']))], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $item = MenuItem::findOrFail($id);
        $data = $this->validar($request, $id);

        if (isset($data['categoria_id'])) {
            $this->verificarCategoria($data['categoria_id']);
        }

        $item->update($data);

        return response()->json(['item' => $this->presentar($item->load(['categoria', 'imagenes']))]);
    }

    public function destroy(int $id): JsonResponse
    {
        // Baja lógica: preserva el historial de pedidos (§5, restrictOnDelete).
        MenuItem::findOrFail($id)->update(['activo' => false]);

        return response()->json(['ok' => true]);
    }

    /**
     * Agrega una imagen al ítem: por archivo subido (multipart `file`) o por `url` externa.
     * Defensa cross-tenant: el ítem se resuelve con scope de tenant (§6.5).
     */
    public function subirImagen(Request $request, int $id): JsonResponse
    {
        $item = MenuItem::findOrFail($id); // scoped al tenant

        $request->validate([
            'file' => ['required_without:url', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'url' => ['required_without:file', 'url', 'max:2048'],
        ]);

        $ruta = null;
        if ($request->hasFile('file')) {
            $ruta = $request->file('file')->store('menu/'.$item->tenant_id, 'public');
            $url = Storage::disk('public')->url($ruta);
        } else {
            $url = $request->string('url');
        }

        $imagen = $item->imagenes()->create([
            'url' => $url,
            'ruta' => $ruta,
            'orden' => (int) $item->imagenes()->max('orden') + 1,
        ]);

        return response()->json(['imagen' => ['id' => $imagen->id, 'url' => $imagen->url, 'orden' => $imagen->orden]], 201);
    }

    public function eliminarImagen(int $id, int $imagenId): JsonResponse
    {
        $item = MenuItem::findOrFail($id); // scoped al tenant
        $imagen = $item->imagenes()->findOrFail($imagenId);

        // Si es un archivo subido, se borra del disco.
        if ($imagen->ruta) {
            Storage::disk('public')->delete($imagen->ruta);
        }
        $imagen->delete();

        return response()->json(['ok' => true]);
    }

    protected function presentar(MenuItem $i): array
    {
        return [
            'id' => $i->id,
            'categoria_id' => $i->categoria_id,
            'categoria' => $i->categoria ? ['id' => $i->categoria->id, 'nombre' => $i->categoria->nombre] : null,
            'nombre' => $i->nombre,
            'descripcion' => $i->descripcion,
            'descripcion_detallada' => $i->descripcion_detallada,
            'precio' => $i->precio,
            'disponible' => $i->disponible,
            'stock' => $i->stock,
            'alergenos' => $i->alergenos ?? [],
            'traducciones' => $i->traducciones ?: null,
            'imagenes' => $i->imagenes->map(fn (MenuItemImagen $m) => ['id' => $m->id, 'url' => $m->url])->values(),
        ];
    }

    protected function validar(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'categoria_id' => [$id ? 'sometimes' : 'required', 'integer'],
            'nombre' => [$id ? 'sometimes' : 'required', 'string', 'max:150'],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'descripcion_detallada' => ['nullable', 'string', 'max:4000'],
            'precio' => [$id ? 'sometimes' : 'required', 'integer', 'min:0'],
            'disponible' => ['boolean'],
            'stock' => ['nullable', 'integer', 'min:0'],
            'alergenos' => ['nullable', 'array'],
            'traducciones' => ['nullable', 'array'],
            'orden' => ['nullable', 'integer'],
            'activo' => ['boolean'],
        ]);
    }

    /** Defensa cross-tenant (§6.5): la categoría debe pertenecer al tenant activo. */
    protected function verificarCategoria(int $categoriaId): void
    {
        abort_unless(Categoria::whereKey($categoriaId)->exists(), 422, 'Categoría inválida para este restaurante.');
    }
}
