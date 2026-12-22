<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    use HasFactory;

    protected $fillable = ['nombre', 'slug', 'moneda', 'zona_horaria', 'dominio', 'config', 'estado'];

    protected $casts = ['config' => 'array'];

    public function mesas(): HasMany
    {
        return $this->hasMany(Mesa::class);
    }

    public function categorias(): HasMany
    {
        return $this->hasMany(Categoria::class);
    }

    public function menuItems(): HasMany
    {
        return $this->hasMany(MenuItem::class);
    }

    public function usuarios(): HasMany
    {
        return $this->hasMany(Usuario::class);
    }

    /** Tasa de IVA del tenant (o la de plataforma por defecto). */
    public function ivaRate(): float
    {
        return (float) ($this->config['iva'] ?? config('lacarta.iva_por_defecto'));
    }

    /** Decimales de la moneda según exponente ISO-4217 (CLP=0, ARS=2). */
    public function decimales(): int
    {
        return in_array($this->moneda, ['CLP', 'JPY', 'PYG', 'CLF'], true) ? 0 : 2;
    }
}
