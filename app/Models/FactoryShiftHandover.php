<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FactoryShiftHandover extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'department_id', 'office_location_id', 'from_shift_id',
        'to_shift_id', 'handover_date', 'created_by', 'received_by',
        'completed_summary', 'pending_tasks', 'unresolved_issues',
        'machine_condition', 'quality_issues', 'safety_issues',
        'operator_notes', 'supervisor_notes',
        'status', 'received_at',
    ];

    protected function casts(): array
    {
        return [
            'handover_date' => 'date',
            'received_at' => 'datetime',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function fromShift(): BelongsTo
    {
        return $this->belongsTo(WorkShift::class, 'from_shift_id');
    }

    public function toShift(): BelongsTo
    {
        return $this->belongsTo(WorkShift::class, 'to_shift_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
