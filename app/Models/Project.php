<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'department_id',
        'code',
        'name',
        'description',
        'project_manager_id',
        'status',
        'start_date',
        'target_end_date',
        'visibility',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'target_end_date' => 'date',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function projectManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'project_manager_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_members')
            ->withPivot('member_role')
            ->withTimestamps();
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class, 'project_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ProjectAsset::class, 'project_id')->latest();
    }

    public function progressPercent(): int
    {
        $total = $this->tasks->count();
        if ($total === 0) {
            return 0;
        }
        $done = $this->tasks->where('status', 'Selesai')->count();

        return (int) round(($done / $total) * 100);
    }

    public function canBeViewedBy(User $user): bool
    {
        if (! $user->tenant_id || $user->tenant_id !== $this->tenant_id) {
            return false;
        }
        if ($user->hasPermission('workspace.view_all') || $this->project_manager_id === $user->id) {
            return true;
        }
        if ($this->members->contains('id', $user->id)) {
            return true;
        }
        if ($this->visibility === 'private') {
            return false;
        }

        return $this->department_id === $user->department_id || $this->visibility === 'cross_division';
    }
}
