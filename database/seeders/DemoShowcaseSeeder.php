<?php

namespace Database\Seeders;

use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\PayrollGroup;
use App\Models\PricingScenario;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PricingSimulationService;
use App\Support\PermissionRegistry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Strictly-Guarded Synthetic Demonstration Data Seeder (Checkpoints 7.26–7.28).
 * Refuses to execute unless AEROHR_DEMO_MODE=true. Uses 100% fictional data and random passwords.
 * NEVER run against the active development database or customer production databases.
 */
class DemoShowcaseSeeder extends Seeder
{
    public function run(int $officeEmployees = 50, int $manufacturingEmployees = 250): void
    {
        if (! config('aerohr.demo_mode')) {
            throw new RuntimeException('DemoShowcaseSeeder ditolak: AEROHR_DEMO_MODE tidak aktif.');
        }

        if (app()->environment('production')) {
            throw new RuntimeException('DemoShowcaseSeeder ditolak: tidak diizinkan pada APP_ENV=production.');
        }

        $defaultConn = (string) config('database.default');
        $dbName = (string) config("database.connections.{$defaultConn}.database", '');

        if ($defaultConn === 'sqlite') {
            $activeDevDb = database_path('database.sqlite');
            if ($dbName !== ':memory:' && realpath($dbName) && realpath($activeDevDb) && realpath($dbName) === realpath($activeDevDb)) {
                throw new RuntimeException('DemoShowcaseSeeder ditolak: tidak boleh dijalankan terhadap database development aktif.');
            }
            $approvedSqlite = $dbName === ':memory:' || (bool) config('aerohr.demo_database_approved', false);
            if (! $approvedSqlite) {
                throw new RuntimeException('DemoShowcaseSeeder ditolak: identitas database SQLite belum disetujui secara eksplisit (AEROHR_DEMO_DB_APPROVED=true).');
            }
        } else {
            $approvedServerDb = (bool) config('aerohr.demo_database_approved', false);
            if (! $approvedServerDb) {
                throw new RuntimeException('DemoShowcaseSeeder ditolak: identitas database target belum disetujui secara eksplisit (AEROHR_DEMO_DB_APPROVED=true).');
            }
        }

        if (Tenant::query()->where('slug', 'not like', 'demo-%')->exists()) {
            throw new RuntimeException('DemoShowcaseSeeder ditolak: terdeteksi tenant non-demo pada database target.');
        }

        if (User::query()->where('account_type', 'company')->where('email', 'not like', 'demo.%@example.test')->exists()) {
            throw new RuntimeException('DemoShowcaseSeeder ditolak: terdeteksi data karyawan non-demo pada database target.');
        }

        SubscriptionPlan::ensureDefaultTemplates();
        $proPlan = SubscriptionPlan::query()->where('code', 'professional')->first();
        $entPlan = SubscriptionPlan::query()->where('code', 'enterprise')->first();

        $officeTenant = $this->seedCompanyTenant(
            'PT Sinar Digital Nusantara [DEMO]',
            'demo-office-nusantara',
            'office',
            $proPlan?->id,
            'professional',
            $officeEmployees
        );

        $this->seedCompanyTenant(
            'PT Karya Manufaktur Sejahtera [DEMO]',
            'demo-factory-sejahtera',
            'factory',
            $entPlan?->id,
            'enterprise',
            $manufacturingEmployees
        );

        $superadmin = User::query()->where('account_type', 'superadmin')->first();
        if ($superadmin && ! PricingScenario::query()->where('name', 'Base Case Investor Demo [DEMO]')->exists()) {
            $preset = PricingSimulationService::illustrativeExamplePreset();
            PricingScenario::query()->create([
                'created_by' => $superadmin->id,
                'name' => 'Base Case Investor Demo [DEMO]',
                'label' => 'base_case',
                'status' => 'active',
                'calculation_version' => PricingSimulationService::CALCULATION_VERSION,
                'plans_input' => $preset['plans'],
                'expenses_input' => $preset['expenses'],
                'assumptions_input' => $preset['assumptions'],
                'projection_input' => $preset['projection'],
                'summary_output' => PricingSimulationService::simulate($preset['plans'], $preset['expenses'], $preset['assumptions']),
            ]);
        }

        if ($this->command) {
            $this->command->info("DemoShowcaseSeeder selesai: Office ({$officeEmployees}) & Manufacturing ({$manufacturingEmployees}) — tenant #{$officeTenant->id}+.");
        }
    }

