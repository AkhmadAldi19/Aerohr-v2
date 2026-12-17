<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeDocument extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'user_id', 'uploaded_by', 'title', 'category',
        'file_path', 'original_name', 'expires_at', 'is_sensitive', 'notes',
    ];

    protected function casts(): array
    {
        return ['expires_at' => 'date', 'is_sensitive' => 'boolean'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function canBeAccessedBy(User $actor): bool
    {
        if (! $actor->tenant_id || $actor->tenant_id !== $this->tenant_id) {
            return false;
        }
        if ($actor->id === $this->user_id || $actor->hasPermission('documents.view_sensitive')) {
            return true;
        }
        // Sensitive HR documents are strictly denied to HR Staff, Finance, and other roles without documents.view_sensitive
        if ($this->is_sensitive) {
            return false;
        }

        return $actor->hasAnyPermission(['employees.manage', 'employees.create_edit']);
    }
}
