<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTrueAdmin
{
    /**
     * Restrict the route to active True Administrator accounts.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $result = EnsureActiveStaff::authorizeActiveUser($request);

        if ($result instanceof Response) {
            return $result;
        }

        if (! $result->isAdmin()) {
            return response()->json([
                'code' => 'admin-required',
                'message' => 'Only the True Administrator can perform this action.',
            ], 403);
        }

        return $next($request);
    }
}
