<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Identidad GLOBAL de comensal (§7). No lleva tenant_id: se reutiliza entre restaurantes.
 */
class Cliente extends Model
{
    protected $table = 'clientes';

    protected $fillable = ['nombre', 'email', 'avatar_url', 'telefono', 'estado'];

    public function identidades(): HasMany
    {
        return $this->hasMany(ClienteIdentidad::class);
    }
}
