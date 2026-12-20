<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Minimal, zero-leak application health check endpoint (Checkpoint 7.31).
 * Never exposes environment variables, DB paths, software versions, or stack traces.
 */
class HealthCheckController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('SELECT 1');

            return response()->json([
                'status' => 'ok',
                'database' => 'ok',
            ], 200);
        } catch (Throwable) {
            return response()->json([
                'status' => 'degraded',
                'database' => 'error',
            ], 503);
        }
    }
}
