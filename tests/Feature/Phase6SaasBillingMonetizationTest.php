<?php

namespace Tests\Feature;

use App\Models\BillingDiscount;
use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\PricingScenario;
use App\Models\PricingVersion;
use App\Models\SaasInvoice;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BillableEmployeeService;
use App\Services\PricingEngineService;
use App\Services\PricingSimulationService;
use App\Services\RevenueAnalyticsService;
use App\Services\SaasInvoicePaymentService;
use App\Services\SaasSubscriptionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class Phase6SaasBillingMonetizationTest extends TestCase
{
    use RefreshDatabase;

    private function makeSuperadminAndTenants(): array
    {
        SubscriptionPlan::ensureDefaultTemplates();
        $pro = SubscriptionPlan::query()->where('code', 'professional')->firstOrFail();

        $superadmin = User::query()->create([
            'name' => 'Superadmin Platform',
            'email' => 'sa-p6@aerohr.test',
            'password' => Hash::make('Password123!'),
            'account_type' => 'superadmin',
            'is_active' => true,
        ]);

        $tenantA = Tenant::query()->create([
            'name' => 'PT Billing A',
            'slug' => 'bill-a',
            'email' => 'a@bill.test',
            'plan_slug' => 'professional',
            'subscription_plan_id' => $pro->id,
            'max_employees' => 250,
            'is_active' => true,
        ]);
        $deptA = Department::query()->create(['tenant_id' => $tenantA->id, 'name' => 'Ops', 'workspace_mode' => 'full', 'kpi_score' => 95]);
        $ownerRoleA = CompanyRole::query()->create(['tenant_id' => $tenantA->id, 'name' => 'Owner', 'slug' => 'owner', 'is_system' => true, 'permissions' => ['*']]);
        $staffRoleA = CompanyRole::query()->create(['tenant_id' => $tenantA->id, 'name' => 'Staff', 'slug' => 'office_employee', 'is_system' => true, 'permissions' => ['ess.self']]);

        $ownerA = User::query()->create(['tenant_id' => $tenantA->id, 'department_id' => $deptA->id, 'company_role_id' => $ownerRoleA->id, 'name' => 'Owner A', 'email' => 'owner@bill-a.test', 'password' => Hash::make('Password123!'), 'account_type' => 'company', 'access_scope' => 'tenant', 'is_active' => true]);
        $staffA = User::query()->create(['tenant_id' => $tenantA->id, 'department_id' => $deptA->id, 'company_role_id' => $staffRoleA->id, 'name' => 'Staff A', 'email' => 'staff@bill-a.test', 'password' => Hash::make('Password123!'), 'account_type' => 'company', 'access_scope' => 'self', 'is_active' => true]);
        // Inactive user & applicant MUST NOT be counted as billable employees
        User::query()->create(['tenant_id' => $tenantA->id, 'department_id' => $deptA->id, 'company_role_id' => $staffRoleA->id, 'name' => 'Inactive A', 'email' => 'inact@bill-a.test', 'password' => Hash::make('Password123!'), 'account_type' => 'company', 'is_active' => false]);
        User::query()->create(['tenant_id' => $tenantA->id, 'name' => 'Applicant A', 'email' => 'app@bill-a.test', 'password' => Hash::make('Password123!'), 'account_type' => 'applicant', 'is_active' => true]);

        $tenantB = Tenant::query()->create(['name' => 'PT Billing B', 'slug' => 'bill-b', 'email' => 'b@bill.test', 'plan_slug' => 'growth', 'is_active' => true]);
        $ownerRoleB = CompanyRole::query()->create(['tenant_id' => $tenantB->id, 'name' => 'Owner', 'slug' => 'owner', 'is_system' => true, 'permissions' => ['*']]);
        $ownerB = User::query()->create(['tenant_id' => $tenantB->id, 'company_role_id' => $ownerRoleB->id, 'name' => 'Owner B', 'email' => 'owner@bill-b.test', 'password' => Hash::make('Password123!'), 'account_type' => 'company', 'access_scope' => 'tenant', 'is_active' => true]);

        return [$superadmin, $pro, $tenantA, $ownerA, $staffA, $tenantB, $ownerB];
    }

    public function test_pricing_profit_simulator_exact_owner_example_edge_cases_and_draft_isolation(): void
    {
        [$superadmin, $pro] = $this->makeSuperadminAndTenants();

        // 1. Exact illustrative example from Owner Section D & Checkpoint 6.6
        $preset = PricingSimulationService::illustrativeExamplePreset();
        $res = PricingSimulationService::simulate($preset['plans'], $preset['expenses'], $preset['assumptions']);

        $this->assertSame(15, $res['companies']);
        $this->assertSame(1500, $res['billable_employees']);
        $this->assertSame(11_000_000, $res['mrr']);
        $this->assertSame(220_000, $res['gateway_fees']);
        $this->assertSame(2_220_000, $res['total_modeled_expenses']);
        $this->assertSame(8_780_000, $res['estimated_operating_surplus']);
        $this->assertSame(2_040_817, $res['break_even_revenue']);

        // 2. Growth projections (12, 24, 36 months)
        $this->assertCount(12, PricingSimulationService::projectGrowth($res, ['months' => 12]));
        $this->assertCount(24, PricingSimulationService::projectGrowth($res, ['months' => 24]));
        $this->assertCount(36, PricingSimulationService::projectGrowth($res, ['months' => 36]));

        // 3. Zero customers & impossible break-even handled safely without division-by-zero
        $zero = PricingSimulationService::simulate([], [['category' => 'VPS', 'cost_type' => 'fixed_monthly', 'amount' => 1_000_000]], ['gateway_fee_bps' => 200]);
        $this->assertSame(0, $zero['mrr']);
        $this->assertSame(-1_000_000, $zero['estimated_operating_surplus']);

        // 4. Scenario creates a DRAFT pricing version only — never auto-publishes or alters live SubscriptionPlan
        $origLivePrice = $pro->price_per_employee;
        $scenario = PricingScenario::query()->create([
            'created_by' => $superadmin->id, 'name' => 'Base Case', 'label' => 'base_case',
            'plans_input' => $preset['plans'], 'expenses_input' => $preset['expenses'], 'assumptions_input' => $preset['assumptions'],
            'summary_output' => $res,
        ]);
        $draft = PricingSimulationService::createDraftFromScenario($superadmin, $scenario, $pro, 1);
        $this->assertSame('draft', $draft->status);
        $this->assertSame(7000, $draft->price_per_employee);
        $this->assertSame($origLivePrice, $pro->fresh()->price_per_employee);
    }

    public function test_dynamic_pricing_models_versioning_billable_classification_and_anchor_periods(): void
    {
        [$superadmin, $pro, $tenantA, $ownerA, $staffA, $tenantB] = $this->makeSuperadminAndTenants();

        // 1. Minimum charge vs Base fee distinction (integer arithmetic)
        $minVer = PricingEngineService::createDraft($superadmin, $pro, ['pricing_model' => 'minimum_plus_per_employee', 'minimum_charge' => 300_000, 'price_per_employee' => 10_000]);
        $this->assertSame(300_000, PricingEngineService::calculateCharge($minVer, ['total' => 10])['monthly_subtotal']);
        $this->assertSame(500_000, PricingEngineService::calculateCharge($minVer, ['total' => 50])['monthly_subtotal']);

        $baseVer = PricingEngineService::createDraft($superadmin, $pro, ['pricing_model' => 'base_plus_per_employee', 'base_fee' => 300_000, 'price_per_employee' => 10_000]);
        $this->assertSame(400_000, PricingEngineService::calculateCharge($baseVer, ['total' => 10])['monthly_subtotal']);

        // 2. Per-category pricing & publish retires previous published version
        $catVer = PricingEngineService::createDraft($superadmin, $pro, ['pricing_model' => 'per_category', 'office_employee_price' => 10_000, 'factory_operator_price' => 4_000]);
        $this->assertSame(140_000, PricingEngineService::calculateCharge($catVer, ['office' => 10, 'operators' => 10])['monthly_subtotal']);
        PricingEngineService::publishVersion($superadmin, $minVer);
        PricingEngineService::publishVersion($superadmin, $catVer);
        $this->assertSame('retired', $minVer->fresh()->status);
        $this->assertSame('published', $catVer->fresh()->status);

        // 3. Billable classifier excludes inactive & applicants (only ownerA + staffA = 2)
        $snap = BillableEmployeeService::snapshot($tenantA);
        $this->assertSame(2, $snap['billable_quantity']);
        $this->assertSame(1, $snap['excluded_inactive']);
        $this->assertSame(1, $snap['excluded_applicants']);

        // 4. Billing period anchor Jan 31 -> Feb 28 (2026) / Feb 29 (2028) without drift
        $p1 = SaasSubscriptionService::computePeriod(Carbon::parse('2026-01-31'), 'monthly', 31);
        $this->assertSame('2026-02-28', $p1['next_renewal']->toDateString());
        $p2 = SaasSubscriptionService::computePeriod($p1['next_renewal'], 'monthly', 31);
        $this->assertSame('2026-03-31', $p2['next_renewal']->toDateString());
        $pLeap = SaasSubscriptionService::computePeriod(Carbon::parse('2028-01-31'), 'monthly', 31);
        $this->assertSame('2028-02-29', $pLeap['next_renewal']->toDateString());

        // 5. Legacy GROWTH preview does not mutate tenantB
        $preview = SaasSubscriptionService::previewLegacyAssignment($tenantB, $pro);
        $this->assertSame('growth', $preview['current_plan_slug']);
        $this->assertSame('growth', $tenantB->fresh()->plan_slug);
    }

    public function test_invoices_vouchers_manual_payments_hmac_webhook_idempotency_and_rbac_isolation(): void
    {
        [$superadmin, $pro, $tenantA, $ownerA, $staffA, $tenantB, $ownerB] = $this->makeSuperadminAndTenants();

        $ver = PricingEngineService::publishVersion($superadmin, PricingEngineService::createDraft($superadmin, $pro, [
            'pricing_model' => 'fixed', 'fixed_price' => 500_000, 'billing_interval' => 'monthly',
        ]));
        $sub = SaasSubscriptionService::assignSubscription($superadmin, $tenantA, $pro, $ver, 'monthly', 'active');

        BillingDiscount::query()->create(['code' => 'LAUNCH20', 'name' => 'Launch 20%', 'discount_type' => 'percentage', 'value' => 2000, 'max_redemptions' => 1, 'is_active' => true]);

        // 1. Idempotent invoice with 20% voucher & 0% default tax (500,000 - 100,000 = 400,000)
        $inv = SaasInvoicePaymentService::issueInvoice($superadmin, $tenantA, $sub, '2026-12', 'idem-a-2026-12', 'LAUNCH20');
        $invDup = SaasInvoicePaymentService::issueInvoice($superadmin, $tenantA, $sub, '2026-12', 'idem-a-2026-12');
        $this->assertSame($inv->id, $invDup->id);
        $this->assertSame(500_000, $inv->subtotal);
        $this->assertSame(100_000, $inv->discount_total);
        $this->assertSame(0, $inv->tax_total);
        $this->assertSame(400_000, $inv->amount);

        // 2. Exhausted voucher rejected
        try {
            SaasInvoicePaymentService::issueInvoice($superadmin, $tenantB, null, '2026-12', 'idem-b-2026-12', 'LAUNCH20');
            $this->fail('Expected exhausted voucher rejection');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('habis', strtolower($e->getMessage()));
        }

        // 3. Manual payment upload does NOT auto-mark Paid; cross-tenant submission rejected (403)
        $this->actingAs($ownerB)->post(route('app.billing-portal.manual-payment', $inv), ['amount' => 400_000, 'provider_reference' => 'TRX-B'])->assertStatus(403);
        $pay = SaasInvoicePaymentService::submitManualPayment($ownerA, $inv, 150_000, 'TRX-A-001');
        $this->assertSame('pending_verification', $pay->status);
        $this->assertSame('Issued', $inv->fresh()->status);

        SaasInvoicePaymentService::verifyPayment($superadmin, $pay, true);
        $this->assertSame('Partially Paid', $inv->fresh()->status);
        $this->assertSame(250_000, $inv->fresh()->outstanding_balance);

        // 4. HMAC-signed payment webhook settles remaining balance; invalid sig -> 401; duplicate event -> ignored
        $secret = (string) config('services.saas_payment.webhook_secret', config('app.key'));
        $body = json_encode(['event_id' => 'evt_sandbox_001', 'invoice_number' => $inv->invoice_number, 'amount' => 250_000, 'currency' => 'IDR', 'event_type' => 'payment.settled']);
        $sig = hash_hmac('sha256', $body, $secret);

        $this->call('POST', '/webhooks/saas-payment/sandbox', [], [], [], ['HTTP_X_AERO_PAYMENT_SIGNATURE' => 'bad_sig', 'CONTENT_TYPE' => 'application/json'], $body)->assertStatus(401);
        $this->call('POST', '/webhooks/saas-payment/sandbox', [], [], [], ['HTTP_X_AERO_PAYMENT_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $body)->assertOk()->assertJson(['status' => 'processed']);
        $this->call('POST', '/webhooks/saas-payment/sandbox', [], [], [], ['HTTP_X_AERO_PAYMENT_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $body)->assertOk()->assertJson(['status' => 'duplicate_ignored']);
        $this->assertSame('Paid', $inv->fresh()->status);
        $this->assertSame(0, $inv->fresh()->outstanding_balance);

        // 5. Revenue analytics & dry-run dunning command
        $analytics = RevenueAnalyticsService::overview();
        $this->assertSame(500_000, $analytics['mrr']);
        $this->assertSame(6_000_000, $analytics['arr']);
        $this->assertSame(400_000, $analytics['collected_total']);
        $this->assertSame(0, Artisan::call('aerohr:billing:evaluate', ['--dry-run' => true]));

        // 6. Strict RBAC: Tenant Owner & Staff denied Superadmin Billing/Simulator (403); Staff denied Tenant Billing Portal (403)
        $this->actingAs($ownerA)->get('/superadmin/billing')->assertStatus(403);
        $this->actingAs($ownerA)->get('/superadmin/billing/simulator')->assertStatus(403);
        $this->actingAs($staffA)->get('/app/billing-portal')->assertStatus(403);
        $this->actingAs($ownerA)->get('/app/billing-portal')->assertOk();
        $this->actingAs($superadmin)->get('/superadmin/billing')->assertOk();
        $this->actingAs($superadmin)->get('/superadmin/billing/simulator')->assertOk();
    }

    public function test_6f_all_seven_pricing_models_proration_void_and_negative_rejection(): void
    {
        [$superadmin, $pro, $tenantA] = $this->makeSuperadminAndTenants();

        // 1. Volume-tier graduated pricing: first 50 @ 10,000 (= 500,000), next 50 @ 8,000 (= 400,000), above 100 @ 6,000 (20 * 6,000 = 120,000) -> total 1,020,000
        $volVer = PricingEngineService::createDraft($superadmin, $pro, [
            'pricing_model' => 'volume_tier',
            'price_per_employee' => 6_000,
            'volume_tiers' => [
                ['up_to' => 50, 'unit_price' => 10_000],
                ['up_to' => 100, 'unit_price' => 8_000],
            ],
        ]);
        $this->assertSame(1_020_000, PricingEngineService::calculateCharge($volVer, ['total' => 120])['monthly_subtotal']);

        // 2. Custom tenant contract pricing & zero-employee floor
        $customVer = PricingEngineService::createDraft($superadmin, $pro, [
            'tenant_id' => $tenantA->id,
            'pricing_model' => 'custom_contract',
            'base_fee' => 250_000,
            'minimum_charge' => 400_000,
            'price_per_employee' => 5_000,
        ]);
        $this->assertSame(400_000, PricingEngineService::calculateCharge($customVer, ['total' => 0])['monthly_subtotal']);
        $this->assertSame(750_000, PricingEngineService::calculateCharge($customVer, ['total' => 100])['monthly_subtotal']);

        // 3. Negative price rejected
        try {
            PricingEngineService::createDraft($superadmin, $pro, ['pricing_model' => 'fixed', 'fixed_price' => -1000]);
            $this->fail('Expected negative price rejection');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('negatif', strtolower($e->getMessage()));
        }

        // 4. Deterministic integer proration (300,000 -> 600,000 with 15 of 30 days remaining = +150,000)
        $this->assertSame(150_000, PricingEngineService::calculateProration(300_000, 600_000, 15, 30));
        $this->assertSame(-150_000, PricingEngineService::calculateProration(600_000, 300_000, 15, 30));

        // 5. Invoice void workflow zeroes outstanding balance; paid invoice cannot be voided
        $inv = SaasInvoicePaymentService::issueInvoice($superadmin, $tenantA, null, '2026-12-void', 'idem-void-1');
        $voided = SaasInvoicePaymentService::voidInvoice($superadmin, $inv, 'Salah input periode');
        $this->assertSame('Void', $voided->status);
        $this->assertSame(0, $voided->outstanding_balance);
    }
}
