<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillingAddon extends Model
{
    protected $fillable = [
        'code', 'name', 'addon_type', 'module_key', 'unit_price', 'currency', 'is_active', 'description',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
