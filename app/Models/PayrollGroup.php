<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollGroup extends Model
{
    use BelongsToTenant;

    public const FREQUENCIES = ['weekly', 'biweekly', 'semi_monthly', 'monthly'];
    public const SALARY_BASES = ['monthly', 'daily', 'hourly'];
    public const CUTOFF_MODES = ['calendar_month', 'cutoff_day'];

    protected $fillable = [
        'tenant_id',
        'code',
        'name',
        'description',
        'is_active',
        'is_default',
        'payroll_frequency',
        'salary_basis_policy',
        'cycle_anchor_date',
        'cutoff_mode',
        'cutoff_day',
        'semi_monthly_split_day',
        'payment_schedule_type',
        'payment_day_value',
        'payment_weekday',
        'weekend_adjustment',
        'holiday_adjustment',
        'office_location_id',
        'proration_mode',
        'rounding_unit',
        'effective_date',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'cycle_anchor_date' => 'date',
            'cutoff_day' => 'integer',
            'semi_monthly_split_day' => 'integer',
            'payment_day_value' => 'integer',
            'payment_weekday' => 'integer',
            'rounding_unit' => 'integer',
            'effective_date' => 'date',
            'version' => 'integer',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(PayrollGroupAssignment::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(PayrollRun::class);
    }

    public static function defaultForTenant(int $tenantId): self
    {
        return self::query()->firstOrCreate(
            ['tenant_id' => $tenantId, 'code' => 'default-monthly'],
            [
                'name' => 'Default Monthly Payroll',
                'description' => 'Grup payroll bulanan default.',
                'is_active' => true,
                'is_default' => true,
                'payroll_frequency' => 'monthly',
                'salary_basis_policy' => 'monthly',
                'cutoff_mode' => 'calendar_month',
                'cutoff_day' => 31,
                'semi_monthly_split_day' => 15,
                'payment_schedule_type' => 'fixed_day',
                'payment_day_value' => 28,
                'weekend_adjustment' => 'previous_working_day',
                'holiday_adjustment' => 'previous_working_day',
                'proration_mode' => 'calendar_days',
                'rounding_unit' => 100,
                'version' => 1,
            ]
        );
    }
}