    private function seedCompanyTenant(
        string $name,
        string $slug,
        string $industry,
        ?int $planId,
        string $planSlug,
        int $employeeCount
    ): Tenant {
        $tenant = Tenant::query()->firstOrCreate(
            ['slug' => $slug],
            [
                'name' => $name,
                'email' => "admin@{$slug}.example.test",
                'industry_type' => $industry,
                'plan_slug' => $planSlug,
                'subscription_plan_id' => $planId,
                'max_employees' => max(100, $employeeCount + 50),
                'is_active' => true,
                'timezone' => 'Asia/Jakarta',
                'default_locale' => 'id',
            ]
        );

        $roles = [];
        foreach (PermissionRegistry::defaultRoles() as $def) {
            $roles[$def['slug']] = CompanyRole::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'slug' => $def['slug']],
                [
                    'name' => $def['name'],
                    'description' => $def['description'],
                    'badge_color' => $def['badge_color'],
                    'portal_access' => $def['portal_access'],
                    'default_scope' => $def['default_scope'] ?? 'self',
                    'workspace_type' => $def['workspace_type'] ?? 'office',
                    'permissions' => $def['permissions'],
                    'is_system' => true,
                ]
            );
        }

        $dept = Department::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'name' => $industry === 'factory' ? 'Produksi Line A [DEMO]' : 'Operasional & HR [DEMO]'],
            ['workspace_mode' => $industry === 'factory' ? 'field' : 'full', 'kpi_score' => 94.0]
        );

        PayrollGroup::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'code' => 'DEMO-MONTHLY'],
            ['name' => 'Grup Gaji Bulanan [DEMO]', 'payroll_frequency' => 'monthly', 'is_active' => true, 'is_default' => true]
        );

        $defaultRoleSlug = $industry === 'factory' ? 'factory_operator' : 'office_employee';
        $existingCount = User::query()->where('tenant_id', $tenant->id)->where('account_type', 'company')->count();
        $toCreate = max(0, $employeeCount - $existingCount);
        $now = now();
        $batch = [];

        for ($i = 1; $i <= $toCreate; $i++) {
            $seq = $existingCount + $i;
            $roleSlug = match ($seq) {
                1 => 'owner',
                2 => 'hr_manager',
                3 => 'finance_payroll',
                4 => $industry === 'factory' ? 'factory_supervisor' : 'office_manager',
                default => $defaultRoleSlug,
            };
            $batch[] = [
                'tenant_id' => $tenant->id,
                'company_role_id' => $roles[$roleSlug]->id ?? null,
                'department_id' => $dept->id,
                'name' => "Karyawan Demo {$slug} #{$seq}",
                'email' => "demo.{$slug}.{$seq}@example.test",
                'password' => Hash::make(Str::random(24)),
                'account_type' => 'company',
                'access_scope' => $seq <= 3 ? 'tenant' : 'self',
                'employee_code' => str_pad((string) $seq, 6, '0', STR_PAD_LEFT),
                'position_title' => $seq === 1 ? 'Owner / Direktur [DEMO]' : ($industry === 'factory' ? 'Operator Produksi [DEMO]' : 'Staff Operasional [DEMO]'),
                'contract_type' => 'PKWTT',
                'base_salary' => 5000000,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if (count($batch) >= 100) {
                User::query()->insert($batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            User::query()->insert($batch);
        }

        return $tenant;
    }
}
