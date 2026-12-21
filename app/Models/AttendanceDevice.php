<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceDevice extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'office_location_id',
        'device_code',
        'name',
        'location_name',
        'secret_hash',
        'secret_prefix',
        'allowed_methods',
        'allowed_actions',
        'is_active',
        'enrolled_at',
        'last_seen_at',
        'rotated_at',
        'revoked_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'allowed_methods' => 'array',
            'allowed_actions' => 'array',
            'is_active' => 'boolean',
            'enrolled_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'rotated_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function officeLocation(): BelongsTo
    {
        return $this->belongsTo(OfficeLocation::class, 'office_location_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isUsable(): bool
    {
        return $this->is_active && $this->revoked_at === null;
    }
}
