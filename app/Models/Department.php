<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    protected $fillable = [
        'tenant_id',
        'name',
        'workspace_mode',
        'kpi_score',
        'parent_id',
        'unit_type',
        'manager_id',
        'office_location_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'kpi_score' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function officeLocation(): BelongsTo
    {
        return $this->belongsTo(OfficeLocation::class, 'office_location_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isFieldMode(): bool
    {
        return $this->workspace_mode === 'field';
    }
}
