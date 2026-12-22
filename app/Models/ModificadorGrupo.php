<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ModificadorGrupo extends Model
{
    use BelongsToTenant;

    protected $table = 'modificador_grupos';

    protected $fillable = ['tenant_id', 'menu_item_id', 'nombre', 'traducciones', 'tipo', 'min', 'max', 'obligatorio', 'orden'];

    protected $casts = [
        'obligatorio' => 'boolean',
        'min' => 'integer',
        'max' => 'integer',
        'traducciones' => 'array',
        'orden' => 'integer',
    ];

    public function opciones(): HasMany
    {
        return $this->hasMany(ModificadorOpcion::class, 'grupo_id')->orderBy('orden');
    }

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }
}
