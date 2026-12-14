<?php

namespace App\Http\Middleware;

use App\Services\SystemBackupService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class RejectDuringSystemRestore
{
    /**
     * Reject incoming requests with HTTP 503 while a system backup restore is actively swapping data.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Cache::get(SystemBackupService::RESTORE_FLAG_KEY)) {
            $message = 'A system backup restore is currently in progress. Please try again in a moment.';

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'code' => 'system-restore-in-progress',
                    'message' => $message,
                ], 503, ['Retry-After' => '30']);
            }

            return response($message, 503, ['Retry-After' => '30']);
        }

        return $next($request);
    }
}
