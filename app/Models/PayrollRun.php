<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'period',
        'status',
        'is_locked',
        'locked_at',
        'total_gross',
        'total_deductions',
        'total_net',
        'created_by',
        'hr_validated_by',
        'hr_validated_at',
        'hr_validation_note',
        'approved_by',
        'approved_at',
        'paid_at',
        'owner_note',
        'reopen_reason',
        'reopened_by',
        'reopened_at',
        'config_snapshot',
        'cutoff_start_date',
        'cutoff_end_date',
        'payroll_group_id',
        'payroll_frequency',
        'period_code',
        'payment_date',
    ];

    protected function casts(): array
    {
        return [
            'is_locked' => 'boolean',
            'locked_at' => 'datetime',
            'hr_validated_at' => 'datetime',
            'total_gross' => 'integer',
            'total_deductions' => 'integer',
            'total_net' => 'integer',
            'approved_at' => 'datetime',
            'paid_at' => 'datetime',
            'reopened_at' => 'datetime',
            'config_snapshot' => 'array',
            'cutoff_start_date' => 'date',
            'cutoff_end_date' => 'date',
            'payment_date' => 'date',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function hrValidator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hr_validated_by');
    }

    public function reopener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    public function payrollGroup(): BelongsTo
    {
        return $this->belongsTo(PayrollGroup::class, 'payroll_group_id');
    }
}
