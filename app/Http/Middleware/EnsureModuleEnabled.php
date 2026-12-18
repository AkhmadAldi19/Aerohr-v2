<?php

namespace App\Http\Middleware;

use App\Services\EntitlementService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Server-side module & subscription entitlement enforcement (Phase 2 — Checkpoint 2.8).
 * Blocks direct URL/API bypass when a module is disabled for the tenant or outside its plan.
 */
class EnsureModuleEnabled
{
    public function handle(Request $request, Closure $next, string $moduleKey): Response
    {
        $user = $request->user();
        if (! $user || $user->isSuperadmin() || $user->isApplicant()) {
            return $next($request);
        }

        $tenant = $user->tenant;
        if (! $tenant || ! $tenant->is_active) {
            abort(403, 'Akun perusahaan tidak aktif.');
        }

        if (! EntitlementService::isModuleEnabled($tenant, $moduleKey)) {
            abort(403, "Modul \"{$moduleKey}\" sedang nonaktif atau tidak termasuk dalam paket langganan perusahaan Anda.");
        }

        return $next($request);
    }
}
