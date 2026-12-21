<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class AttendanceMethodPolicy extends Model
{
    use BelongsToTenant;

    public const ALL_METHODS = [
        'personal_selfie',
        'personal_selfie_gps',
        'qr_card_only',
        'qr_kiosk_selfie',
        'two_step_qr_selfie',
        'two_step_qr_selfie_gps',
        'attendance_machine',
        'manual_authorized',
    ];

    /**
     * Strength ranking prevents lower-level overrides from weakening a stronger required method.
     *
     * @var array<string, int>
     */
    public const METHOD_STRENGTH = [
        'manual_authorized' => 10,
        'qr_card_only' => 20,
        'personal_selfie' => 30,
        'qr_kiosk_selfie' => 40,
        'two_step_qr_selfie' => 45,
        'personal_selfie_gps' => 50,
        'attendance_machine' => 55,
        'two_step_qr_selfie_gps' => 60,
    ];

    protected $fillable = [
        'tenant_id',
        'scope_type',
        'scope_id',
        'scope_value',
        'enabled_methods',
        'required_method',
        'geofence_radius_m',
        'max_gps_accuracy_m',
        'verification_timeout_min',
        'grace_period_min',
        'effective_timestamp_policy',
        'allow_fallback',
        'fallback_method',
        'public_qr_disclosure',
        'id_card_branding',
        'is_active',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'enabled_methods' => 'array',
            'allow_fallback' => 'boolean',
            'public_qr_disclosure' => 'array',
            'id_card_branding' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
