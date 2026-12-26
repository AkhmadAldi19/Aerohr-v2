<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeLifecyclePeriod extends Model
{
    use BelongsToTenant;

    public const TYPE_TRAINING = 'training';
    public const TYPE_PROBATION = 'probation';

    public const STATUS_PLANNED = 'planned';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_REVIEW_REQUIRED = 'review_required';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_ADDITIONAL_EVAL = 'additional_evaluation_required';
    public const STATUS_CLOSED = 'closed';

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::STATUS_PLANNED => 'Direncanakan',
        self::STATUS_IN_PROGRESS => 'Sedang Berjalan',
        self::STATUS_REVIEW_REQUIRED => 'Menunggu Evaluasi',
        self::STATUS_COMPLETED => 'Selesai',
        self::STATUS_ADDITIONAL_EVAL => 'Evaluasi Lanjutan',
        self::STATUS_CLOSED => 'Ditutup',
    ];

    protected $fillable = [
        'tenant_id',
        'user_id',
        'employee_contract_id',
        'period_type',
        'title',
        'start_date',
        'planned_end_date',
        'review_deadline',
        'completion_date',
        'hr_reviewer_id',
        'manager_id',
        'status',
        'evaluation_notes',
        'employee_visible_summary',
        'final_decision',
        'lms_source_type',
        'lms_external_ref',
        'lms_metadata',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'planned_end_date' => 'date',
            'review_deadline' => 'date',
            'completion_date' => 'date',
            'lms_metadata' => 'array',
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

    public function hrReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hr_reviewer_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(ContractEvaluation::class, 'lifecycle_period_id')->latest('id');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst($this->status);
    }

    public function daysUntilTarget(?Carbon $referenceDate = null, string $timezone = 'Asia/Jakarta'): ?int
    {
        $target = $this->review_deadline ?? $this->planned_end_date;
        if (! $target) {
            return null;
        }
        $today = ($referenceDate ? $referenceDate->copy()->timezone($timezone) : now($timezone))->startOfDay();
        $end = Carbon::createFromFormat('Y-m-d', $target->format('Y-m-d'), $timezone)->startOfDay();

        return (int) $today->diffInDays($end, false);
    }
}
