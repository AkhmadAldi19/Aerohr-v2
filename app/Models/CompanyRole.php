<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompanyRole extends Model
{
    protected $fillable = [
        'tenant_id',
        'slug',
        'name',
        'description',
        'badge_color',
        'portal_access',
        'default_scope',
        'workspace_type',
        'permissions',
        'is_system',
    ];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'is_system' => 'boolean',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'company_role_id');
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->slug === 'owner') {
            return true;
        }

        return in_array($permission, $this->permissions ?? [], true);
    }
}
