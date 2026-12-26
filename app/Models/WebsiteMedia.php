<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteMedia extends Model
{
    protected $table = 'website_media';

    protected $fillable = [
        'disk',
        'storage_path',
        'original_filename',
        'mime_type',
        'file_size',
        'width',
        'height',
        'sha256',
        'alt_text',
        'caption',
        'is_approved_public',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'is_approved_public' => 'boolean',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function publicUrl(): string
    {
        return route('public.media.show', ['media' => $this->id]);
    }
}
