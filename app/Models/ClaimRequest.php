<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClaimRequest extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'manager_id',
        'category',
        'amount',
        'claim_date',
        'description',
        'receipt_path',
        'status',
        'l1_reviewed_by',
        'l1_reviewed_at',
        'final_reviewed_by',
        'final_reviewed_at',
        'review_note',
        'workflow_version',
        'workflow_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'claim_date' => 'date',
            'l1_reviewed_at' => 'datetime',
            'final_reviewed_at' => 'datetime',
            'workflow_version' => 'integer',
            'workflow_snapshot' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }
}
