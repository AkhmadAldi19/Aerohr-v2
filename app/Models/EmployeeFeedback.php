<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeFeedback extends Model
{
    use BelongsToTenant;

    protected $table = 'employee_feedbacks';

    protected $fillable = [
        'tenant_id', 'user_id', 'category', 'mood_score',
        'message', 'is_anonymous', 'hr_response', 'responded_by',
    ];

    protected function casts(): array
    {
        return ['mood_score' => 'integer', 'is_anonymous' => 'boolean'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by');
    }
}
