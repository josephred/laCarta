<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Personalización del local: nombre, logo, portada y datos que ve el comensal. Solo el dueño.
 * Se guarda en tenants.config['marca']; de las imágenes, solo su ruta en el disco público.
 */
class MarcaController extends Controller
{
    public function __construct(protected TenantContext $ctx) {}

    public function show(): JsonResponse
    {
        return $this->estado($this->ctx->get());
    }

    public function update(Request $request): JsonResponse
    {
        // Se acepta el enlace del perfil o el usuario con @; se guarda solo el usuario.
        if (is_string($ig = $request->input('instagram'))) {
            $request->merge(['instagram' => preg_replace('~^(https?://)?(www\.)?instagram\.com/|^@|[/?].*$~i', '', trim($ig))]);
        }
        if (is_string($web = $request->input('web')) && $web !== '' && ! preg_match('~^[a-z][a-z0-9+.-]*:~i', $web)) {
            $request->merge(['web' => 'https://'.$web]);
        }

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'frase' => ['nullable', 'string', 'max:140'],
            'direccion' => ['nullable', 'string', 'max:160'],
            'horario' => ['nullable', 'string', 'max:300'],
            'whatsapp' => ['nullable', 'string', 'regex:/^\+[\d\s().-]{8,24}$/'],
            'instagram' => ['nullable', 'string', 'regex:/^[A-Za-z0-9._]{1,30}$/'],
            'web' => ['nullable', 'url:http,https', 'max:200'],
            'wifi_red' => ['nullable', 'required_with:wifi_clave', 'string', 'max:32'],
            'wifi_clave' => ['nullable', 'string', 'max:63'],
        ], [
            'nombre.required' => 'Escribe el nombre del local.',
            'whatsapp.regex' => 'Escribe el WhatsApp con el código de país, por ejemplo +56 9 1234 5678.',
            'instagram.regex' => 'Escribe solo tu usuario de Instagram, por ejemplo @mirestaurante.',
            'web.url' => 'La página web no parece válida, por ejemplo https://mirestaurante.com.',
            'wifi_red.required_with' => 'Escribe también el nombre de la red wifi.',
        ]);

        $local = $this->ctx->get();
        $local->nombre = $data['nombre'];
        $this->guardar($local, array_intersect_key($data, array_flip(Tenant::MARCA_TEXTOS)));

        return $this->estado($local);
    }

    public function subirImagen(Request $request, string $tipo): JsonResponse
    {
        $request->validate(
            ['file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']],
            ['file.*' => 'Sube una imagen JPG, PNG o WebP de hasta 5 MB.'],
        );

        $local = $this->ctx->get();
        $ruta = $request->file('file')->store('marca/'.$local->id, 'public');
        abort_unless($ruta, 500, 'No se pudo guardar la imagen. Inténtalo de nuevo.');

        return $this->reemplazarImagen($local, $tipo, $ruta);
    }

    public function eliminarImagen(string $tipo): JsonResponse
    {
        return $this->reemplazarImagen($this->ctx->get(), $tipo, null);
    }

    /** El archivo anterior se borra después de guardar: si algo falla, la carta no queda sin imagen. */
    private function reemplazarImagen(Tenant $local, string $tipo, ?string $ruta): JsonResponse
    {
        $anterior = $local->config['marca'][$tipo] ?? null;
        $this->guardar($local, [$tipo => $ruta]);
        if ($anterior) {
            Storage::disk('public')->delete($anterior);
        }

        return $this->estado($local);
    }

    /** Un campo vacío se quita. */
    private function guardar(Tenant $local, array $cambios): void
    {
        $config = $local->config ?? [];
        $config['marca'] = array_filter(array_merge($config['marca'] ?? [], $cambios), fn ($v) => filled($v));
        $local->config = $config;
        $local->save();
    }

    private function estado(Tenant $local): JsonResponse
    {
        return response()->json(['nombre' => $local->nombre, 'marca' => $local->marca()]);
    }
}
