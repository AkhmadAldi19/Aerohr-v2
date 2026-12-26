<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteArticle extends Model
{
    public const TYPE_BLOG = 'blog';
    public const TYPE_DOCUMENTATION = 'documentation';
    public const TYPE_GUIDE = 'guide';

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
        'content_type',
        'category',
        'title',
        'slug',
        'excerpt',
        'body',
        'cover_media_id',
        'seo_title',
        'seo_description',
        'status',
        'draft_payload',
        'published_payload',
        'previous_published_payload',
        'version',
        'sort_order',
        'published_at',
        'author_id',
        'published_by',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'version' => 'integer',
            'draft_payload' => 'array',
            'published_payload' => 'array',
            'previous_published_payload' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    public function coverMedia(): BelongsTo
    {
        return $this->belongsTo(WebsiteMedia::class, 'cover_media_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
