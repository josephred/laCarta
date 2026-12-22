<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Llamada de una mesa al mozo: timbre (campanilla) o mensaje directo (§3, §13).
 * Nace desde la sesión de mesa del cliente; la atiende el garzón asignado.
 */
class LlamadaMesa extends Model
{
    use BelongsToTenant;

    protected $table = 'llamadas_mesa';

    protected $fillable = [
        'tenant_id', 'mesa_id', 'cuenta_id', 'sesion_mesa_id', 'usuario_id',
        'tipo', 'mensaje', 'estado', 'atendida_at',
    ];

    protected $casts = ['atendida_at' => 'datetime'];

    public function mesa(): BelongsTo
    {
        return $this->belongsTo(Mesa::class);
    }

    public function garzon(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
