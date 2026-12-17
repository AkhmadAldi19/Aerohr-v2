<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FactoryShiftPlan extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'department_id', 'office_location_id', 'work_shift_id',
        'supervisor_id', 'plan_date', 'line_area', 'assigned_operator_ids',
        'sop_title', 'work_instructions', 'material_machine_notes', 'safety_notes',
        'target_output', 'output_unit', 'status',
    ];

    protected function casts(): array
    {
        return [
            'plan_date' => 'date',
            'assigned_operator_ids' => 'array',
            'target_output' => 'integer',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(OfficeLocation::class, 'office_location_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(WorkShift::class, 'work_shift_id');
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(FactoryShiftLog::class)->latest();
    }
}
