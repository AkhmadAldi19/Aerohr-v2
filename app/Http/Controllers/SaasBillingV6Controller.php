<?php

namespace App\Http\Controllers;

use App\Models\BillingAddon;
use App\Models\BillingDiscount;
use App\Models\PricingScenario;
use App\Models\PricingVersion;
use App\Models\SaasInvoice;
use App\Models\SaasPayment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Services\BillableEmployeeService;
use App\Services\PricingEngineService;
use App\Services\PricingSimulationService;
use App\Services\RevenueAnalyticsService;
use App\Services\SaasInvoicePaymentService;
use App\Services\SaasSubscriptionService;
use App\Services\SpreadsheetSecurityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class SaasBillingV6Controller extends Controller
{
    public function superadminOverview(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isSuperadmin(), 403);

        $plans = SubscriptionPlan::query()->orderBy('id')->get();
        $tenants = Tenant::query()->with('subscriptionPlan')->orderBy('name')->get();
        $hasV6 = Schema::hasTable('pricing_versions');

        return view('portals.superadmin.billing.index', [
            'user' => $user,
            'analytics' => RevenueAnalyticsService::overview(),
            'plans' => $plans,
            'tenants' => $tenants,
            'pricingVersions' => $hasV6 ? PricingVersion::query()->with('plan')->latest()->limit(20)->get() : collect(),
            'subscriptions' => Schema::hasTable('tenant_subscriptions') ? TenantSubscription::query()->with(['tenant', 'plan'])->latest()->limit(20)->get() : collect(),
            'invoices' => SaasInvoice::query()->with('tenant')->latest()->limit(20)->get(),
            'payments' => Schema::hasTable('saas_payments') ? SaasPayment::query()->with(['tenant', 'invoice'])->latest()->limit(20)->get() : collect(),
            'discounts' => Schema::hasTable('billing_discounts') ? BillingDiscount::query()->latest()->limit(15)->get() : collect(),
            'addons' => Schema::hasTable('billing_addons') ? BillingAddon::query()->latest()->limit(15)->get() : collect(),
            'hasV6' => $hasV6,
        ]);
    }

    public function simulator(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isSuperadmin(), 403);

        $preset = PricingSimulationService::illustrativeExamplePreset();
        $scenarios = Schema::hasTable('pricing_scenarios')
            ? PricingScenario::query()->where('status', 'active')->latest()->get()
            : collect();

        $activeScenario = null;
        if ($request->filled('scenario_id') && Schema::hasTable('pricing_scenarios')) {
            $activeScenario = PricingScenario::query()->find((int) $request->query('scenario_id'));
        }

        $plansInput = $activeScenario ? (array) $activeScenario->plans_input : $preset['plans'];
        $expensesInput = $activeScenario ? (array) $activeScenario->expenses_input : $preset['expenses'];
        $assumptionsInput = $activeScenario ? (array) $activeScenario->assumptions_input : $preset['assumptions'];
        $projInput = $activeScenario ? (array) ($activeScenario->projection_input ?? $preset['projection']) : $preset['projection'];

        $summary = PricingSimulationService::simulate($plansInput, $expensesInput, $assumptionsInput);
        $projection = PricingSimulationService::projectGrowth($summary, $projInput);

        return view('portals.superadmin.billing.simulator', [
            'user' => $user,
            'plansInput' => $plansInput,
            'expensesInput' => $expensesInput,
            'assumptionsInput' => $assumptionsInput,
            'projInput' => $projInput,
            'summary' => $summary,
            'projection' => $projection,
            'scenarios' => $scenarios,
            'activeScenario' => $activeScenario,
            'livePlans' => SubscriptionPlan::query()->orderBy('id')->get(),
        ]);
    }

    public function saveScenario(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isSuperadmin(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'label' => ['required', Rule::in(['conservative', 'base_case', 'optimistic', 'launch', 'standard', 'enterprise_volume', 'custom'])],
            'plans_json' => ['required', 'string'],
            'expenses_json' => ['required', 'string'],
            'assumptions_json' => ['required', 'string'],
            'projection_months' => ['nullable', Rule::in([12, 24, 36])],
        ]);

        $plans = json_decode($validated['plans_json'], true);
        $expenses = json_decode($validated['expenses_json'], true);
        $assumptions = json_decode($validated['assumptions_json'], true);
        if (! is_array($plans) || ! is_array($expenses) || ! is_array($assumptions)) {
            return back()->withErrors(['plans_json' => 'Format JSON input simulator tidak valid.']);
        }

        $proj = ['months' => (int) ($validated['projection_months'] ?? 12), 'new_companies_per_month' => 2, 'monthly_churn_bps' => 200, 'employee_growth_bps' => 200];
        $summary = PricingSimulationService::simulate($plans, $expenses, $assumptions);

        $scenario = PricingScenario::query()->create([
            'created_by' => $user->id,
            'name' => $validated['name'],
            'label' => $validated['label'],
            'status' => 'active',
            'calculation_version' => PricingSimulationService::CALCULATION_VERSION,
            'plans_input' => $plans,
            'expenses_input' => $expenses,
            'assumptions_input' => $assumptions,
            'projection_input' => $proj,
            'summary_output' => $summary,
        ]);

        return redirect()->route('superadmin.billing.simulator', ['scenario_id' => $scenario->id])
            ->with('success', "Skenario \"{$scenario->name}\" berhasil disimpan (tidak mengubah harga live).");
    }

    public function exportScenario(Request $request, PricingScenario $scenario): Response
    {
        abort_unless($request->user()->isSuperadmin(), 403);
        $summary = (array) ($scenario->summary_output ?? PricingSimulationService::simulate((array) $scenario->plans_input, (array) $scenario->expenses_input, (array) $scenario->assumptions_input));
        $headers = ['Metric', 'Value'];
        $rows = [
            ['Scenario Name', $scenario->name],
            ['Label', $scenario->label],
            ['Companies', $summary['companies'] ?? 0],
            ['Billable Employees', $summary['billable_employees'] ?? 0],
            ['Monthly Recurring Revenue (IDR)', $summary['mrr'] ?? 0],
            ['Gateway Fees (IDR)', $summary['gateway_fees'] ?? 0],
            ['Total Modeled Expenses (IDR)', $summary['total_modeled_expenses'] ?? 0],
            ['Estimated Operating Surplus (IDR)', $summary['estimated_operating_surplus'] ?? 0],
            ['Break-Even Revenue (IDR)', $summary['break_even_revenue'] ?? 'N/A'],
        ];
        $csv = SpreadsheetSecurityService::generateCsv($headers, $rows, [1]);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="aerohr_simulator_scenario_'.$scenario->id.'.csv"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function storePricingDraft(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isSuperadmin(), 403);
        $validated = $request->validate([
            'subscription_plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'pricing_model' => ['required', Rule::in(PricingEngineService::MODELS)],
            'billing_interval' => ['required', Rule::in(array_keys(PricingEngineService::INTERVAL_MONTHS))],
            'price_per_employee' => ['nullable', 'integer', 'min:0'],
            'fixed_price' => ['nullable', 'integer', 'min:0'],
            'base_fee' => ['nullable', 'integer', 'min:0'],
            'minimum_charge' => ['nullable', 'integer', 'min:0'],
            'transition_policy' => ['required', Rule::in(['new_only', 'next_renewal', 'selected_tenants'])],
        ]);

        $plan = SubscriptionPlan::query()->findOrFail($validated['subscription_plan_id']);
        $draft = PricingEngineService::createDraft($user, $plan, $validated);

        return back()->with('success', "Draft harga {$plan->code} v{$draft->version_number} berhasil dibuat (belum dipublikasikan).");
    }

    public function publishPricingVersion(Request $request, PricingVersion $version): RedirectResponse
    {
        abort_if((bool) config('aerohr.demo_mode', false), 403, 'Publikasi harga komersial diblokir saat Mode Demo aktif.');

        PricingEngineService::publishVersion($request->user(), $version);

        return back()->with('success', "Versi harga #{$version->id} berhasil dipublikasikan.");
    }

    public function verifyPayment(Request $request, SaasPayment $payment): RedirectResponse
    {
        $approve = $request->input('decision', 'approve') === 'approve';
        SaasInvoicePaymentService::verifyPayment($request->user(), $payment, $approve, $request->input('reason'));

        return back()->with('success', $approve ? 'Pembayaran berhasil diverifikasi.' : 'Pembayaran ditolak.');
    }

    public function tenantPortal(Request $request): View
    {
        $user = $request->user()->load(['tenant.subscriptionPlan', 'companyRole']);
        $tenant = $user->tenant;
        abort_unless($tenant && $user->account_type === 'company', 403);
        abort_unless($user->roleSlug() === 'owner' || $user->hasPermission('settings.manage'), 403, 'Hanya Owner atau admin billing yang berwenang mengakses Portal Billing.');

        $sub = Schema::hasTable('tenant_subscriptions')
            ? TenantSubscription::query()->with(['plan', 'pricingVersion'])->where('tenant_id', $tenant->id)->latest()->first()
            : null;
        $billable = BillableEmployeeService::snapshot($tenant, $sub);
        $invoices = SaasInvoice::query()->where('tenant_id', $tenant->id)->latest('due_date')->latest('id')->get();

        return view('portals.app.billing.portal', [
            'user' => $user,
            'tenant' => $tenant,
            'subscription' => $sub,
            'billable' => $billable,
            'invoices' => $invoices,
        ]);
    }

    public function submitTenantManualPayment(Request $request, SaasInvoice $invoice): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'provider_reference' => ['required', 'string', 'max:120'],
        ]);

        try {
            SaasInvoicePaymentService::submitManualPayment($request->user(), $invoice, (int) $validated['amount'], $validated['provider_reference']);

            return back()->with('success', 'Bukti transfer tercatat dan menunggu verifikasi Superadmin.');
        } catch (RuntimeException $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        }
    }

    public function handlePaymentWebhook(Request $request, string $provider): JsonResponse
    {
        if ((bool) config('aerohr.demo_mode', false) && ! in_array(strtolower($provider), ['sandbox', 'demo'], true)) {
            return response()->json(['ok' => false, 'message' => 'Payment gateway live diblokir saat Mode Demo aktif.'], 403);
        }

        $secret = (string) config('services.saas_payment.webhook_secret', config('app.key'));
        $sig = (string) $request->header('X-Aero-Payment-Signature', '');

        try {
            $res = SaasInvoicePaymentService::processPaymentWebhook($provider, (string) $request->getContent(), $sig, $secret);
            $code = match ($res['status']) {
                'invalid_signature' => 401,
                'unknown_invoice' => 404,
                'currency_mismatch', 'amount_mismatch' => 422,
                default => 200,
            };

            return response()->json($res, $code);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 400);
        }
    }
}
