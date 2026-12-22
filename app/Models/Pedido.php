<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pedido extends Model
{
    use BelongsToTenant;

    protected $table = 'pedidos';

    protected $fillable = [
        'tenant_id', 'cuenta_id', 'cliente_id', 'sesion_mesa_id',
        'estado', 'subtotal', 'total', 'notas', 'idempotency_key',
    ];

    protected $casts = ['subtotal' => 'integer', 'total' => 'integer'];

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ItemPedido::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }
}
