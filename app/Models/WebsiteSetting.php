<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteSetting extends Model
{
    protected $fillable = [
        'site_name',
        'tagline',
        'description',
        'default_seo_title',
        'default_seo_description',
        'robots_directive',
        'logo_media_id',
        'favicon_media_id',
        'og_image_media_id',
        'contact_email',
        'contact_phone',
        'contact_address',
        'social_links',
        'nav_items',
        'footer_columns',
        'footer_copyright',
        'privacy_url',
        'terms_url',
        'pricing_display_config',
        'career_portal_config',
        'is_public_lead_collection_enabled',
        'privacy_policy_approved',
        'public_pricing_approved',
        'status',
        'draft_payload',
        'published_payload',
        'previous_published_payload',
        'published_at',
        'published_by',
        'version',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'social_links' => 'array',
            'nav_items' => 'array',
            'footer_columns' => 'array',
            'pricing_display_config' => 'array',
            'career_portal_config' => 'array',
            'is_public_lead_collection_enabled' => 'boolean',
            'privacy_policy_approved' => 'boolean',
            'public_pricing_approved' => 'boolean',
            'draft_payload' => 'array',
            'published_payload' => 'array',
            'previous_published_payload' => 'array',
            'published_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function logoMedia(): BelongsTo
    {
        return $this->belongsTo(WebsiteMedia::class, 'logo_media_id');
    }

    public function faviconMedia(): BelongsTo
    {
        return $this->belongsTo(WebsiteMedia::class, 'favicon_media_id');
    }

    public function ogImageMedia(): BelongsTo
    {
        return $this->belongsTo(WebsiteMedia::class, 'og_image_media_id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
