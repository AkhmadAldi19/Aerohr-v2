<?php

namespace App\Providers;

use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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
            $rawKey = (string) $request->header('X-Aero-Integration-Key', '');
            $bucket = $rawKey !== ''
                ? 'key:'.hash('sha256', $rawKey)
                : 'ip:'.($request->ip() ?? 'unknown');

            return Limit::perMinute(60)->by($bucket);
        });

        if (request()->header('X-Forwarded-Proto') === 'https' || str_contains((string) request()->getHost(), 'lhr.life') || str_contains((string) request()->getHost(), 'trycloudflare.com')) {
            URL::forceScheme('https');
        }
    }
}
