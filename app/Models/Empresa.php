<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Dueño de uno o varios locales. Sus usuarios (usuarios.empresa_id) entran a todos ellos. */
class Empresa extends Model
{
    protected $table = 'empresas';

    protected $fillable = ['nombre'];

    public function locales(): HasMany
    {
        return $this->hasMany(Tenant::class)->orderBy('id');
    }
}
