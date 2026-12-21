<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PendingAttendanceVerification extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'employee_identity_card_id',
        'attendance_device_id',
        'token_hash',
        'action',
        'method',
        'status',
        'scanned_at',
        'expires_at',
        'completed_at',
        'policy_snapshot',
        'selfie_path',
        'gps_lat',
        'gps_lng',
        'gps_accuracy_m',
        'distance_m',
        'validation_outcome',
        'rejection_reason',
        'attendance_log_id',
    ];

    protected function casts(): array
    {
        return [
            'scanned_at' => 'datetime',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
            'policy_snapshot' => 'array',
            'gps_lat' => 'float',
            'gps_lng' => 'float',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(AttendanceDevice::class, 'attendance_device_id');
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(EmployeeIdentityCard::class, 'employee_identity_card_id');
    }

    public function attendanceLog(): BelongsTo
    {
        return $this->belongsTo(AttendanceLog::class, 'attendance_log_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
