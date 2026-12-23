<?php

namespace App\Services;

use App\Models\Categoria;
use App\Models\CredencialPago;
use App\Models\Empresa;
use App\Models\MenuItem;
use App\Models\Mesa;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Crea un local (tenant) listo para operar: país, carta y mesas con QR. Lo usan el registro
 * público (primer local de una empresa) y el panel (sucursales de una empresa existente).
 */
class AltaLocalService
{
    private const CARTA_BASE = ['Entradas', 'Principales', 'Bebidas', 'Postres'];

    public function __construct(protected TenantContext $ctx) {}

    /** $origen: local del que se copian la carta, las credenciales de pago y/o la imagen del negocio. */
    public function crear(Empresa $empresa, string $nombre, string $pais, int $numMesas, ?Tenant $origen = null, bool $copiarCarta = false, bool $copiarPagos = false, bool $copiarMarca = false): Tenant
    {
        $p = config("paises.$pais");
        $anterior = $this->ctx->get();

        try {
            return DB::transaction(function () use ($empresa, $nombre, $pais, $p, $numMesas, $origen, $copiarCarta, $copiarPagos, $copiarMarca) {
                $config = ['iva' => $p['impuesto']['tasa']];
                if ($origen && $copiarCarta) {
                    $config += array_intersect_key($origen->config ?? [], ['dietary_tags' => 1]);
                }
                if ($origen && $copiarPagos) {
                    $config += array_intersect_key($origen->config ?? [], ['pasarela' => 1]);
                }

                $local = Tenant::create([
                    'empresa_id' => $empresa->id,
                    'nombre' => $nombre,
                    'slug' => $this->slugUnico($nombre),
                    'pais' => $pais,
                    'moneda' => $p['moneda'],
                    'zona_horaria' => $p['zona'],
                    'config' => $config,
                    'estado' => 'activo',
                ]);

                if ($origen && $copiarCarta) {
                    $this->copiarCarta($origen, $local);
                }
                if ($origen && $copiarPagos) {
                    foreach (CredencialPago::withoutGlobalScopes()->where('tenant_id', $origen->id)->get() as $c) {
                        CredencialPago::create(['tenant_id' => $local->id, 'pasarela' => $c->pasarela, 'datos' => $c->datos]);
                    }
                }

                if ($origen && $copiarMarca) {
                    $this->copiarMarca($origen, $local);
                }

                // Con el local en contexto, los modelos con BelongsToTenant autocompletan tenant_id.
                $this->ctx->set($local);

                if (! ($origen && $copiarCarta)) {
                    foreach (self::CARTA_BASE as $i => $categoria) {
                        Categoria::create(['nombre' => $categoria, 'orden' => $i + 1, 'activa' => true]);
                    }
                }
                for ($i = 1; $i <= $numMesas; $i++) {
                    Mesa::create(['nombre' => "Mesa {$i}", 'token_qr' => (string) Str::uuid(), 'estado' => 'libre', 'capacidad' => 4]);
                }

                return $local;
            });
        } finally {
            $anterior ? $this->ctx->set($anterior) : $this->ctx->clear();
        }
    }

    /** Lo que es del negocio y no de la dirección: ni horario, ni contacto, ni wifi. */
    private function copiarMarca(Tenant $origen, Tenant $local): void
    {
        $marca = array_intersect_key($origen->config['marca'] ?? [], array_flip([...Tenant::MARCA_IMAGENES, 'frase', 'instagram', 'web']));
        foreach (Tenant::MARCA_IMAGENES as $tipo) {
            if (isset($marca[$tipo])) {
                $marca[$tipo] = $this->copiarArchivo($marca[$tipo], 'marca/'.$local->id);
            }
        }
        $local->update(['config' => [...$local->config, 'marca' => array_filter($marca)]]);
    }

    /** Archivo propio: borrarlo en un local no lo quita del otro. Null si el original ya no existe. */
    private function copiarArchivo(string $ruta, string $carpeta): ?string
    {
        $disco = Storage::disk('public');
        $nueva = $carpeta.'/'.Str::random(40).'.'.pathinfo($ruta, PATHINFO_EXTENSION);

        return $disco->exists($ruta) && $disco->copy($ruta, $nueva) ? $nueva : null;
    }

    /** Copia independiente: después, cada local cambia sus platos y precios por separado. */
    private function copiarCarta(Tenant $origen, Tenant $local): void
    {
        $this->ctx->set($origen);
        $categorias = Categoria::orderBy('orden')->get();
        $items = MenuItem::with(['grupos.opciones', 'imagenes'])->where('activo', true)->get()->groupBy('categoria_id');

        $this->ctx->set($local);
        $clonar = function ($modelo, array $cambios = []) use ($local) {
            $copia = $modelo->replicate()->setRelations([])->fill($cambios + ['tenant_id' => $local->id]);
            $copia->save();

            return $copia;
        };

        foreach ($categorias as $categoria) {
            $nueva = $clonar($categoria);
            foreach ($items[$categoria->id] ?? [] as $item) {
                $copia = $clonar($item, ['categoria_id' => $nueva->id]);
                foreach ($item->grupos as $grupo) {
                    $nuevoGrupo = $clonar($grupo, ['menu_item_id' => $copia->id]);
                    foreach ($grupo->opciones as $opcion) {
                        $clonar($opcion, ['grupo_id' => $nuevoGrupo->id]);
                    }
                }
                foreach ($item->imagenes as $imagen) {
                    $cambios = ['menu_item_id' => $copia->id];
                    if ($imagen->ruta && $ruta = $this->copiarArchivo($imagen->ruta, 'menu/'.$local->id)) {
                        $cambios += ['ruta' => $ruta, 'url' => Storage::disk('public')->url($ruta)];
                    }
                    $clonar($imagen, $cambios);
                }
            }
        }
    }

    /** Genera un slug único a partir del nombre (añade sufijo numérico si colisiona). */
    private function slugUnico(string $nombre): string
    {
        $base = Str::slug($nombre) ?: 'restaurante';
        $slug = $base;
        $n = 1;

        while (Tenant::where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$n);
        }

        return $slug;
    }
}
