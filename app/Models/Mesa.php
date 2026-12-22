<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Mesa extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'mesas';

    protected $fillable = ['tenant_id', 'tipo', 'nombre', 'sector', 'usuario_id', 'token_qr', 'capacidad', 'estado'];

    protected $casts = ['capacidad' => 'integer'];

    public function cuentas(): HasMany
    {
        return $this->hasMany(Cuenta::class);
    }

    /** Garzón (mesero) asignado a la mesa. */
    public function garzon(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function llamadas(): HasMany
    {
        return $this->hasMany(LlamadaMesa::class);
    }

    public function llamadasPendientes(): HasMany
    {
        return $this->llamadas()->where('estado', 'pendiente');
    }

    /** Cuenta en curso, también mientras espera el pago (`solicita_pago`). */
    public function cuentaAbierta(): HasOne
    {
        return $this->hasOne(Cuenta::class)->whereIn('estado', Cuenta::EN_CURSO)->latest('id');
    }
}
