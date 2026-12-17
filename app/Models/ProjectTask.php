<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectTask extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'department_id',
        'project_id',
        'work_request_id',
        'created_by',
        'assigned_to',
        'reviewer_id',
        'title',
        'project_group',
        'task_kind',
        'is_milestone',
        'depends_on_task_id',
        'description',
        'status',
        'review_status',
        'review_note',
        'priority',
        'start_date',
        'due_date',
        'last_reminded_at',
        'escalated_at',
        'escalated_to',
        'escalation_reason',
        'recurrence_rule',
        'visibility',
        'linked_entity_type',
        'linked_entity_id',
        'linked_entity_label',
        'checklist',
        'attachment_path',
        'attachment_name',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'due_date' => 'date',
            'last_reminded_at' => 'datetime',
            'escalated_at' => 'datetime',
            'checklist' => 'array',
            'is_milestone' => 'boolean',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function workRequest(): BelongsTo
    {
        return $this->belongsTo(WorkRequest::class);
    }

    public function escalatedToUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'escalated_to');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(TaskActivityLog::class, 'project_task_id')->latest();
    }

    public function dependsOn(): BelongsTo
    {
        return $this->belongsTo(self::class, 'depends_on_task_id');
    }

    public function isBlockedByDependency(): bool
    {
        return $this->depends_on_task_id !== null
            && $this->dependsOn !== null
            && $this->dependsOn->status !== 'Selesai';
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ProjectTaskComment::class, 'project_task_id')->oldest();
    }

    public function assets(): HasMany
    {
        return $this->hasMany(ProjectAsset::class, 'project_task_id')->latest();
    }

    public function isOverdue(): bool
    {
        return $this->due_date !== null
            && $this->due_date->isPast()
            && ! $this->due_date->isToday()
            && $this->status !== 'Selesai';
    }

    public function progressPercent(): int
    {
        $items = collect($this->checklist ?? []);
        if ($items->isNotEmpty()) {
            return (int) round(($items->where('done', true)->count() / $items->count()) * 100);
        }

        return match ($this->status) {
            'Selesai' => 100,
            'Review' => 80,
            'Dikerjakan' => 45,
            default => 10,
        };
    }
}
