<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Categoria extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'categorias';

    protected $fillable = ['tenant_id', 'nombre', 'traducciones', 'orden', 'activa'];

    protected $casts = ['activa' => 'boolean', 'orden' => 'integer', 'traducciones' => 'array'];

    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class)->orderBy('orden');
    }
}
