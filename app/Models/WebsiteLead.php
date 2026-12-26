<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteLead extends Model
{
    public const STATUS_NEW = 'new';
    public const STATUS_CONTACTED = 'contacted';
    public const STATUS_DEMO_SCHEDULED = 'demo_scheduled';
    public const STATUS_FOLLOW_UP = 'follow_up';
    public const STATUS_CONVERTED = 'converted';
    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [
        self::STATUS_NEW => 'Baru',
        self::STATUS_CONTACTED => 'Dihubungi',
        self::STATUS_DEMO_SCHEDULED => 'Demo Terjadwal',
        self::STATUS_FOLLOW_UP => 'Follow-up',
        self::STATUS_CONVERTED => 'Terkonversi',
        self::STATUS_CLOSED => 'Ditutup',
    ];

    protected $fillable = [
        'reference_code',
        'contact_name',
        'company_name',
        'business_email',
        'phone',
        'industry',
        'employee_count',
        'package_interest',
        'message',
        'privacy_acknowledged',
        'status',
        'internal_notes',
        'dedup_hash',
        'dedup_bucket',
        'source_page',
        'ip_hash',
        'assigned_to',
        'last_status_changed_by',
        'last_status_changed_at',
    ];

    protected function casts(): array
    {
        return [
            'employee_count' => 'integer',
            'dedup_bucket' => 'integer',
            'privacy_acknowledged' => 'boolean',
            'last_status_changed_at' => 'datetime',
        ];
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function lastStatusChanger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_status_changed_by');
    }
}
