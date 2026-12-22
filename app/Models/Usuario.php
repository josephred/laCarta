<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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

    protected $fillable = ['tenant_id', 'empresa_id', 'rol', 'nombre', 'email', 'password_hash', 'estado'];

    protected $hidden = ['password_hash', 'remember_token'];

    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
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

    /** Dueño de una empresa: administra todos sus locales con un solo acceso. */
    public function esDueno(): bool
    {
        return $this->empresa_id !== null && $this->rol === 'admin_restaurante';
    }

    /** Locales a los que puede entrar: los de su empresa si es dueño; si no, solo el suyo. */
    public function locales(): Builder
    {
        return $this->esDueno()
            ? Tenant::where('empresa_id', $this->empresa_id)->orderBy('id')
            : Tenant::whereKey($this->tenant_id);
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
