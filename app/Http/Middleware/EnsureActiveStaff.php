<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveStaff
{
    /**
     * Reject unauthenticated or deactivated staff requests and revoke inactive sessions.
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
        $user = $request->user();

        if (! $user) {
            if (self::hasSessionUserMarker($request)) {
                self::revokeSession($request, false);

                return response()->json([
                    'code' => 'account-inactive',
                    'message' => 'Your account has been deactivated.',
                ], 403);
            }

            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $freshUser = $user->exists ? $user->fresh() : $user;

        if (! $freshUser || ! $freshUser->isActive()) {
            self::revokeSession($request, $freshUser !== null);

            return response()->json([
                'code' => 'account-inactive',
                'message' => 'Your account has been deactivated.',
            ], 403);
        }

        return $freshUser;
    }

    /**
     * Determine whether the current HTTP session still carries an authenticated user marker.
     */
    public static function hasSessionUserMarker(Request $request): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        $guard = Auth::guard('web');

        return method_exists($guard, 'getName') && $request->session()->has($guard->getName());
    }

    /**
     * Log out the web guard and invalidate the current HTTP session.
     */
    public static function revokeSession(Request $request, bool $userStillExists = true): void
    {
        $guard = Auth::guard('web');

        if ($userStillExists) {
            $guard->logout();
        } else {
            $guard->logoutCurrentDevice();
        }

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }
}
