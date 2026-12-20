<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReminderRule extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'created_by',
        'payroll_group_id',
        'name',
        'category',
        'priority',
        'recurrence_type',
        'anchor_date',
        'end_date',
        'run_time',
        'timezone',
        'day_of_week',
        'day_of_month',
        'semi_monthly_second_day',
        'short_month_policy',
        'weekend_adjustment',
        'holiday_adjustment',
        'misfire_policy',
        'action_type',
        'target_permission',
        'title_template',
        'message_template',
        'action_route',
        'is_active',
        'next_run_at',
        'last_run_at',
    ];

    protected function casts(): array
    {
        return [
            'anchor_date' => 'date',
            'end_date' => 'date',
            'day_of_week' => 'integer',
            'day_of_month' => 'integer',
            'semi_monthly_second_day' => 'integer',
            'is_active' => 'boolean',
            'next_run_at' => 'datetime',
            'last_run_at' => 'datetime',
        ];
    }

    public function payrollGroup(): BelongsTo
    {
        return $this->belongsTo(PayrollGroup::class, 'payroll_group_id');
    }

    public function executions(): HasMany
    {
        return $this->hasMany(AutomationExecution::class, 'reminder_rule_id');
    }
}
