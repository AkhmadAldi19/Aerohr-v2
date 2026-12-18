<?php

namespace App\Http\Controllers;

use App\Models\PlatformSetting;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Services\ActivityNotificationService;
use App\Services\EmployeeQuotaService;
use App\Services\EntitlementService;
use App\Support\ModuleRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Superadmin Platform Settings, Webhook Rate-Limit Bounds & SaaS Subscription Plan Management.
 * Strictly isolated from tenant HR operational data, payroll items, and employee documents.
 */
class SuperadminPlatformController extends Controller
{
    public function settings(Request $request): View
    {
        SubscriptionPlan::ensureDefaultTemplates();

        $plans = SubscriptionPlan::query()->orderBy('price_per_employee')->get();
        $tenants = Tenant::query()->with('subscriptionPlan')->orderBy('name')->get();
        $quotas = [];
        foreach ($tenants as $tenant) {
            $quotas[$tenant->id] = EmployeeQuotaService::evaluate($tenant);
        }

        return view('portals.superadmin.settings', [
            'user' => $request->user(),
            'plans' => $plans,
            'tenants' => $tenants,
            'quotas' => $quotas,
            'allModules' => ModuleRegistry::all(),
            'rateBounds' => PlatformSetting::webhookRateBounds(),
        ]);
    }

    public function updatePlatformBounds(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'webhook_rate_min' => ['required', 'integer', 'min:5', 'max:120'],
            'webhook_rate_max' => ['required', 'integer', 'min:30', 'max:3000', 'gte:webhook_rate_min'],
            'webhook_rate_default' => ['required', 'integer', 'gte:webhook_rate_min', 'lte:webhook_rate_max'],
        ]);

        PlatformSetting::setValue(PlatformSetting::KEY_WEBHOOK_RATE_MIN, $validated['webhook_rate_min'], $user->id);
        PlatformSetting::setValue(PlatformSetting::KEY_WEBHOOK_RATE_MAX, $validated['webhook_rate_max'], $user->id);
        PlatformSetting::setValue(PlatformSetting::KEY_WEBHOOK_RATE_DEFAULT, $validated['webhook_rate_default'], $user->id);

        ActivityNotificationService::audit(
            $user,
            'platform.rate_bounds_updated',
            'Attendance Webhook Rate Bounds',
            "Min: {$validated['webhook_rate_min']} | Default: {$validated['webhook_rate_default']} | Max: {$validated['webhook_rate_max']} req/min"
        );

        return back()->with('success', 'Batas rate limit webhook platform berhasil diperbarui.');
    }

    public function savePlan(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'currency' => ['required', Rule::in(['IDR', 'USD', 'SGD'])],
            'price_per_employee' => ['required', 'integer', 'min:0', 'max:10000000'],
            'minimum_monthly_charge' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'default_employee_quota' => ['required', 'integer', 'min:1', 'max:100000'],
            'module_entitlements' => ['required', 'array', 'min:1'],
            'module_entitlements.*' => ['required', 'string', Rule::in(ModuleRegistry::keys())],
            'is_active' => ['nullable', 'boolean'],
            'effective_date' => ['nullable', 'date'],
        ]);

        $modules = array_values(array_unique(array_merge(ModuleRegistry::coreKeys(), $validated['module_entitlements'])));
        $depErrors = ModuleRegistry::validateDependencies($modules);
        if (! empty($depErrors)) {
            return back()->withErrors(['module_entitlements' => implode(' ', $depErrors)]);
        }

        $existing = SubscriptionPlan::query()->where('code', $validated['code'])->first();
        $plan = SubscriptionPlan::query()->updateOrCreate(
            ['code' => $validated['code']],
            [
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'currency' => $validated['currency'],
                'price_per_employee' => $validated['price_per_employee'],
                'minimum_monthly_charge' => $validated['minimum_monthly_charge'],
                'default_employee_quota' => $validated['default_employee_quota'],
                'module_entitlements' => $modules,
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
                'effective_date' => $validated['effective_date'] ?? now()->toDateString(),
                'version' => ((int) ($existing?->version ?? 0)) + 1,
            ]
        );

        foreach ($plan->tenants()->pluck('id') as $tenantId) {
            EntitlementService::clearCache((int) $tenantId);
        }

        ActivityNotificationService::audit(
            $user,
            'platform.plan_saved',
            "{$plan->name} ({$plan->code})",
            "v{$plan->version} | {$plan->currency} {$plan->price_per_employee}/emp | Min {$plan->minimum_monthly_charge}",
            'SubscriptionPlan',
            $plan->id
        );

        return back()->with('success', "Paket langganan \"{$plan->name}\" berhasil disimpan (v{$plan->version}).");
    }

    public function assignTenantPlan(Request $request, Tenant $tenant): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'subscription_plan_id' => ['nullable', 'integer', 'exists:subscription_plans,id'],
            'custom_employee_quota' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);

        $plan = ! empty($validated['subscription_plan_id'])
            ? SubscriptionPlan::query()->find($validated['subscription_plan_id'])
            : null;

        $tenant->update([
            'subscription_plan_id' => $plan?->id,
            'plan_slug' => $plan?->code ?? $tenant->plan_slug,
            'custom_employee_quota' => $validated['custom_employee_quota'] ?? null,
        ]);

        EntitlementService::clearCache($tenant->id);

        ActivityNotificationService::audit(
            $user,
            'platform.tenant_plan_assigned',
            $tenant->name,
            'Plan: '.($plan?->code ?? 'legacy_unrestricted').' | CustomQuota: '.($validated['custom_employee_quota'] ?? 'plan_default'),
            'Tenant',
            $tenant->id
        );

        return back()->with('success', "Assignment paket untuk \"{$tenant->name}\" berhasil diperbarui.");
    }
}
