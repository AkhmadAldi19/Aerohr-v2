<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeContract extends Model
{
    use BelongsToTenant;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_UNDER_REVIEW = 'under_review';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUPERSEDED = 'superseded';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_TERMINATED = 'terminated';
    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_UNDER_REVIEW => 'Dalam Review',
        self::STATUS_APPROVED => 'Disetujui',
        self::STATUS_ACTIVE => 'Aktif',
        self::STATUS_SUPERSEDED => 'Digantikan',
        self::STATUS_EXPIRED => 'Berakhir',
        self::STATUS_TERMINATED => 'Dihentikan',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    /** @var array<string, string> */
    public const AGREEMENT_TYPES = [
        'fixed_term' => 'Perjanjian Kerja Waktu Tertentu (PKWT)',
        'permanent' => 'Perjanjian Kerja Waktu Tidak Tertentu (PKWTT / Tetap)',
        'internship' => 'Magang / Internship',
        'outsourcing' => 'Kemitraan / Kontrak Khusus',
        'custom' => 'Klasifikasi Perusahaan Lainnya',
    ];

    protected $fillable = [
        'tenant_id',
        'user_id',
        'contract_number',
        'agreement_type',
        'agreement_label',
        'start_date',
        'end_date',
        'duration_months',
        'department_id',
        'position_id',
        'office_location_id',
        'reviewer_id',
        'previous_contract_id',
        'status',
        'employment_terms',
        'document_path',
        'document_original_name',
        'document_mime',
        'document_size',
        'internal_notes',
        'employee_visible_notes',
        'approved_by',
        'approved_at',
        'activated_by',
        'activated_at',
        'version',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'employment_terms' => 'array',
            'approved_at' => 'datetime',
            'activated_at' => 'datetime',
            'duration_months' => 'integer',
            'document_size' => 'integer',
            'version' => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function officeLocation(): BelongsTo
    {
        return $this->belongsTo(OfficeLocation::class, 'office_location_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function previousContract(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_contract_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function activator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ContractStatusHistory::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function lifecyclePeriods(): HasMany
    {
        return $this->hasMany(EmployeeLifecyclePeriod::class);
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(ContractEvaluation::class)->latest('id');
    }

    public function renewalRequests(): HasMany
    {
        return $this->hasMany(ContractRenewalRequest::class)->latest('id');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst($this->status);
    }

    public function agreementTypeLabel(): string
    {
        if (! empty($this->agreement_label)) {
            return $this->agreement_label;
        }

        return self::AGREEMENT_TYPES[$this->agreement_type] ?? ucfirst($this->agreement_type);
    }

    /**
     * Date-only remaining days in company timezone. Null for open-ended contracts.
     * Negative values indicate days elapsed after end_date without mutating authoritative status.
     */
    public function daysRemaining(?Carbon $referenceDate = null, string $timezone = 'Asia/Jakarta'): ?int
    {
        if ($this->end_date === null) {
            return null;
        }

        $today = ($referenceDate ? $referenceDate->copy()->timezone($timezone) : now($timezone))->startOfDay();
        $end = Carbon::createFromFormat('Y-m-d', $this->end_date->format('Y-m-d'), $timezone)->startOfDay();

        return (int) $today->diffInDays($end, false);
    }

    public function isDerivedExpired(?Carbon $referenceDate = null, string $timezone = 'Asia/Jakarta'): bool
    {
        $days = $this->daysRemaining($referenceDate, $timezone);

        return $days !== null && $days < 0 && $this->status === self::STATUS_ACTIVE;
    }
}
