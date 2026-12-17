<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRoleSlug
{
    public function handle(Request $request, Closure $next, string ...$slugs): Response
    {
        $user = $request->user();
        abort_if(! $user, 401);

        if ($slugs === [] || in_array($user->roleSlug(), $slugs, true)) {
            return $next($request);
        }

        abort(403, 'Akses ditolak untuk peran Anda.');
    }
}
