<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AutomationExecution extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'reminder_rule_id',
        'scheduled_for',
        'status',
        'recipients_notified',
        'correlation_id',
        'summary',
        'executed_at',
    ];

    protected function casts(): array
    {
        return [
            'recipients_notified' => 'integer',
            'executed_at' => 'datetime',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(ReminderRule::class, 'reminder_rule_id');
    }
}
