<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationPreference extends Model
{
    protected $fillable = [
        'tenant_id',
        'user_id',
        'scope',
        'in_app_enabled',
        'email_enabled',
        'digest_mode',
        'quiet_hours_start',
        'quiet_hours_end',
        'timezone',
        'locale',
        'reminder_offset_minutes',
        'category_preferences',
    ];

    protected function casts(): array
    {
        return [
            'in_app_enabled' => 'boolean',
            'email_enabled' => 'boolean',
            'reminder_offset_minutes' => 'integer',
            'category_preferences' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
