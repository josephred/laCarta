<?php

namespace App\Models\Scopes;

use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Global scope multi-tenant (§6). Filtra automáticamente por el tenant activo,
 * de modo que ninguna consulta pueda leer datos de otro restaurante por olvido.
 * Si no hay tenant en contexto, no aplica filtro (p. ej. jobs/consola); en ese caso
 * el aislamiento debe garantizarse explícitamente donde corresponda.
 */
class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tenantId = app(TenantContext::class)->id();

        if ($tenantId !== null) {
            $builder->where($model->getTable().'.tenant_id', $tenantId);
        }
    }
}
