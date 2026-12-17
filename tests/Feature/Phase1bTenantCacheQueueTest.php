<?php

namespace Tests\Feature;

use App\Jobs\Concerns\TenantAwareJob;
use App\Models\Tenant;
use App\Support\TenantCache;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class Phase1bTenantCacheQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_tenant_cache_isolates_keys_across_tenants_and_users(): void
    {
        TenantCache::put(1, 'dashboard', 'summary', ['headcount' => 10]);
        TenantCache::put(2, 'dashboard', 'summary', ['headcount' => 99]);

        $this->assertSame(['headcount' => 10], TenantCache::get(1, 'dashboard', 'summary'));
        $this->assertSame(['headcount' => 99], TenantCache::get(2, 'dashboard', 'summary'));

        // Permission-sensitive user-scoped cache isolation
        TenantCache::put(1, 'payroll', 'preview', ['secret' => 'owner-only'], 300, 101);
        $this->assertNull(TenantCache::get(1, 'payroll', 'preview', null, 102));

        // Invalidating Tenant 1 MUST NOT affect Tenant 2
        TenantCache::forget(1, 'dashboard', 'summary');
        $this->assertNull(TenantCache::get(1, 'dashboard', 'summary'));
        $this->assertSame(['headcount' => 99], TenantCache::get(2, 'dashboard', 'summary'));
    }

    public function test_tenant_aware_job_restores_and_cleans_context_and_rejects_suspended_tenant(): void
    {
        $tenantA = Tenant::query()->firstOrFail();

        $job = new class($tenantA->id)
        {
            use TenantAwareJob;

            public function __construct(int $tenantId)
            {
                $this->tenantId = $tenantId;
            }

            public function execute(): ?int
            {
                return $this->runInTenantContext(fn () => TenantContext::id());
            }
        };

        $this->assertSame($tenantA->id, $job->execute());
        $this->assertFalse(TenantContext::hasTenant());

        // Suspended tenant MUST be rejected
        $tenantA->update(['is_active' => false]);
        $this->expectException(RuntimeException::class);
        $job->execute();
    }
}
