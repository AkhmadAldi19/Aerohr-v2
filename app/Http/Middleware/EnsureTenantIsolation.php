<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces strict multi-tenant isolation on all company operational routes:
 * - Blocks Superadmin & Applicants from entering tenant operational workspaces.
 * - Requires active company user with valid active tenant.
 * - Initializes & cleans up TenantContext for automatic Eloquent Global Scope isolation.
 * - Verifies route-bound Eloquent models carrying tenant_id belong to the actor's tenant.
 */
class EnsureTenantIsolation
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_if(! $user, 401);

        if ($user->isSuperadmin()) {
            abort(403, 'Superadmin Platform tidak diizinkan mengakses data operasional tenant secara bebas.');
        }

        if ($user->account_type !== 'company' || ! $user->tenant_id) {
            abort(403, 'Akses ditolak: akun bukan bagian dari tenant perusahaan.');
        }

        if (! $user->is_active || ! $user->tenant?->is_active) {
            abort(403, 'Akun atau perusahaan Anda sedang nonaktif.');
        }

        // Automatically verify any route-model-bound entity with tenant_id
        foreach ($request->route()?->parameters() ?? [] as $param) {
            if (is_object($param) && isset($param->tenant_id) && (int) $param->tenant_id !== (int) $user->tenant_id) {
                abort(403, 'Isolasi Tenant: Anda tidak diizinkan mengakses data perusahaan lain.');
            }
        }

        return TenantContext::runAs((int) $user->tenant_id, fn () => $next($request));
    }
}
