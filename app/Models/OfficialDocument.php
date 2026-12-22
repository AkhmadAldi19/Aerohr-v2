<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OfficialDocument extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['draft', 'pending_approval', 'approved', 'issued', 'rejected', 'voided', 'superseded'];

    protected $fillable = [
        'tenant_id',
        'document_type',
        'category',
        'document_number',
        'version',
        'parent_document_id',
        'title',
        'subject',
        'classification',
        'status',
        'template_preset',
        'paper_size',
        'orientation',
        'related_type',
        'related_id',
        'employee_id',
        'branding_snapshot',
        'content_snapshot',
        'signatory_snapshot',
        'watermark_override',
        'pdf_path',
        'pdf_sha256',
        'verification_token_hash',
        'verification_token_prefix',
        'verification_revoked_at',
        'prepared_by',
        'approved_by',
        'issued_by',
        'submitted_at',
        'approved_at',
        'issued_at',
        'voided_at',
        'void_reason',
        'retention_until',
        'legal_hold',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'branding_snapshot' => 'array',
            'content_snapshot' => 'array',
            'signatory_snapshot' => 'array',
            'verification_revoked_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'issued_at' => 'datetime',
            'voided_at' => 'datetime',
            'retention_until' => 'datetime',
            'legal_hold' => 'boolean',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function parentDocument(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_document_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(self::class, 'parent_document_id');
    }

    public function isImmutable(): bool
    {
        return in_array($this->status, ['issued', 'voided', 'superseded'], true);
    }

    public function isVerificationValid(): bool
    {
        return $this->status === 'issued' && $this->verification_revoked_at === null;
    }
}
