<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClienteIdentidad extends Model
{
    protected $table = 'cliente_identidades';

    protected $fillable = ['cliente_id', 'proveedor', 'proveedor_uid', 'email_verificado'];

    protected $casts = ['email_verificado' => 'boolean'];

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }
}
