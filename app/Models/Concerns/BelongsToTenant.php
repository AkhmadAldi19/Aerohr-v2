<?php

namespace App\Models\Concerns;

use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Automatic Tenant Isolation Global Scope + explicit local scope for Direct Tenant-Owned models.
 * Active whenever TenantContext::hasTenant() is set by validated middleware or explicit TenantContext::runAs().
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder): void {
            if (TenantContext::hasTenant()) {
                $builder->where($builder->qualifyColumn('tenant_id'), TenantContext::id());
            }
        });

        static::creating(function (Model $model): void {
            if (TenantContext::hasTenant() && empty($model->getAttribute('tenant_id'))) {
                $model->setAttribute('tenant_id', TenantContext::id());
            }
        });
    }

    public function scopeForTenant(Builder $query, ?int $tenantId): Builder
    {
        if (! $tenantId) {
            return $query->whereRaw('1 = 0');
        }

        return $query->withoutGlobalScope('tenant')
            ->where($query->qualifyColumn('tenant_id'), $tenantId);
    }

    public function scopeWithoutTenantScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope('tenant');
    }
}
