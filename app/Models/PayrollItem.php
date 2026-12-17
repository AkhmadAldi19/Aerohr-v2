<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollItem extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'payroll_run_id',
        'user_id',
        'base_salary',
        'allowance',
        'attendance_days',
        'late_days',
        'leave_days',
        'overtime_hours',
        'overtime_pay',
        'reimbursement_pay',
        'bonus_pay',
        'bpjs_deduction',
        'tax_deduction',
        'other_deduction',
        'adjustment_reason',
        'net_salary',
        'payment_status',
        'transfer_status',
        'transfer_reference',
        'transfer_failure_reason',
        'transferred_at',
    ];

    protected function casts(): array
    {
        return [
            'base_salary' => 'integer',
            'allowance' => 'integer',
            'attendance_days' => 'integer',
            'late_days' => 'integer',
            'leave_days' => 'integer',
            'overtime_hours' => 'float',
            'overtime_pay' => 'integer',
            'reimbursement_pay' => 'integer',
            'bonus_pay' => 'integer',
            'bpjs_deduction' => 'integer',
            'tax_deduction' => 'integer',
            'other_deduction' => 'integer',
            'net_salary' => 'integer',
            'transferred_at' => 'datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
