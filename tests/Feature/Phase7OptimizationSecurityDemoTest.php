<?php

namespace Tests\Feature;

use App\Models\CompanyRole;
use App\Models\PricingVersion;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ApiCredentialLifecycleService;
use App\Services\DataExportService;
use App\Services\DataImportService;
use Database\Seeders\DemoShowcaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class Phase7OptimizationSecurityDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_http_security_headers_and_zero_leak_health_endpoint(): void
    {
        // 1. Security headers applied on web responses (camera=(self) compatible with attendance selfie)
        $res = $this->get('/login');
        $res->assertOk();
        $res->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $res->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $res->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(self)');

        // 2. Public /health endpoint returns minimal status + throttle headers without leaking env/versions/paths
        $health = $this->get('/health');
        $health->assertOk()
            ->assertHeader('X-RateLimit-Limit', '60')
            ->assertExactJson([
                'status' => 'ok',
                'database' => 'ok',
            ]);
    }

    public function test_health_endpoint_returns_503_zero_leak_on_database_failure(): void
    {
        DB::shouldReceive('select')->once()->with('SELECT 1')->andThrow(new RuntimeException('Simulated DB down with secret path /var/lib/secret'));

        $health = $this->get('/health');
        $health->assertStatus(503)->assertExactJson([
            'status' => 'degraded',
            'database' => 'error',
        ]);
        $this->assertStringNotContainsString('/var/lib/secret', $health->getContent());
    }

    public function test_demo_mode_disabled_by_default_and_multi_layer_seeder_guards(): void
    {
        // 1. Demo mode MUST be disabled by default
        $this->assertFalse((bool) config('aerohr.demo_mode'));

        // 2. DemoShowcaseSeeder refuses to run when demo_mode is false
        try {
            (new DemoShowcaseSeeder())->run(5, 5);
            $this->fail('Expected DemoShowcaseSeeder to refuse when AEROHR_DEMO_MODE is false');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('AEROHR_DEMO_MODE', $e->getMessage());
        }

        // 3. When explicitly enabled in isolated test environment, DemoShowcaseSeeder creates 2 fictional tenants cleanly and is idempotent
        User::query()->create([
            'name' => 'Demo Superadmin',
            'email' => 'sa-demo@example.test',
            'password' => Hash::make('StrongRandomPass123!'),
            'account_type' => 'superadmin',
            'is_active' => true,
        ]);

        config(['aerohr.demo_mode' => true]);
        (new DemoShowcaseSeeder())->run(8, 12);
        // Repeat run must be idempotent without duplicating records
        (new DemoShowcaseSeeder())->run(8, 12);

        $office = Tenant::query()->where('slug', 'demo-office-nusantara')->first();
        $factory = Tenant::query()->where('slug', 'demo-factory-sejahtera')->first();
        $this->assertNotNull($office);
        $this->assertNotNull($factory);
        $this->assertSame(8, User::query()->where('tenant_id', $office->id)->where('account_type', 'company')->count());
        $this->assertSame(12, User::query()->where('tenant_id', $factory->id)->where('account_type', 'company')->count());

        // 4. Rejects execution even when a SINGLE non-demo customer tenant exists (7M.1)
        Tenant::query()->create(['name' => 'Customer A', 'slug' => 'customer-a', 'email' => 'a@customer-a.test', 'is_active' => true]);
        try {
            (new DemoShowcaseSeeder())->run(5, 5);
            $this->fail('Expected DemoShowcaseSeeder to refuse when even ONE non-demo tenant exists');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tenant non-demo', $e->getMessage());
        }

        // 5. Rejects unknown OR misleading demo-like SQLite database filename unless explicitly approved (7G.3)
        $origDb = config('database.connections.sqlite.database');
        config(['database.connections.sqlite.database' => 'C:\\tmp\\demo_prod_misleading.sqlite', 'aerohr.demo_database_approved' => false]);
        try {
            (new DemoShowcaseSeeder())->run(5, 5);
            $this->fail('Expected DemoShowcaseSeeder to refuse misleading demo-like filename without explicit approval');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('belum disetujui secara eksplisit', $e->getMessage());
        } finally {
            config(['database.connections.sqlite.database' => $origDb]);
        }
    }

    public function test_demo_mode_blocks_commercial_pricing_publication_and_renders_banner(): void
    {
        SubscriptionPlan::ensureDefaultTemplates();
        $plan = SubscriptionPlan::query()->where('code', 'professional')->firstOrFail();

        $sa = User::query()->create([
            'name' => 'Platform SA',
            'email' => 'sa-p7f@example.test',
            'password' => Hash::make('StrongPass123!'),
            'account_type' => 'superadmin',
            'is_active' => true,
        ]);

        $version = PricingVersion::query()->create([
            'subscription_plan_id' => $plan->id,
            'version_number' => 1,
            'status' => 'draft',
            'pricing_model' => 'flat_monthly',
            'base_price_idr' => 999000,
            'created_by' => $sa->id,
        ]);

        config(['aerohr.demo_mode' => true]);

        // Direct HTTP POST to publish commercial pricing is blocked in demo mode
        $this->actingAs($sa)
            ->post(route('superadmin.billing.pricing.publish', $version))
            ->assertStatus(403);

        // Direct HTTP POST to real company registration by guest is blocked in demo mode (7M.2)
        auth()->logout();
        $this->post('/register', [
            'company_name' => 'Real Corp',
            'industry_type' => 'office',
            'name' => 'Real Owner',
            'email' => 'real@corp.test',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ])->assertStatus(403);

        // Direct HTTP POST to live payment gateway webhook is blocked in demo mode, while sandbox reaches HMAC check (7M.2)
        $this->postJson('/webhooks/saas-payment/midtrans', ['event_id' => 'evt_live_1'])
            ->assertStatus(403);
        $sandboxResp = $this->postJson('/webhooks/saas-payment/sandbox', ['event_id' => 'evt_sandbox_1']);
        $this->assertTrue(in_array($sandboxResp->status(), [400, 401], true));

        // Demo mode banner is rendered on authenticated layout
        $this->actingAs($sa)
            ->get('/superadmin')
            ->assertOk()
            ->assertSee('MODE DEMO', false);
    }

    public function test_resource_limits_and_legacy_webhook_flag_runtime_enforcement(): void
    {
        // 1. Export limit reads config('aerohr.limits.max_export_rows')
        config(['aerohr.limits.max_export_rows' => 250]);
        $this->assertSame(250, DataExportService::maxExportRows());

        // 2. Import limit rejects oversized CSV cleanly without silent truncation
        $tenant = Tenant::query()->create(['name' => 'Limit Test Co', 'slug' => 'limit-test-co', 'email' => 'admin@limit-test.test', 'is_active' => true]);
        $role = CompanyRole::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Owner',
            'slug' => 'owner',
            'portal_access' => 'app',
            'default_scope' => 'tenant',
            'workspace_type' => 'office',
            'permissions' => ['employees.manage'],
            'is_system' => true,
        ]);
        $owner = User::query()->create([
            'tenant_id' => $tenant->id,
            'company_role_id' => $role->id,
            'name' => 'Owner Limit',
            'email' => 'owner-limit@example.test',
            'password' => Hash::make('StrongPass123!'),
            'account_type' => 'company',
            'access_scope' => 'tenant',
            'is_active' => true,
        ]);

        config(['aerohr.limits.max_import_rows' => 2]);

        // Below limit (1 row): allowed
        $csvBelow = "employee_code,name,email,department_name,position_title,contract_type,base_salary\n"
            ."EMP-001,A,a@example.test,Ops,Staff,PKWTT,5000000\n";
        $batchBelow = DataImportService::createPreviewFromBinary($owner, 'employees', $csvBelow, 'below.csv', 'csv');
        $this->assertSame(1, $batchBelow->total_rows);

        // Exactly at limit (2 rows): allowed
        $csvExact = "employee_code,name,email,department_name,position_title,contract_type,base_salary\n"
            ."EMP-001,A,a@example.test,Ops,Staff,PKWTT,5000000\n"
            ."EMP-002,B,b@example.test,Ops,Staff,PKWTT,5000000\n";
        $batchExact = DataImportService::createPreviewFromBinary($owner, 'employees', $csvExact, 'exact.csv', 'csv');
        $this->assertSame(2, $batchExact->total_rows);

        // Above limit (3 rows): rejected explicitly without silent truncation
        $csv = "employee_code,name,email,department_name,position_title,contract_type,base_salary\n"
            ."EMP-001,A,a@example.test,Ops,Staff,PKWTT,5000000\n"
            ."EMP-002,B,b@example.test,Ops,Staff,PKWTT,5000000\n"
            ."EMP-003,C,c@example.test,Ops,Staff,PKWTT,5000000\n";

        try {
            DataImportService::createPreviewFromBinary($owner, 'employees', $csv, 'overlimit.csv', 'csv');
            $this->fail('Expected DataImportService to reject CSV exceeding aerohr.limits.max_import_rows');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('melebihi batas sistem (2 baris)', $e->getMessage());
        }

        // 3. Legacy plaintext webhook flag is consumed by ApiCredentialLifecycleService
        config(['aerohr.allow_legacy_plaintext_webhook_keys' => false]);
        $this->assertFalse(ApiCredentialLifecycleService::allowLegacyPlaintextFallback());
    }
}
