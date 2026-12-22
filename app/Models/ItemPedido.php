<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ItemPedido extends Model
{
    use BelongsToTenant;

    protected $table = 'items_pedido';

    protected $fillable = [
        'tenant_id', 'pedido_id', 'menu_item_id', 'nombre_snapshot',
        'cantidad', 'precio_unitario', 'precio_total', 'notas', 'estado_cocina',
    ];

    protected $casts = [
        'cantidad' => 'integer',
        'precio_unitario' => 'integer',
        'precio_total' => 'integer',
    ];

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    public function modificadores(): HasMany
    {
        return $this->hasMany(ItemPedidoModificador::class, 'item_pedido_id');
    }
}
