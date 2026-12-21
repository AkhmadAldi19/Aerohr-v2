<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceLog extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'work_shift_id',
        'office_location_id',
        'attendance_date',
        'clock_in_at',
        'clock_out_at',
        'mood',
        'status',
        'lat',
        'lng',
        'selfie_path',
        'distance_meters',
        'notes',
        'attendance_method',
        'attendance_device_id',
        'scanned_at',
        'verification_completed_at',
        'verification_status',
        'gps_accuracy_m',
        'pending_verification_id',
    ];

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
            'clock_in_at' => 'datetime',
            'clock_out_at' => 'datetime',
            'scanned_at' => 'datetime',
            'verification_completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(WorkShift::class, 'work_shift_id');
    }
}
