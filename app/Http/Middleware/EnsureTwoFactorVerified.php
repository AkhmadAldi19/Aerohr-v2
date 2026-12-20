<?php

namespace App\Http\Middleware;

use App\Services\SessionSecurityService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces TOTP 2FA challenge completion & active session revocation (Checkpoints 5.19 & 5.20).
 * Prevents any partially authenticated session from accessing protected routes directly.
 */
class EnsureTwoFactorVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        // Immediate revocation check
        if (SessionSecurityService::isCurrentSessionRevoked($user, $request)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Sesi Anda telah dicabut. Silakan login kembali.']);
        }

        // If user has confirmed 2FA and current session has not passed 2FA verification, block protected routes
        if ($user->two_factor_confirmed_at !== null && (int) $request->session()->get('2fa_verified_user_id') !== (int) $user->id) {
            if (! $request->routeIs('two-factor.*', 'logout')) {
                return redirect()->route('two-factor.challenge');
            }
        }

        return $next($request);
    }
}
