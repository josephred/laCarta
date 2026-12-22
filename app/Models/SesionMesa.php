<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Participación de un dispositivo/cliente en una cuenta (§8).
 * El token autoriza pedir SOLO sobre su propia cuenta.
 */
class SesionMesa extends Model
{
    use BelongsToTenant;

    protected $table = 'sesiones_mesa';

    protected $fillable = ['tenant_id', 'cuenta_id', 'cliente_id', 'token', 'nombre_display', 'estado', 'expira_at'];

    protected $casts = ['expira_at' => 'datetime'];

    protected $hidden = ['token'];

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function estaVigente(): bool
    {
        return $this->estado === 'activa'
            && ($this->expira_at === null || $this->expira_at->isFuture());
    }
}
