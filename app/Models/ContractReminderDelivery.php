<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractReminderDelivery extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'dedup_hash',
        'event_type',
        'subject_type',
        'subject_id',
        'effective_date',
        'offset_days',
        'recipient_user_id',
        'app_notification_id',
        'channel',
        'status',
        'triggered_by',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'effective_date' => 'date',
            'offset_days' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }

    public function notification(): BelongsTo
    {
        return $this->belongsTo(AppNotification::class, 'app_notification_id');
    }
}
