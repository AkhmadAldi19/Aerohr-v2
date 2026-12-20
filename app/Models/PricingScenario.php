<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PricingScenario extends Model
{
    protected $fillable = [
        'created_by', 'name', 'label', 'status', 'calculation_version',
        'plans_input', 'expenses_input', 'assumptions_input', 'projection_input', 'summary_output',
    ];

    protected function casts(): array
    {
        return [
            'plans_input' => 'array',
            'expenses_input' => 'array',
            'assumptions_input' => 'array',
            'projection_input' => 'array',
            'summary_output' => 'array',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
