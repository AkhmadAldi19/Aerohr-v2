<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait BelongsToTenant
{
    public function scopeForTenant(Builder $query, ?int $tenantId): Builder
    {
        if (! $tenantId) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where($query->qualifyColumn('tenant_id'), $tenantId);
    }
}
