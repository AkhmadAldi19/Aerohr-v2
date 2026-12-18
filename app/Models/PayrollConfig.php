<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollConfig extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'allowance_rate_percent',
        'overtime_divisor_hours',
        'overtime_multiplier',
        'bpjs_rate_percent',
        'tax_rate_percent',
        'tax_threshold',
        'late_penalty_per_day',
        'unpaid_leave_deduction_per_day',
        'cutoff_mode',
        'cutoff_day',
        'payment_day',
        'proration_mode',
        'rounding_unit',
        'effective_date',
        'payslip_footer_note',
        'formula_notes',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'allowance_rate_percent' => 'float',
            'overtime_divisor_hours' => 'integer',
            'overtime_multiplier' => 'float',
            'bpjs_rate_percent' => 'float',
            'tax_rate_percent' => 'float',
            'tax_threshold' => 'integer',
            'late_penalty_per_day' => 'integer',
            'unpaid_leave_deduction_per_day' => 'integer',
            'cutoff_day' => 'integer',
            'payment_day' => 'integer',
            'rounding_unit' => 'integer',
            'effective_date' => 'date',
        ];
    }

    public static function forTenant(int $tenantId): self
    {
        return self::query()->firstOrCreate(
            ['tenant_id' => $tenantId],
            [
                'allowance_rate_percent' => 10.00,
                'overtime_divisor_hours' => 173,
                'overtime_multiplier' => 1.50,
                'bpjs_rate_percent' => 3.00,
                'tax_rate_percent' => 5.00,
                'tax_threshold' => 6000000,
                'late_penalty_per_day' => 0,
                'unpaid_leave_deduction_per_day' => 0,
                'formula_notes' => 'Formula standar perusahaan (dapat disesuaikan per kebijakan internal tenant).',
            ]
        );
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
