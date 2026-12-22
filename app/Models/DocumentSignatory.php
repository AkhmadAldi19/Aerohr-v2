<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentSignatory extends Model
{
    use BelongsToTenant;

    public const ROLES = ['prepared_by', 'reviewed_by', 'approved_by', 'authorized_signatory'];

    protected $fillable = [
        'tenant_id',
        'document_type',
        'department_id',
        'office_location_id',
        'user_id',
        'role_slug',
        'signatory_role',
        'display_title',
        'sort_order',
        'effective_from',
        'effective_to',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function officeLocation(): BelongsTo
    {
        return $this->belongsTo(OfficeLocation::class);
    }
}
