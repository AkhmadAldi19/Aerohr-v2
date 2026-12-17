<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OffboardingCase extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'initiated_by',
        'manager_id',
        'exit_type',
        'last_working_day',
        'reason',
        'status',
        'checklist',
        'hr_note',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'last_working_day' => 'date',
            'checklist' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    /**
     * @return list<array{text: string, done: bool}>
     */
    public static function defaultChecklist(): array
    {
        return [
            ['text' => 'Pengembalian inventaris (ID Card / Laptop / Seragam)', 'done' => false],
            ['text' => 'Serah terima pekerjaan / tugas / shift', 'done' => false],
            ['text' => 'Penyelesaian gaji terakhir / prorata / hak karyawan', 'done' => false],
            ['text' => 'Penerbitan Surat Pengalaman Kerja (Paklaring)', 'done' => false],
        ];
    }
}
