<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyAsset extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'asset_code', 'name', 'category', 'serial_number',
        'assigned_to', 'assigned_at', 'condition', 'status', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'date',
        ];
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
