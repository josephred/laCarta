<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Tenant extends Model
{
    use HasFactory;

    public const MARCA_IMAGENES = ['logo', 'portada'];

    public const MARCA_TEXTOS = ['frase', 'direccion', 'horario', 'whatsapp', 'instagram', 'web', 'wifi_red', 'wifi_clave'];

    protected $fillable = ['empresa_id', 'nombre', 'slug', 'pais', 'moneda', 'zona_horaria', 'dominio', 'config', 'estado'];

    protected $attributes = ['pais' => 'CL'];

    protected $casts = ['config' => 'array'];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /** Pasarelas que operan en el país del local (vacío = solo efectivo). */
    public function pasarelas(): array
    {
        return config("paises.{$this->pais}.pasarelas", []);
    }

    /** Pasarela elegida para cobrar en línea, o la primera del país; null si no hay ninguna. */
    public function pasarela(): ?string
    {
        $elegida = $this->config['pasarela'] ?? null;

        return in_array($elegida, $this->pasarelas(), true) ? $elegida : ($this->pasarelas()[0] ?? null);
    }

    /** Credenciales propias del local, o null. Nunca se usan las de otro negocio ni unas globales. */
    public function credencial(string $pasarela): ?array
    {
        return CredencialPago::withoutGlobalScopes()
            ->where('tenant_id', $this->id)->where('pasarela', $pasarela)->first()?->datos;
    }

    /** ¿Puede cobrar en línea? Con credenciales propias o en modo simulado de desarrollo. */
    public function cobraEnLinea(): bool
    {
        $pasarela = $this->pasarela();

        return $pasarela !== null && (config("services.$pasarela.sandbox") || $this->credencial($pasarela) !== null);
    }

    /** Personalización que ve el comensal: URL de las imágenes y textos, null lo que falte. */
    public function marca(): array
    {
        $m = $this->config['marca'] ?? [];
        $marca = [];
        foreach (self::MARCA_IMAGENES as $k) {
            $marca[$k] = isset($m[$k]) ? Storage::disk('public')->url($m[$k]) : null;
        }
        foreach (self::MARCA_TEXTOS as $k) {
            $marca[$k] = $m[$k] ?? null;
        }

        return $marca;
    }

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

    /** Parte de impuesto contenida en un importe con impuesto incluido. */
    public function impuestoIncluido(int $importe): int
    {
        $tasa = $this->ivaRate();

        return (int) round(config("paises.{$this->pais}.impuesto.sobre_total")
            ? $importe * $tasa
            : $importe - $importe / (1 + $tasa));
    }

    /** Decimales con que se guarda la moneda. COP no usa centavos en la práctica aunque ISO-4217 los defina. */
    public function decimales(): int
    {
        return in_array($this->moneda, ['CLP', 'COP', 'JPY', 'PYG', 'CLF'], true) ? 0 : 2;
    }
}
