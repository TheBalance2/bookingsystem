<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class GuardSessionAuthorizer
{
    /**
     * Resolve an active, role-authorized user for a specific guard or return a 401/403 JSON response.
     *
     * @param  callable(User): bool  $roleCheck
     * @param  list<string>  $relations
     */
    public static function authorizeActiveUser(
        Request $request,
        string $guardName,
        string $otherGuardName,
        callable $roleCheck,
        string $roleErrorCode,
        string $roleErrorMessage,
        array $relations = []
    ): User|Response {
        $guard = Auth::guard($guardName);
        $user = $guard->user();

        if (! $user) {
            if (self::hasSessionUserMarker($request, $guardName)) {
                self::revokeSession($request, $guardName, $otherGuardName, false);

                return response()->json([
                    'code' => 'account-inactive',
                    'message' => 'Your account has been deactivated.',
                ], 403);
            }

            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $freshUser = $user->exists ? $user->fresh($relations) : $user;

        if (! $freshUser) {
            self::revokeSession($request, $guardName, $otherGuardName, false);

            return response()->json([
                'code' => 'account-inactive',
                'message' => 'Your account has been deactivated.',
            ], 403);
        }

        if (! $roleCheck($freshUser)) {
            self::revokeSession($request, $guardName, $otherGuardName, true);

            return response()->json([
                'code' => $roleErrorCode,
                'message' => $roleErrorMessage,
            ], 403);
        }

        if (! $freshUser->isActive()) {
            self::revokeSession($request, $guardName, $otherGuardName, true);

            return response()->json([
                'code' => 'account-inactive',
                'message' => 'Your account has been deactivated.',
            ], 403);
        }

        return $freshUser;
    }

    /**
     * Resolve the current guard user for a `/me` probe, revoking deleted/inactive/wrong-role sessions.
     *
     * @param  callable(User): bool  $roleCheck
     * @param  list<string>  $relations
     * @return array{user: User|null, revoked: bool}
     */
    public static function resolveMeUser(
        Request $request,
        string $guardName,
        string $otherGuardName,
        callable $roleCheck,
        array $relations = []
    ): array {
        $guard = Auth::guard($guardName);
        $user = $guard->user();

        if (! $user) {
            if (self::hasSessionUserMarker($request, $guardName)) {
                self::revokeSession($request, $guardName, $otherGuardName, false);

                return ['user' => null, 'revoked' => true];
            }

            return ['user' => null, 'revoked' => false];
        }

        $freshUser = $user->exists ? $user->fresh($relations) : $user;

        if (! $freshUser || ! $roleCheck($freshUser) || ! $freshUser->isActive()) {
            self::revokeSession($request, $guardName, $otherGuardName, $freshUser !== null);

            return ['user' => null, 'revoked' => true];
        }

        return ['user' => $freshUser, 'revoked' => false];
    }

    /**
     * Determine whether the HTTP session still holds a login marker for the given guard.
     */
    public static function hasSessionUserMarker(Request $request, string $guardName): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        $guard = Auth::guard($guardName);

        return method_exists($guard, 'getName') && $request->session()->has($guard->getName());
    }

    /**
     * Log out only the target guard while keeping an active sibling guard session intact.
     */
    public static function revokeSession(
        Request $request,
        string $guardName,
        string $otherGuardName,
        bool $userStillExists = true
    ): void {
        $guard = Auth::guard($guardName);

        if ($userStillExists) {
            $guard->logout();
        } else {
            $guard->logoutCurrentDevice();
        }

        if ($request->hasSession()) {
            if (Auth::guard($otherGuardName)->check()) {
                $request->session()->migrate(true);
            } else {
                $request->session()->invalidate();
            }

            $request->session()->regenerateToken();
        }
    }
}
