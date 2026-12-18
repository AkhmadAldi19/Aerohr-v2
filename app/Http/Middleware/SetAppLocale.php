<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetAppLocale
{
    public const SUPPORTED = ['id', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        // Documented locale precedence:
        // 1. User session switch (/locale/{locale})
        // 2. User persistent cookie (aerohr_locale)
        // 3. Authenticated user's tenant default_locale
        // 4. Platform default ('id')
        $tenantLocale = $request->user()?->tenant?->default_locale;

        $locale = $request->session()->get('locale')
            ?? $request->cookie('aerohr_locale')
            ?? $tenantLocale
            ?? 'id';

        if (! in_array($locale, self::SUPPORTED, true)) {
            $locale = 'id';
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
