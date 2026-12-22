<?php

namespace App\Support;

use App\Models\Tenant;

/**
 * Contexto de tenant de la petición actual (§6). Se registra como singleton.
 * El middleware lo fija tras resolver el tenant (por token QR, sesión de mesa o JWT);
 * el TenantScope y el trait BelongsToTenant lo leen para aislar los datos.
 */
class TenantContext
{
    protected ?Tenant $tenant = null;

    public function set(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function get(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->id;
    }

    public function check(): bool
    {
        return $this->tenant !== null;
    }

    public function clear(): void
    {
        $this->tenant = null;
    }
}
