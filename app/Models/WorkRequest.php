<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkRequest extends Model
{
    use BelongsToTenant;

    public const STATUSES = [
        'Submitted',
        'Accepted',
        'In Progress',
        'Need Information',
        'In Review',
        'Revision',
        'Completed',
        'Rejected',
        'Cancelled',
    ];

    public const REASON_REQUIRED_STATUSES = [
        'Rejected',
        'Cancelled',
        'Revision',
        'Need Information',
    ];

    public const CATEGORIES = [
        'Desain & Kreatif',
        'IT & Akun',
        'Finance & Payroll',
        'HR & Absensi',
        'Procurement & Umum',
        'Operasional Umum',
    ];

    protected $fillable = [
        'tenant_id',
        'ticket_code',
        'title',
        'category',
        'purpose',
        'brief',
        'expected_output',
        'priority',
        'due_date',
        'requester_department_id',
        'target_department_id',
        'created_by',
        'owner_id',
        'pic_id',
        'reviewer_id',
        'approved_by',
        'approved_at',
        'collaborator_ids',
        'status',
        'status_reason',
        'visibility',
        'attachment_path',
        'attachment_name',
        'deliverable_path',
        'deliverable_name',
        'deliverable_note',
        'linked_task_id',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'approved_at' => 'datetime',
            'collaborator_ids' => 'array',
        ];
    }

    public function requesterDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'requester_department_id');
    }

    public function targetDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'target_department_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function linkedTask(): BelongsTo
    {
        return $this->belongsTo(ProjectTask::class, 'linked_task_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(WorkRequestComment::class)->oldest();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(WorkRequestActivity::class)->latest();
    }

    public function canBeViewedBy(User $user): bool
    {
        if (! $user->tenant_id || $user->tenant_id !== $this->tenant_id) {
            return false;
        }
        if ($user->roleSlug() === 'owner') {
            return true;
        }

        $involvedIds = array_filter(array_merge(
            [$this->created_by, $this->owner_id, $this->pic_id, $this->reviewer_id],
            array_map('intval', $this->collaborator_ids ?? [])
        ));

        if (in_array($user->id, $involvedIds, true)) {
            return true;
        }

        if ($this->visibility === 'private') {
            return false;
        }

        if ($this->visibility === 'involved') {
            return $user->hasPermission('workspace.manage_division')
                && in_array($user->department_id, [$this->requester_department_id, $this->target_department_id], true);
        }

        // visibility === 'division'
        return in_array($user->department_id, [$this->requester_department_id, $this->target_department_id], true);
    }
}
