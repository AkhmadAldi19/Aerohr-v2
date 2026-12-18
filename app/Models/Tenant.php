<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'email',
        'industry_type',
        'plan_slug',
        'max_employees',
        'is_active',
        'legal_name',
        'registration_number',
        'tax_id',
        'company_size',
        'address',
        'phone',
        'website',
        'description',
        'timezone',
        'default_locale',
        'currency',
        'date_format',
        'time_format',
        'logo_path',
        'display_name',
        'brand_primary_color',
        'brand_accent_color',
        'document_header_note',
        'attendance_policy',
        'enabled_modules',
        'subscription_plan_id',
        'custom_employee_quota',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'max_employees' => 'integer',
            'attendance_policy' => 'array',
            'enabled_modules' => 'array',
            'custom_employee_quota' => 'integer',
        ];
    }

    public function subscriptionPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function roles(): HasMany
    {
        return $this->hasMany(CompanyRole::class);
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
