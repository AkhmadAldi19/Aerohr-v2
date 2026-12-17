<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks inactive user accounts and suspended company tenants across global authenticated routes
 * while preserving logout, Superadmin platform routes, and Applicant routes.
 */
class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_if(! $user, 401);

        if (! $user->is_active) {
            abort(403, 'Akun Anda sedang dinonaktifkan.');
        }

        if ($user->account_type === 'company' && (! $user->tenant_id || ! $user->tenant?->is_active)) {
            abort(403, 'Perusahaan Anda sedang dinonaktifkan (Suspended).');
        }

        return $next($request);
    }
}
