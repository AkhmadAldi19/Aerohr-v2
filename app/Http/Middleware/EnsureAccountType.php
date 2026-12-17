<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountType
{
    public function handle(Request $request, Closure $next, string ...$types): Response
    {
        $user = $request->user();
        abort_if(! $user, 401);

        if ($types === [] || in_array($user->account_type, $types, true)) {
            return $next($request);
        }

        abort(403, 'Akses ditolak untuk jenis akun ini.');
    }
}
