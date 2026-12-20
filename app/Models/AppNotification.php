<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AppNotification extends Model
{
    protected $fillable = [
        'tenant_id',
        'user_id',
        'category',
        'priority',
        'event_type',
        'subject_type',
        'subject_id',
        'dedup_key',
        'correlation_id',
        'title',
        'message',
        'action_url',
        'read_at',
        'archived_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'archived_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(NotificationDelivery::class, 'app_notification_id');
    }
}
