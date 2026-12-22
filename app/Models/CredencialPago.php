<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** Cuenta de cobro de un local en una pasarela. `datos` se guarda cifrado. */
class CredencialPago extends Model
{
    use BelongsToTenant;

    protected $table = 'credenciales_pago';

    protected $fillable = ['tenant_id', 'pasarela', 'datos'];

    protected $hidden = ['datos'];

    protected $casts = ['datos' => 'encrypted:array'];
}
