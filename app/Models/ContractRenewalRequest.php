<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractRenewalRequest extends Model
{
    use BelongsToTenant;

    public const STATUS_PENDING_REVIEW = 'pending_review';
    public const STATUS_EVALUATION_COMPLETED = 'evaluation_completed';
    public const STATUS_RECOMMENDED = 'recommended';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_DEFERRED = 'deferred';
    public const STATUS_SUPERSEDED = 'superseded';

    /** @var array<string, string> */
    public const DECISION_TYPES = [
        'renew' => 'Perpanjang Kontrak',
        'transition_permanent' => 'Transisi ke Karyawan Tetap (PKWTT)',
        'transition_other' => 'Transisi ke Klasifikasi Lain',
        'confirm_training' => 'Konfirmasi Kelulusan Training',
        'continue_evaluation' => 'Lanjutkan Evaluasi',
        'do_not_renew' => 'Tidak Diperpanjang',
        'defer' => 'Tunda Keputusan (Follow-Up)',
    ];

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::STATUS_PENDING_REVIEW => 'Menunggu Review',
        self::STATUS_EVALUATION_COMPLETED => 'Evaluasi Selesai',
        self::STATUS_RECOMMENDED => 'Direkomendasikan HR',
        self::STATUS_APPROVED => 'Disetujui',
        self::STATUS_REJECTED => 'Ditolak',
        self::STATUS_CANCELLED => 'Dibatalkan',
        self::STATUS_DEFERRED => 'Ditunda',
        self::STATUS_SUPERSEDED => 'Digantikan',
    ];

    protected $fillable = [
        'tenant_id',
        'user_id',
        'employee_contract_id',
        'evaluation_id',
        'requested_by',
        'approver_id',
        'decision_type',
        'proposed_agreement_type',
        'proposed_start_date',
        'proposed_end_date',
        'proposed_duration_months',
        'proposed_terms',
        'status',
        'hr_recommendation',
        'decision_reason',
        'evaluation_snapshot',
        'resulting_contract_id',
        'follow_up_date',
        'decided_by',
        'decided_at',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'proposed_start_date' => 'date',
            'proposed_end_date' => 'date',
            'follow_up_date' => 'date',
            'proposed_terms' => 'array',
            'evaluation_snapshot' => 'array',
            'decided_at' => 'datetime',
            'proposed_duration_months' => 'integer',
            'version' => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(EmployeeContract::class, 'employee_contract_id');
    }

    public function resultingContract(): BelongsTo
    {
        return $this->belongsTo(EmployeeContract::class, 'resulting_contract_id');
    }

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(ContractEvaluation::class, 'evaluation_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst($this->status);
    }

    public function decisionLabel(): string
    {
        return self::DECISION_TYPES[$this->decision_type] ?? ucfirst($this->decision_type);
    }
}
