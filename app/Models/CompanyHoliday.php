<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class CompanyHoliday extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'name', 'holiday_date', 'is_national', 'holiday_type', 'office_location_id'];

    protected function casts(): array
    {
        return ['holiday_date' => 'date', 'is_national' => 'boolean'];
    }
}
