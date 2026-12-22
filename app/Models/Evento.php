<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Cola append-only para tiempo real por polling con cursor (§10).
 * Sin updated_at: los eventos no se modifican.
 */
class Evento extends Model
{
    use BelongsToTenant;

    protected $table = 'eventos';

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'mesa_id', 'cuenta_id', 'tipo', 'payload', 'created_at'];

    protected $casts = ['payload' => 'array', 'created_at' => 'datetime'];
}
