<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\GuardSessionAuthorizer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveRequester
{
    /**
     * Reject unauthenticated, non-requester, or deactivated requester requests and revoke invalid sessions.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $result = self::authorizeActiveUser($request);

        if ($result instanceof Response) {
            return $result;
        }

        return $next($request);
    }

    /**
     * Resolve an active authenticated requester user or return an HTTP 401/403 JSON response.
     */
    public static function authorizeActiveUser(Request $request): User|Response
    {
        $result = GuardSessionAuthorizer::authorizeActiveUser(
            $request,
            guardName: 'requester',
            otherGuardName: 'web',
            roleCheck: fn (User $user): bool => $user->isRequester(),
            roleErrorCode: 'requester-role-required',
            roleErrorMessage: 'Requester account access is required.',
            relations: ['requesterProfile']
        );

        if ($result instanceof Response) {
            return $result;
        }

        if (! $result->hasVerifiedEmail()) {
            self::revokeSession($request, true);

            return response()->json([
                'code' => 'email-unverified',
                'email' => $result->email,
                'message' => 'Please verify your email address before using your requester account.',
            ], 403);
        }

        return $result;
    }

    /**
     * Determine whether the current HTTP session still carries an authenticated requester marker.
     */
    public static function hasSessionUserMarker(Request $request): bool
    {
        return GuardSessionAuthorizer::hasSessionUserMarker($request, 'requester');
    }

    /**
     * Log out the requester guard cleanly while preserving an active web guard session if present.
     */
    public static function revokeSession(Request $request, bool $userStillExists = true): void
    {
        GuardSessionAuthorizer::revokeSession($request, 'requester', 'web', $userStillExists);
    }
}
