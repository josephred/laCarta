<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cuenta extends Model
{
    use BelongsToTenant;

    /** Estados en los que la mesa sigue ocupada y se puede pedir o pagar. */
    public const EN_CURSO = ['abierta', 'solicita_pago'];

    protected $table = 'cuentas';

    protected $fillable = [
        'tenant_id', 'mesa_id', 'codigo', 'estado',
        'subtotal', 'impuestos', 'propina', 'descuento', 'total',
        'moneda', 'abierta_at', 'cerrada_at',
    ];

    protected $casts = [
        'abierta_at' => 'datetime',
        'cerrada_at' => 'datetime',
        'subtotal' => 'integer',
        'impuestos' => 'integer',
        'propina' => 'integer',
        'descuento' => 'integer',
        'total' => 'integer',
    ];

    public function mesa(): BelongsTo
    {
        return $this->belongsTo(Mesa::class);
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }

    public function sesiones(): HasMany
    {
        return $this->hasMany(SesionMesa::class);
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class);
    }

    public function estaAbierta(): bool
    {
        return in_array($this->estado, self::EN_CURSO, true);
    }
}
