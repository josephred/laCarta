<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Personal de la plataforma (§3). tenant_id NULL = superadmin.
 * La contraseña vive en `password_hash`; getAuthPassword() lo expone al guard.
 */
class Usuario extends Authenticatable
{
    use HasFactory;

    protected $table = 'usuarios';

    protected $fillable = ['tenant_id', 'rol', 'nombre', 'email', 'password_hash', 'estado'];

    protected $hidden = ['password_hash', 'remember_token'];

    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** Mesas de las que este usuario (garzón) es responsable. */
    public function mesasAsignadas(): HasMany
    {
        return $this->hasMany(Mesa::class, 'usuario_id');
    }

    public function esGarzon(): bool
    {
        return in_array($this->rol, ['staff', 'admin_restaurante'], true);
    }

    public function esSuperadmin(): bool
    {
        return $this->rol === 'superadmin';
    }

    public function estaActivo(): bool
    {
        return $this->estado === 'activo';
    }
}
