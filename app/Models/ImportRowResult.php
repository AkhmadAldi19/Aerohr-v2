<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportRowResult extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'import_batch_id', 'row_number', 'status', 'action',
        'target_type', 'target_id', 'record_key', 'normalized_data', 'messages', 'changed_fields',
    ];

    protected function casts(): array
    {
        return [
            'normalized_data' => 'array',
            'messages' => 'array',
            'changed_fields' => 'array',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }
}
