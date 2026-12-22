<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PagoEvento extends Model
{
    use BelongsToTenant;

    protected $table = 'pago_eventos';

    protected $fillable = ['tenant_id', 'pago_id', 'proveedor', 'tipo_evento', 'payload', 'firma_valida', 'recibido_at'];

    protected $casts = [
        'payload' => 'array',
        'firma_valida' => 'boolean',
        'recibido_at' => 'datetime',
    ];

    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class);
    }
}
