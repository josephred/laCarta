<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Imagen de un ítem de carta (§5.2 extendido). Varias por ítem, ordenadas.
 * `url` es pública (archivo subido al disco public o URL externa); `ruta` guarda
 * el path en el disco cuando es un archivo subido, para poder borrarlo.
 */
class MenuItemImagen extends Model
{
    use BelongsToTenant;

    protected $table = 'menu_item_imagenes';

    protected $fillable = ['tenant_id', 'menu_item_id', 'url', 'ruta', 'orden'];

    protected $casts = ['orden' => 'integer'];

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }
}
