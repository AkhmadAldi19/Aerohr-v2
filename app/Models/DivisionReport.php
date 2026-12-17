<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DivisionReport extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'department_id', 'submitted_by', 'period_label', 'title',
        'summary', 'blockers', 'hiring_need', 'status', 'reviewer_note',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
