<?php

namespace App\Providers;

use Carbon\Carbon;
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

        if (request()->header('X-Forwarded-Proto') === 'https' || str_contains((string) request()->getHost(), 'lhr.life') || str_contains((string) request()->getHost(), 'trycloudflare.com')) {
            URL::forceScheme('https');
        }
    }
}
