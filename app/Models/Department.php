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
    ];

    protected function casts(): array
    {
        return [
            'kpi_score' => 'float',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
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
