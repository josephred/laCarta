<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemPedidoModificador extends Model
{
    use BelongsToTenant;

    protected $table = 'items_pedido_modificadores';

    protected $fillable = ['tenant_id', 'item_pedido_id', 'modificador_opcion_id', 'nombre_snapshot', 'precio_extra'];

    protected $casts = ['precio_extra' => 'integer'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(ItemPedido::class, 'item_pedido_id');
    }
}
