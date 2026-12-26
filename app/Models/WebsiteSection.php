<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteSection extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
        'section_key',
        'section_type',
        'sort_order',
        'is_visible',
        'status',
        'draft_payload',
        'published_payload',
        'previous_published_payload',
        'version',
        'published_at',
        'published_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_visible' => 'boolean',
            'draft_payload' => 'array',
            'published_payload' => 'array',
            'previous_published_payload' => 'array',
            'version' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function hasUnpublishedChanges(): bool
    {
        return $this->status !== self::STATUS_PUBLISHED
            || $this->draft_payload !== $this->published_payload;
    }
}
