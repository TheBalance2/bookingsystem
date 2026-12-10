<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\GuardSessionAuthorizer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveStaff
{
    /**
     * Reject unauthenticated, non-staff, or deactivated staff requests and revoke invalid sessions.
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
     * Resolve an active authenticated staff user or return an HTTP 401/403 JSON response.
     */
    public static function authorizeActiveUser(Request $request): User|Response
    {
        return GuardSessionAuthorizer::authorizeActiveUser(
            $request,
            guardName: 'web',
            otherGuardName: 'requester',
            roleCheck: fn (User $user): bool => $user->isStaff(),
            roleErrorCode: 'staff-role-required',
            roleErrorMessage: 'Staff account access is required.'
        );
    }

    /**
     * Determine whether the current HTTP session still carries an authenticated web user marker.
     */
    public static function hasSessionUserMarker(Request $request): bool
    {
        return GuardSessionAuthorizer::hasSessionUserMarker($request, 'web');
    }

    /**
     * Log out the web guard cleanly while preserving an active requester guard session if present.
     */
    public static function revokeSession(Request $request, bool $userStillExists = true): void
    {
        GuardSessionAuthorizer::revokeSession($request, 'web', 'requester', $userStillExists);
    }
}
