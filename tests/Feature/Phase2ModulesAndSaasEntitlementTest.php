<?php

namespace Tests\Feature;

use App\Models\CompanyRole;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\EmployeeQuotaService;
use App\Services\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase2ModulesAndSaasEntitlementTest extends TestCase
{
    use RefreshDatabase;

    private function makeSuperadmin(): User
    {
        return User::query()->create([
            'name' => 'Superadmin',
            'email' => 'superadmin-p2@aerohr.test',
            'password' => Hash::make('secret123'),
            'account_type' => 'superadmin',
            'is_active' => true,
        ]);
    }

    private function makeTenantWithOwner(string $slug): array
    {
        $tenant = Tenant::query()->create([
            'name' => "PT {$slug}",
            'slug' => $slug,
            'email' => "admin@{$slug}.test",
            'industry_type' => 'factory',
            'plan_slug' => 'enterprise',
            'max_employees' => 100,
            'is_active' => true,
        ]);

        $ownerRole = CompanyRole::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Owner',
            'slug' => 'owner',
            'permissions' => [
                'settings.manage', 'payroll.view', 'payroll.manage',
                'factory.instructions', 'projects.manage', 'workspace.view_all',
            ],
            'is_system' => true,
        ]);

        $owner = User::query()->create([
            'tenant_id' => $tenant->id,
            'company_role_id' => $ownerRole->id,
            'name' => "Owner {$slug}",
            'email' => "owner@{$slug}.test",
            'password' => Hash::make('secret123'),
            'account_type' => 'company',
            'is_active' => true,
        ]);

        return [$tenant, $owner];
    }

    public function test_saas_plans_entitlement_enforcement_and_legacy_compatibility(): void
    {
        $superadmin = $this->makeSuperadmin();
        [$legacyTenant, $legacyOwner] = $this->makeTenantWithOwner('legacy-co');
        [$basicTenant, $basicOwner] = $this->makeTenantWithOwner('basic-co');

        // Superadmin visits platform settings -> 3 editable templates auto-seeded
        $this->actingAs($superadmin)
            ->get(route('superadmin.settings'))
            ->assertOk()
            ->assertSee('Basic')
            ->assertSee('Professional')
            ->assertSee('Enterprise');

        $basicPlan = SubscriptionPlan::query()->where('code', 'basic')->firstOrFail();
        $this->assertSame(5000, $basicPlan->price_per_employee);
        $this->assertSame(150000, $basicPlan->minimum_monthly_charge);

        // Superadmin edits Basic price without modifying source code -> version increments
        $this->actingAs($superadmin)
            ->post(route('superadmin.settings.plans.save'), [
                'code' => 'basic',
                'name' => 'Basic',
                'currency' => 'IDR',
                'price_per_employee' => 6000,
                'minimum_monthly_charge' => 180000,
                'default_employee_quota' => 60,
                'module_entitlements' => ['employees', 'attendance', 'leave', 'overtime', 'ess', 'calendar', 'reports_basic'],
            ])
            ->assertRedirect();

        $basicPlan->refresh();
        $this->assertSame(6000, $basicPlan->price_per_employee);
        $this->assertSame(2, $basicPlan->version);

        // Assign Basic plan to basicTenant; legacyTenant stays null (legacy unrestricted compatibility)
        $this->actingAs($superadmin)
            ->patch(route('superadmin.tenants.plan', $basicTenant), [
                'subscription_plan_id' => $basicPlan->id,
                'custom_employee_quota' => 25,
            ])
            ->assertRedirect();

        // Legacy tenant retains payroll & factory access
        $this->actingAs($legacyOwner)->get(route('app.payroll.index'))->assertOk();
        $this->actingAs($legacyOwner)->get(route('factory.instructions'))->assertOk();

        // Basic tenant is blocked server-side (403) from direct URL bypass to Payroll & Factory
        $this->actingAs($basicOwner)->get(route('app.payroll.index'))->assertForbidden();
        $this->actingAs($basicOwner)->get(route('factory.instructions'))->assertForbidden();

        // Tenant admin cannot self-enable unentitled module (payroll)
        $this->actingAs($basicOwner)
            ->patch(route('app.settings.modules'), [
                'modules' => ['employees', 'attendance', 'payroll'],
            ])
            ->assertSessionHasErrors('modules');

        // Tenant admin cannot access Superadmin plan assignment endpoint
        $this->actingAs($basicOwner)
            ->patch(route('superadmin.tenants.plan', $basicTenant), ['subscription_plan_id' => null])
            ->assertForbidden();

        // Dependency validation: enabling projects without tasks is rejected
        $this->actingAs($legacyOwner)
            ->patch(route('app.settings.modules'), [
                'modules' => ['employees', 'projects'],
            ])
            ->assertSessionHasErrors('modules');

        // Disabling projects for legacyTenant blocks direct /projects access (403)
        $this->actingAs($legacyOwner)
            ->patch(route('app.settings.modules'), [
                'modules' => ['employees', 'attendance', 'tasks'],
            ])
            ->assertRedirect();

        $this->actingAs($legacyOwner)->get(route('projects.index'))->assertForbidden();
        $this->assertTrue(EntitlementService::isModuleEnabled($legacyTenant->fresh(), 'tasks'));
        $this->assertFalse(EntitlementService::isModuleEnabled($legacyTenant->fresh(), 'projects'));

        // EmployeeQuotaService evaluates accurately without mutating records
        $quota = EmployeeQuotaService::evaluate($basicTenant->fresh()->load('subscriptionPlan'));
        $this->assertSame(25, $quota['quota_limit']);
        $this->assertSame(1, $quota['active_billable']);
        $this->assertFalse($quota['is_over_quota']);
    }
}
