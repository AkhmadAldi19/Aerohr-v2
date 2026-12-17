<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanyHoliday extends Model
{
    protected $fillable = ['tenant_id', 'name', 'holiday_date', 'is_national'];

    protected function casts(): array
    {
        return ['holiday_date' => 'date', 'is_national' => 'boolean'];
    }
}
