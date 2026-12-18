<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveRequest extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'manager_id',
        'type',
        'start_date',
        'end_date',
        'days_count',
        'reason',
        'attachment_path',
        'status',
        'l1_reviewed_by',
        'l1_reviewed_at',
        'l1_note',
        'final_reviewed_by',
        'final_reviewed_at',
        'final_note',
        'workflow_version',
        'workflow_snapshot',
        'is_paid',
        'balance_deducted',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'days_count' => 'integer',
            'l1_reviewed_at' => 'datetime',
            'final_reviewed_at' => 'datetime',
            'workflow_version' => 'integer',
            'workflow_snapshot' => 'array',
            'is_paid' => 'boolean',
            'balance_deducted' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }
}
