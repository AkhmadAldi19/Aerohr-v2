<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollGroupAssignment extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'payroll_group_id',
        'user_id',
        'effective_start_date',
        'effective_end_date',
        'is_primary',
        'assigned_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'effective_start_date' => 'date',
            'effective_end_date' => 'date',
            'is_primary' => 'boolean',
        ];
    }

    public function payrollGroup(): BelongsTo
    {
        return $this->belongsTo(PayrollGroup::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
