<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureActiveStaff;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\GuardSessionAuthorizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
    private const MAX_LOGIN_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    /**
     * Authenticate a staff account via Laravel's web session guard with per-email+IP throttling.
     */
    public function login(Request $request): JsonResponse
    {
        $rawEmail = $request->input('email');
        $normalizedEmail = is_string($rawEmail) ? strtolower(trim($rawEmail)) : $rawEmail;

        $validated = Validator::make(
            [
                'email' => $normalizedEmail,
                'password' => $request->input('password'),
            ],
            [
                'email' => ['required', 'string', 'email'],
                'password' => ['required', 'string', 'max:255'],
            ]
        )->validate();

        $throttleKey = $this->throttleKey($validated['email'], (string) $request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_LOGIN_ATTEMPTS)) {
            return response()->json([
                'code' => 'auth/too-many-requests',
                'message' => 'Too many failed attempts. Please wait a few minutes and try again.',
                'retryAfterSeconds' => RateLimiter::availableIn($throttleKey),
            ], 429);
        }

        $user = User::where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

            return response()->json([
                'code' => 'auth/invalid-credential',
                'message' => 'Invalid email or password. Please try again.',
            ], 401);
        }

        if (! $user->isStaff()) {
            return response()->json([
                'code' => 'staff-role-required',
                'message' => 'Requester accounts must sign in through the Requester Portal.',
            ], 403);
        }

        if (! $user->isActive()) {
            if (Auth::guard('web')->check()) {
                EnsureActiveStaff::revokeSession($request, true);
            }

            return response()->json([
                'code' => 'account-inactive',
                'message' => 'Your account has been deactivated. Please contact the Administrator.',
            ], 403);
        }

        RateLimiter::clear($throttleKey);
        Auth::guard('web')->login($user);

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json([
            'user' => new UserResource($user),
        ]);
    }

    /**
     * End the active staff session cleanly without invalidating an active requester session.
     */
    public function logout(Request $request): JsonResponse
    {
        EnsureActiveStaff::revokeSession($request, Auth::guard('web')->user() !== null);

        return response()->json(['ok' => true]);
    }

    /**
     * Return the currently authenticated active staff profile, revoking inactive/non-staff sessions.
     */
    public function me(Request $request): JsonResponse
    {
        $resolved = GuardSessionAuthorizer::resolveMeUser(
            $request,
            guardName: 'web',
            otherGuardName: 'requester',
            roleCheck: fn (User $user): bool => $user->isStaff()
        );

        if ($resolved['revoked']) {
            return response()->json([
                'user' => null,
                'revoked' => true,
            ]);
        }

        return response()->json([
            'user' => $resolved['user'] ? new UserResource($resolved['user']) : null,
        ]);
    }

    /**
     * Confirm the current active staff user's password prior to sensitive actions.
     */
    public function reauthenticate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', 'max:255'],
        ]);

        $user = Auth::guard('web')->user();
        $freshUser = $user && $user->exists ? ($user->fresh() ?? $user) : $user;

        if (! $freshUser || ! Hash::check($validated['password'], $freshUser->password)) {
            return response()->json([
                'message' => 'Incorrect password. Please try again.',
                'errors' => [
                    'password' => ['Incorrect password. Please try again.'],
                ],
            ], 422);
        }

        return response()->json(['ok' => true]);
    }

    private function throttleKey(string $email, string $ip): string
    {
        return 'auth-login:'.sha1(strtolower(trim($email)).'|'.$ip);
    }
}
