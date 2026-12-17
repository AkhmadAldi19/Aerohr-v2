<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FactoryShiftLog extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'factory_shift_plan_id', 'operator_id', 'actual_output',
        'reject_output', 'quality_status', 'downtime_minutes', 'downtime_reason', 'operator_notes',
        'checklist_items', 'issue_category', 'issue_description',
        'issue_photo_path', 'issue_photo_name', 'issue_status',
        'reviewed_by', 'supervisor_review_note', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'actual_output' => 'integer',
            'reject_output' => 'integer',
            'downtime_minutes' => 'integer',
            'checklist_items' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(FactoryShiftPlan::class, 'factory_shift_plan_id');
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
