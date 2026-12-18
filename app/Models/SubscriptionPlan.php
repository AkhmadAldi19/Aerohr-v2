<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPlan extends Model
{
    protected $fillable = [
        'code',
        'name',
        'description',
        'is_active',
        'currency',
        'price_per_employee',
        'minimum_monthly_charge',
        'default_employee_quota',
        'module_entitlements',
        'feature_entitlements',
        'pricing_metadata',
        'effective_date',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'price_per_employee' => 'integer',
            'minimum_monthly_charge' => 'integer',
            'default_employee_quota' => 'integer',
            'module_entitlements' => 'array',
            'feature_entitlements' => 'array',
            'pricing_metadata' => 'array',
            'effective_date' => 'date',
            'version' => 'integer',
        ];
    }

    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class, 'subscription_plan_id');
    }

    /**
     * Ensure the 3 editable initial commercial plan templates exist (idempotent).
     * Prices are editable initial business assumptions, not immutable constants.
     */
    public static function ensureDefaultTemplates(): void
    {
        $templates = [
            [
                'code' => 'basic',
                'name' => 'Basic',
                'description' => 'Fondasi HRIS inti untuk tim operasional dan perkantoran.',
                'currency' => 'IDR',
                'price_per_employee' => 5000,
                'minimum_monthly_charge' => 150000,
                'default_employee_quota' => 50,
                'module_entitlements' => [
                    'employees', 'attendance', 'leave', 'overtime', 'ess', 'calendar', 'reports_basic',
                ],
                'feature_entitlements' => ['basic_reporting'],
                'pricing_metadata' => ['billing_cycles' => ['monthly', 'annual'], 'supports_addons' => true],
            ],
            [
                'code' => 'professional',
                'name' => 'Professional',
                'description' => 'HRIS lengkap dengan Payroll, Rekrutmen, Kolaborasi Kantor & Branding.',
                'currency' => 'IDR',
                'price_per_employee' => 10000,
                'minimum_monthly_charge' => 300000,
                'default_employee_quota' => 250,
                'module_entitlements' => [
                    'employees', 'attendance', 'leave', 'overtime', 'ess', 'calendar', 'reports_basic',
                    'payroll', 'recruitment', 'onboarding', 'offboarding', 'approvals_configurable',
                    'performance', 'claims', 'tasks', 'projects', 'work_requests', 'division_reporting', 'branding',
                ],
                'feature_entitlements' => ['basic_reporting', 'configurable_approvals', 'company_branding'],
                'pricing_metadata' => ['billing_cycles' => ['monthly', 'annual'], 'supports_addons' => true],
            ],
            [
                'code' => 'enterprise',
                'name' => 'Enterprise',
                'description' => 'Platform HRIS + Operasional Pabrik, Shift Lanjut, K3 & Integrasi Mesin Absensi.',
                'currency' => 'IDR',
                'price_per_employee' => 15000,
                'minimum_monthly_charge' => 500000,
                'default_employee_quota' => 1000,
                'module_entitlements' => [
                    'employees', 'attendance', 'leave', 'overtime', 'ess', 'calendar', 'reports_basic',
                    'payroll', 'recruitment', 'onboarding', 'offboarding', 'approvals_configurable',
                    'performance', 'claims', 'tasks', 'projects', 'work_requests', 'division_reporting', 'branding',
                    'factory_operations', 'advanced_shifts', 'attendance_integration', 'reports_advanced',
                ],
                'feature_entitlements' => ['basic_reporting', 'configurable_approvals', 'company_branding', 'factory_suite', 'advanced_reporting', 'machine_integration'],
                'pricing_metadata' => ['billing_cycles' => ['monthly', 'annual'], 'supports_addons' => true, 'supports_custom_pricing' => true],
            ],
        ];

        foreach ($templates as $tpl) {
            self::query()->firstOrCreate(['code' => $tpl['code']], $tpl);
        }
    }
}
