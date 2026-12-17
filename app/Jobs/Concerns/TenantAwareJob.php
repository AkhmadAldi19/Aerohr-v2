<?php

namespace App\Jobs\Concerns;

use App\Models\Tenant;
use App\Support\TenantContext;
use RuntimeException;

/**
 * Preventive base trait for future queued jobs operating on tenant-owned resources.
 * Validates active tenant at runtime, binds TenantContext, and guarantees context cleanup.
 */
trait TenantAwareJob
{
    public int $tenantId;

    protected function runInTenantContext(callable $callback): mixed
    {
        if ($this->tenantId <= 0) {
            throw new RuntimeException('Tenant ID pada job tidak valid.');
        }

        $tenant = Tenant::query()->find($this->tenantId);
        if (! $tenant || ! $tenant->is_active) {
            throw new RuntimeException('Eksekusi job ditolak: tenant tidak ditemukan atau sedang nonaktif.');
        }

        return TenantContext::runAs($this->tenantId, $callback);
    }
}
