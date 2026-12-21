<?php

namespace App\Providers;

use App\Models\AttendanceDevice;
use App\Models\IntegrationConfig;
use App\Models\PlatformSetting;
use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Carbon::setLocale('id');

        RateLimiter::for('attendance-webhook', function (Request $request): Limit {
            $bounds = PlatformSetting::webhookRateBounds();
            $rawKey = trim((string) $request->header('X-Aero-Integration-Key', ''));

            if ($rawKey === '') {
                return Limit::perMinute($bounds['default'])->by('ip:'.($request->ip() ?? 'unknown'));
            }

            $limit = $bounds['default'];
            // Default to IP bucket so arbitrary random invalid API keys cannot bypass IP abuse protection
            $bucket = 'ip:'.($request->ip() ?? 'unknown');

            try {
                if (Schema::hasTable('integration_configs')) {
                    $expectedHmac = 'hmac:'.hash_hmac('sha256', $rawKey, (string) config('app.key'));
                    $candidates = IntegrationConfig::query()
                        ->where('provider', 'fingerprint_machine')
                        ->where('is_enabled', true)
                        ->get(['id', 'tenant_id', 'api_key', 'rate_limit_per_minute']);

                    $matched = $candidates->first(function (IntegrationConfig $cfg) use ($rawKey, $expectedHmac): bool {
                        $stored = (string) ($cfg->api_key ?? '');
                        if ($stored === '') {
                            return false;
                        }

                        return str_starts_with($stored, 'hmac:')
                            ? hash_equals($stored, $expectedHmac)
                            : hash_equals($stored, $rawKey);
                    });

                    if ($matched) {
                        $configured = $matched->rate_limit_per_minute ?? $bounds['default'];
                        $limit = min($bounds['max'], max($bounds['min'], (int) $configured));
                        $bucket = 'tenant:'.$matched->tenant_id.':key:'.hash('sha256', $rawKey);
                    }
                }
            } catch (\Throwable) {
                $limit = $bounds['default'];
            }

            return Limit::perMinute($limit)->by($bucket);
        });

        // Phase 7H-H2: Layered Kiosk Rate Limiter (Device-specific for verified kiosks; strict IP cap for unauthenticated/invalid traffic)
        RateLimiter::for('kiosk-scan', function (Request $request): Limit {
            $ipBucket = 'kiosk-ip:'.($request->ip() ?? 'unknown');
            $code = trim((string) ($request->header('X-Aero-Device-Code') ?: $request->input('device_code', '')));
            $secret = trim((string) ($request->header('X-Aero-Device-Secret') ?: $request->input('device_secret', '')));

            if ($code === '' || $secret === '') {
                return Limit::perMinute(30)->by($ipBucket);
            }

            try {
                if (Schema::hasTable('attendance_devices')) {
                    $dev = AttendanceDevice::withoutTenantScope()
                        ->where('device_code', $code)
                        ->where('is_active', true)
                        ->whereNull('revoked_at')
                        ->first(['id', 'tenant_id', 'secret_hash']);

                    if ($dev && hash_equals($dev->secret_hash, hash_hmac('sha256', $secret, (string) config('app.key')))) {
                        return Limit::perMinute(120)->by('kiosk-tenant:'.$dev->tenant_id.':device:'.$dev->id);
                    }
                }
            } catch (\Throwable) {
                // Fall back to strict IP bucket
            }

            return Limit::perMinute(30)->by($ipBucket);
        });

        if (request()->header('X-Forwarded-Proto') === 'https' || str_contains((string) request()->getHost(), 'lhr.life') || str_contains((string) request()->getHost(), 'trycloudflare.com')) {
            URL::forceScheme('https');
        }
    }
}
