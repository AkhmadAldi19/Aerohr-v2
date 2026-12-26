<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractReminderSetting extends Model
{
    use BelongsToTenant;

    /** @var list<int> */
    public const DEFAULT_CONTRACT_OFFSETS = [90, 60, 30, 14, 7, 1, 0];

    /** @var list<int> */
    public const DEFAULT_TRAINING_OFFSETS = [14, 7, 3, 1, 0];

    /** @var list<int> */
    public const DEFAULT_PROBATION_OFFSETS = [30, 14, 7, 1, 0];

    /** @var list<array{key: string, label: string, weight: int}> */
    public const DEFAULT_EVALUATION_CRITERIA = [
        ['key' => 'attendance_punctuality', 'label' => 'Kehadiran & Ketepatan Waktu', 'weight' => 20],
        ['key' => 'work_performance', 'label' => 'Kinerja & Kualitas Kerja', 'weight' => 30],
        ['key' => 'discipline_compliance', 'label' => 'Kedisiplinan & Kepatuhan SOP', 'weight' => 20],
        ['key' => 'practical_skills', 'label' => 'Keterampilan Teknis / Praktis', 'weight' => 15],
        ['key' => 'training_supervisor', 'label' => 'Penyelesaian Training & Evaluasi Atasan', 'weight' => 15],
    ];

    protected $fillable = [
        'tenant_id',
        'is_enabled',
        'contract_offsets',
        'training_offsets',
        'probation_offsets',
        'catch_up_window_days',
        'recipient_roles',
        'notify_employee',
        'email_enabled',
        'timezone',
        'default_evaluation_criteria',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'contract_offsets' => 'array',
            'training_offsets' => 'array',
            'probation_offsets' => 'array',
            'recipient_roles' => 'array',
            'notify_employee' => 'boolean',
            'email_enabled' => 'boolean',
            'catch_up_window_days' => 'integer',
            'default_evaluation_criteria' => 'array',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return list<int> */
    public function resolvedContractOffsets(): array
    {
        $vals = is_array($this->contract_offsets) && $this->contract_offsets !== []
            ? $this->contract_offsets
            : self::DEFAULT_CONTRACT_OFFSETS;

        return array_values(array_unique(array_map('intval', $vals)));
    }

    /** @return list<int> */
    public function resolvedTrainingOffsets(): array
    {
        $vals = is_array($this->training_offsets) && $this->training_offsets !== []
            ? $this->training_offsets
            : self::DEFAULT_TRAINING_OFFSETS;

        return array_values(array_unique(array_map('intval', $vals)));
    }

    /** @return list<int> */
    public function resolvedProbationOffsets(): array
    {
        $vals = is_array($this->probation_offsets) && $this->probation_offsets !== []
            ? $this->probation_offsets
            : self::DEFAULT_PROBATION_OFFSETS;

        return array_values(array_unique(array_map('intval', $vals)));
    }

    /** @return list<array{key: string, label: string, weight: int|float}> */
    public function resolvedEvaluationCriteria(): array
    {
        return is_array($this->default_evaluation_criteria) && $this->default_evaluation_criteria !== []
            ? $this->default_evaluation_criteria
            : self::DEFAULT_EVALUATION_CRITERIA;
    }
}
