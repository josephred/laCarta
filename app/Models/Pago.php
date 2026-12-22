<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pago extends Model
{
    use BelongsToTenant;

    protected $table = 'pagos';

    protected $fillable = [
        'tenant_id', 'cuenta_id', 'cliente_id', 'metodo',
        'proveedor_pago_id', 'monto', 'moneda', 'estado', 'payload',
    ];

    protected $casts = ['payload' => 'array', 'monto' => 'integer'];

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class);
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(PagoEvento::class);
    }
}
