<?php

use App\Http\Middleware\EnsureAccountType;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureRoleSlug;
use App\Http\Middleware\EnsureTenantIsolation;
use App\Http\Middleware\EnsureTwoFactorVerified;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\Middleware\SetAppLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->validateCsrfTokens(except: ['integrations/attendance-push', 'webhooks/saas-payment/*', 'kiosk/scan', 'kiosk/selfie-complete']);
        $middleware->redirectUsersTo(fn (Request $request): string => $request->user()?->homeUrl() ?? '/');
        $middleware->web(append: [SetAppLocale::class, EnsureTwoFactorVerified::class, SecurityHeadersMiddleware::class]);

        $middleware->alias([
            'account' => EnsureAccountType::class,
            'active.account' => EnsureActiveAccount::class,
            'module' => EnsureModuleEnabled::class,
            'permission' => EnsurePermission::class,
            'tenant.isolated' => EnsureTenantIsolation::class,
            'role' => EnsureRoleSlug::class,
            '2fa.verified' => EnsureTwoFactorVerified::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
