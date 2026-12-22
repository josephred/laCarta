<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MenuItem extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'menu_items';

    protected $fillable = [
        'tenant_id', 'categoria_id', 'nombre', 'traducciones', 'descripcion', 'descripcion_detallada', 'precio',
        'imagen_url', 'disponible', 'stock', 'alergenos', 'orden', 'activo',
    ];

    protected $casts = [
        'disponible' => 'boolean',
        'activo' => 'boolean',
        'stock' => 'integer',
        'alergenos' => 'array',
        'traducciones' => 'array',
        'precio' => 'integer',
        'orden' => 'integer',
    ];

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    public function grupos(): HasMany
    {
        return $this->hasMany(ModificadorGrupo::class)->orderBy('orden');
    }

    public function imagenes(): HasMany
    {
        return $this->hasMany(MenuItemImagen::class)->orderBy('orden')->orderBy('id');
    }

    /**
     * URLs de imágenes en orden. Usa la tabla menu_item_imagenes; si está vacía,
     * cae al campo legado `imagen_url` (retrocompatibilidad con datos antiguos/seed).
     *
     * @return list<string>
     */
    public function imagenesUrls(): array
    {
        $urls = $this->relationLoaded('imagenes')
            ? $this->imagenes->pluck('url')->all()
            : $this->imagenes()->pluck('url')->all();

        if (! $urls && $this->imagen_url) {
            $urls = [$this->imagen_url];
        }

        return array_values($urls);
    }

    /** ¿Se puede pedir? Activo, disponible y con stock (si aplica). */
    public function pedible(int $cantidad = 1): bool
    {
        if (! $this->activo || ! $this->disponible) {
            return false;
        }

        return $this->stock === null || $this->stock >= $cantidad;
    }
}
