<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeCertification extends Model
{
    protected $fillable = [
        'tenant_id', 'user_id', 'recorded_by', 'title', 'provider',
        'category', 'credential_code', 'issued_at', 'expires_at',
    ];

    protected function casts(): array
    {
        return ['issued_at' => 'date', 'expires_at' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function statusLabel(): string
    {
        if (! $this->expires_at) {
            return 'Berlaku Selamanya';
        }
        if ($this->expires_at->isPast()) {
            return 'Kadaluarsa';
        }
        if ($this->expires_at->diffInDays(now()) <= 30) {
            return 'Akan Kadaluarsa';
        }

        return 'Aktif';
    }
}
