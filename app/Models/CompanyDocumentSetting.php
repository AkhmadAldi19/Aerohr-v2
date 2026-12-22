<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyDocumentSetting extends Model
{
    use BelongsToTenant;

    public const PRESETS = ['corporate_formal', 'modern_professional', 'minimalist', 'black_and_white'];

    public const PAPER_SIZES = ['A4', 'F4', 'Letter', 'Legal', 'CR80'];

    public const CLASSIFICATIONS = ['public', 'internal', 'confidential', 'restricted'];

    public const RESET_POLICIES = ['never', 'annual', 'monthly'];

    protected $fillable = [
        'tenant_id',
        'legal_name',
        'company_code',
        'logo_path',
        'address',
        'phone',
        'email',
        'website',
        'registration_number',
        'letterhead_style',
        'primary_color',
        'secondary_color',
        'footer_text',
        'default_preset',
        'default_paper_size',
        'default_orientation',
        'default_language',
        'date_format',
        'currency_code',
        'show_page_numbers',
        'enable_watermark',
        'default_classification',
        'show_signature_block',
        'allow_owner_self_approval',
        'number_format',
        'number_reset_policy',
        'sequence_padding',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'show_page_numbers' => 'boolean',
            'enable_watermark' => 'boolean',
            'show_signature_block' => 'boolean',
            'allow_owner_self_approval' => 'boolean',
            'sequence_padding' => 'integer',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
