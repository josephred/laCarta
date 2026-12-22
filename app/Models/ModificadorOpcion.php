<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModificadorOpcion extends Model
{
    use BelongsToTenant;

    protected $table = 'modificador_opciones';

    protected $fillable = ['tenant_id', 'grupo_id', 'nombre', 'traducciones', 'precio_extra', 'disponible', 'orden'];

    protected $casts = [
        'disponible' => 'boolean',
        'precio_extra' => 'integer',
        'traducciones' => 'array',
        'orden' => 'integer',
    ];

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(ModificadorGrupo::class, 'grupo_id');
    }
}
