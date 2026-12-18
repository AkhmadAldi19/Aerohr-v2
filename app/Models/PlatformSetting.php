<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class PlatformSetting extends Model
{
    public const KEY_WEBHOOK_RATE_DEFAULT = 'attendance_webhook_rate_limit_default';
    public const KEY_WEBHOOK_RATE_MIN = 'attendance_webhook_rate_limit_min';
    public const KEY_WEBHOOK_RATE_MAX = 'attendance_webhook_rate_limit_max';

    public const FALLBACK_WEBHOOK_DEFAULT = 60;
    public const FALLBACK_WEBHOOK_MIN = 10;
    public const FALLBACK_WEBHOOK_MAX = 600;

    protected $fillable = ['key', 'value', 'updated_by'];

    public static function getInt(string $key, int $default): int
    {
        try {
            if (! Schema::hasTable('platform_settings')) {
                return $default;
            }
            $val = self::query()->where('key', $key)->value('value');

            return is_numeric($val) ? (int) $val : $default;
        } catch (\Throwable) {
            return $default;
        }
    }

    public static function setValue(string $key, string|int $value, ?int $updatedBy = null): self
    {
        return self::query()->updateOrCreate(
            ['key' => $key],
            ['value' => (string) $value, 'updated_by' => $updatedBy]
        );
    }

    /**
     * @return array{min: int, max: int, default: int}
     */
    public static function webhookRateBounds(): array
    {
        $min = max(1, self::getInt(self::KEY_WEBHOOK_RATE_MIN, self::FALLBACK_WEBHOOK_MIN));
        $max = max($min, self::getInt(self::KEY_WEBHOOK_RATE_MAX, self::FALLBACK_WEBHOOK_MAX));
        $default = min($max, max($min, self::getInt(self::KEY_WEBHOOK_RATE_DEFAULT, self::FALLBACK_WEBHOOK_DEFAULT)));

        return ['min' => $min, 'max' => $max, 'default' => $default];
    }
}
