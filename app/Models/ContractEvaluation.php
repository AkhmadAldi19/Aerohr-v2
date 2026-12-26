<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractEvaluation extends Model
{
    use BelongsToTenant;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_FINALIZED = 'finalized';

    public const POLICY_EXCLUDE_MISSING = 'exclude_missing';
    public const POLICY_REQUIRE_ALL = 'require_all';
    public const POLICY_ZERO_IF_MISSING = 'zero_if_missing';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'employee_contract_id',
        'lifecycle_period_id',
        'evaluation_type',
        'period_label',
        'evaluator_id',
        'status',
        'missing_data_policy',
        'criteria_snapshot',
        'total_weight',
        'weighted_score',
        'confidential_comments',
        'employee_visible_summary',
        'is_visible_to_employee',
        'revision',
        'lms_payload_snapshot',
        'finalized_at',
    ];

    protected function casts(): array
    {
        return [
            'criteria_snapshot' => 'array',
            'lms_payload_snapshot' => 'array',
            'total_weight' => 'decimal:2',
            'weighted_score' => 'decimal:2',
            'is_visible_to_employee' => 'boolean',
            'revision' => 'integer',
            'finalized_at' => 'datetime',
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

    public function lifecyclePeriod(): BelongsTo
    {
        return $this->belongsTo(EmployeeLifecyclePeriod::class, 'lifecycle_period_id');
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluator_id');
    }
}
