<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteFaq extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
        'category',
        'question',
        'answer',
        'sort_order',
        'status',
        'is_visible',
        'draft_payload',
        'published_payload',
        'previous_published_payload',
        'version',
        'published_at',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_visible' => 'boolean',
            'version' => 'integer',
            'draft_payload' => 'array',
            'published_payload' => 'array',
            'previous_published_payload' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function scopePublishedVisible(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED)->where('is_visible', true);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
