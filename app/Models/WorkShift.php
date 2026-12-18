<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkShift extends Model
{
    protected $fillable = [
        'tenant_id',
        'name',
        'schedule_type',
        'start_time',
        'end_time',
        'is_overnight',
        'break_minutes',
        'late_tolerance_minutes',
        'early_leave_tolerance_minutes',
        'working_days',
        'overtime_eligible',
        'effective_date',
        'office_location_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_overnight' => 'boolean',
            'break_minutes' => 'integer',
            'late_tolerance_minutes' => 'integer',
            'early_leave_tolerance_minutes' => 'integer',
            'working_days' => 'array',
            'overtime_eligible' => 'boolean',
            'effective_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function officeLocation(): BelongsTo
    {
        return $this->belongsTo(OfficeLocation::class, 'office_location_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
