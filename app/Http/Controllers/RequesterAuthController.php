<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesAccountInputs;
use App\Http\Middleware\EnsureActiveRequester;
use App\Http\Resources\RequesterResource;
use App\Mail\RequesterVerificationMail;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Support\GuardSessionAuthorizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator as ValidationValidator;

class RequesterAuthController extends Controller
{
    use HandlesAccountInputs;

    private const MAX_LOGIN_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    private const VERIFICATION_LINK_TTL_MINUTES = 60;

    private const RESEND_COOLDOWN_SECONDS = 60;

    /**
     * Self-register an Internal or External requester account with its 1:1 requester_profiles record.
     */
    public function register(Request $request): JsonResponse
    {
        $userInputs = $this->extractAliasedInputs($request, [
            'email' => ['email'],
            'password' => ['password'],
            'passwordConfirmation' => ['passwordConfirmation', 'password_confirmation'],
            'firstName' => ['firstName', 'first_name'],
            'lastName' => ['lastName', 'last_name'],
            'middleInitial' => ['middleInitial', 'middle_initial'],
            'fullName' => ['fullName', 'full_name'],
            'contactNumber' => ['contactNumber', 'contact_number'],
            'position' => ['position'],
        ]);

        if (array_key_exists('email', $userInputs) && is_string($userInputs['email'])) {
            $userInputs['email'] = strtolower(trim($userInputs['email']));
        }

        foreach (['firstName', 'lastName', 'middleInitial', 'fullName', 'contactNumber', 'position'] as $field) {
            if (array_key_exists($field, $userInputs)) {
                $userInputs[$field] = $this->trimIfString($userInputs[$field]);
            }
        }

        $profileInputs = $this->extractRequesterProfileInputs($request, includeType: true);
        $input = array_merge($userInputs, $profileInputs);

        $rules = array_merge([
            'email' => ['required', 'string', 'email', 'max:191', 'unique:users,email'],
            'password' => $this->passwordRules(required: true),
            'passwordConfirmation' => ['required', 'string', 'max:255', 'same:password'],
            'firstName' => ['required', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'middleInitial' => ['nullable', 'string', 'max:20'],
            'fullName' => ['nullable', 'string', 'max:255'],
            'contactNumber' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'position' => ['sometimes', 'nullable', 'string', 'max:150'],
        ], $this->requesterProfileRules(includeType: true, typeRequired: true));

        $validator = Validator::make($input, $rules);
        $validator->after(function (ValidationValidator $v) use ($input): void {
            if ($v->errors()->has('email') || $v->errors()->has('requesterType')) {
                return;
            }

            $requesterType = $input['requesterType'] ?? null;
            $email = $input['email'] ?? null;
            $testingMode = (bool) (Setting::getValue('system', ['testingMode' => true])['testingMode'] ?? true);

            if (
                ! $testingMode
                && $requesterType === 'Internal'
                && is_string($email)
                && preg_match('/^[^\s@]+@(sic\.edu\.ph|gmail\.com)$/i', $email) !== 1
            ) {
                $v->errors()->add('email', 'Internal requester accounts must use an @sic.edu.ph or @gmail.com email address.');
            }
        });

        $validated = $validator->validate();

        $middleInitial = $this->normalizeMiddleInitial($validated['middleInitial'] ?? '');
        $fullName = trim((string) ($validated['fullName'] ?? ''))
            ?: $this->formatCombinedName($validated['lastName'], $validated['firstName'], $middleInitial);
        $position = trim((string) ($validated['position'] ?? ''))
            ?: ($validated['requesterType'] === 'Internal' ? 'Internal Requester' : 'External Requester');

        $profileAttributes = $this->buildRequesterProfileAttributes($validated);

        $user = DB::transaction(function () use ($validated, $middleInitial, $fullName, $position, $profileAttributes): User {
            $now = now('Asia/Manila');

            $user = User::create([
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'last_name' => $validated['lastName'],
                'first_name' => $validated['firstName'],
                'middle_initial' => $middleInitial,
                'full_name' => $fullName,
                'contact_number' => $validated['contactNumber'],
                'position' => $position,
                'role' => 'requester',
                'status' => 'Active',
                'email_verified_at' => null,
                'last_login_at' => null,
            ]);

            $user->requesterProfile()->create(array_merge([
                'requester_type' => $validated['requesterType'],
            ], $profileAttributes));

            $actorName = Str::substr($user->full_name ?: $user->email, 0, 191);
            $rawTargetLabel = $user->full_name ? "{$user->full_name} ({$user->email})" : $user->email;

            ActivityLog::create([
                'actor_user_id' => $user->id,
                'actor_uid' => (string) $user->id,
                'actor_email' => Str::substr($user->email, 0, 191),
                'actor_name' => $actorName,
                'actor_role' => 'requester',
                'action' => 'REQUESTER_REGISTERED',
                'category' => 'Account',
                'target_id' => (string) $user->id,
                'target_label' => Str::substr($rawTargetLabel, 0, 255),
                'details' => [
                    'email' => $user->email,
                    'requesterType' => $validated['requesterType'],
                ],
                'month_key' => $now->format('Y-m'),
                'created_at' => $now,
            ]);

            return $user;
        });

        $emailSent = $this->sendVerificationEmail($user);
        $user->load('requesterProfile');

        return response()->json([
            'requiresVerification' => true,
            'emailSent' => $emailSent,
            'message' => $emailSent
                ? 'Registration successful! Please check your email inbox (and spam folder) and click the verification link before signing in.'
                : 'Registration successful! We could not send the verification email right now. Please click Resend Verification Email shortly.',
            'user' => new RequesterResource($user),
        ], 201);
    }

    /**
     * Authenticate a requester account via Laravel's isolated requester session guard.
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

        if (! $user->isRequester()) {
            return response()->json([
                'code' => 'requester-role-required',
                'message' => 'Staff accounts must sign in through the Staff Portal.',
            ], 403);
        }

        if (! $user->isActive()) {
            if (Auth::guard('requester')->check()) {
                EnsureActiveRequester::revokeSession($request, true);
            }

            return response()->json([
                'code' => 'account-inactive',
                'message' => 'Your account has been deactivated. Please contact the Administrator.',
            ], 403);
        }

        if (! $user->hasVerifiedEmail()) {
            if (Auth::guard('requester')->check()) {
                EnsureActiveRequester::revokeSession($request, true);
            }

            return response()->json([
                'code' => 'email-unverified',
                'email' => $user->email,
                'message' => 'Please verify your email address before signing in. Check your inbox (and spam folder) or click Resend Verification Email.',
            ], 403);
        }

        RateLimiter::clear($throttleKey);
        Auth::guard('requester')->login($user);

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $user->load('requesterProfile');

        return response()->json([
            'user' => new RequesterResource($user),
        ]);
    }

    /**
     * End the active requester session cleanly without invalidating an active staff session.
     */
    public function logout(Request $request): JsonResponse
    {
        EnsureActiveRequester::revokeSession($request, Auth::guard('requester')->user() !== null);

        return response()->json(['ok' => true]);
    }

    /**
     * Return the currently authenticated active requester profile, revoking inactive/deleted sessions.
     */
    public function me(Request $request): JsonResponse
    {
        $resolved = GuardSessionAuthorizer::resolveMeUser(
            $request,
            guardName: 'requester',
            otherGuardName: 'web',
            roleCheck: fn (User $user): bool => $user->isRequester(),
            relations: ['requesterProfile']
        );

        if ($resolved['revoked']) {
            return response()->json([
                'user' => null,
                'revoked' => true,
            ]);
        }

        if ($resolved['user'] && ! $resolved['user']->hasVerifiedEmail()) {
            EnsureActiveRequester::revokeSession($request, true);

            return response()->json([
                'user' => null,
            ]);
        }

        return response()->json([
            'user' => $resolved['user'] ? new RequesterResource($resolved['user']) : null,
        ]);
    }

    /**
     * Verify a requester's email address using an HMAC-signed temporary URL.
     * Never auto-logs in on GET so email link-preview scanners cannot open a session.
     */
    public function verifyEmail(Request $request, string $id, string $hash): RedirectResponse
    {
        if (! $request->hasValidSignature()) {
            return redirect()->to(url('/portal?verified=expired'));
        }

        $user = User::find((int) $id);
        if (! $user || ! $user->isRequester() || ! $user->isActive()) {
            return redirect()->to(url('/portal?verified=expired'));
        }

        if (! hash_equals(sha1($user->email), (string) $hash)) {
            return redirect()->to(url('/portal?verified=expired'));
        }

        if ($user->hasVerifiedEmail()) {
            return redirect()->to(url('/portal?verified=already'));
        }

        DB::transaction(function () use ($user): void {
            $locked = User::whereKey($user->id)->lockForUpdate()->first();
            if (! $locked || $locked->hasVerifiedEmail()) {
                return;
            }

            $now = now('Asia/Manila');
            $locked->forceFill(['email_verified_at' => $now])->save();

            $actorName = Str::substr($locked->full_name ?: $locked->email, 0, 191);
            $rawTargetLabel = $locked->full_name ? "{$locked->full_name} ({$locked->email})" : $locked->email;

            ActivityLog::create([
                'actor_user_id' => $locked->id,
                'actor_uid' => (string) $locked->id,
                'actor_email' => Str::substr($locked->email, 0, 191),
                'actor_name' => $actorName,
                'actor_role' => 'requester',
                'action' => 'REQUESTER_EMAIL_VERIFIED',
                'category' => 'Account',
                'target_id' => (string) $locked->id,
                'target_label' => Str::substr($rawTargetLabel, 0, 255),
                'details' => [
                    'email' => $locked->email,
                ],
                'month_key' => $now->format('Y-m'),
                'created_at' => $now,
            ]);
        });

        return redirect()->to(url('/portal?verified=1'));
    }

    /**
     * Re-send a fresh signed verification email for an unverified requester account (anti-enumeration safe).
     */
    public function resendVerification(Request $request): JsonResponse
    {
        $rawEmail = $request->input('email');
        $normalizedEmail = is_string($rawEmail) ? strtolower(trim($rawEmail)) : $rawEmail;

        $validated = Validator::make(
            ['email' => $normalizedEmail],
            ['email' => ['required', 'string', 'email', 'max:191']]
        )->validate();

        $resendKey = 'requester-verify-resend:'.sha1($validated['email']);
        if (RateLimiter::tooManyAttempts($resendKey, 1)) {
            return response()->json([
                'code' => 'auth/too-many-requests',
                'message' => 'Please wait a moment before requesting another verification email.',
                'retryAfterSeconds' => max(1, RateLimiter::availableIn($resendKey)),
            ], 429);
        }

        RateLimiter::hit($resendKey, self::RESEND_COOLDOWN_SECONDS);

        $user = User::where('email', $validated['email'])->first();
        if ($user && $user->isRequester() && $user->isActive() && ! $user->hasVerifiedEmail()) {
            $sent = $this->sendVerificationEmail($user);
            if (! $sent) {
                RateLimiter::clear($resendKey);

                return response()->json([
                    'code' => 'mail-send-failed',
                    'message' => 'Unable to send the verification email right now. Please try again in a minute or contact the Facility-In-Charge.',
                ], 503);
            }
        }

        return response()->json([
            'ok' => true,
            'message' => 'If an unverified account exists for that email address, a fresh verification link has been sent. Please check your inbox and spam folder.',
        ]);
    }

    /**
     * Update the authenticated requester's contact, profile defaults, and optional password.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $requester = Auth::guard('requester')->user();

        $userInputs = $this->extractAliasedInputs($request, [
            'firstName' => ['firstName', 'first_name'],
            'lastName' => ['lastName', 'last_name'],
            'middleInitial' => ['middleInitial', 'middle_initial'],
            'fullName' => ['fullName', 'full_name'],
            'contactNumber' => ['contactNumber', 'contact_number'],
            'position' => ['position'],
            'password' => ['password', 'newPassword', 'new_password'],
            'passwordConfirmation' => ['passwordConfirmation', 'password_confirmation', 'newPasswordConfirmation'],
            'currentPassword' => ['currentPassword', 'current_password'],
        ]);

        foreach (['firstName', 'lastName', 'middleInitial', 'fullName', 'contactNumber', 'position'] as $field) {
            if (array_key_exists($field, $userInputs)) {
                $userInputs[$field] = $this->trimIfString($userInputs[$field]);
            }
        }

        $wantsPasswordChange = array_key_exists('password', $userInputs)
            && $userInputs['password'] !== null
            && $userInputs['password'] !== '';

        if (! $wantsPasswordChange) {
            unset($userInputs['password'], $userInputs['passwordConfirmation'], $userInputs['currentPassword']);
        }

        $profileInputs = $this->extractRequesterProfileInputs($request, includeType: false);
        $input = array_merge($userInputs, $profileInputs);

        $rules = array_merge([
            'firstName' => ['sometimes', 'required', 'string', 'max:100'],
            'lastName' => ['sometimes', 'required', 'string', 'max:100'],
            'middleInitial' => ['sometimes', 'nullable', 'string', 'max:20'],
            'fullName' => ['sometimes', 'nullable', 'string', 'max:255'],
            'contactNumber' => ['sometimes', 'required', 'string', 'regex:/^09\d{9}$/'],
            'position' => ['sometimes', 'nullable', 'string', 'max:150'],
        ], $this->requesterProfileRules(includeType: false));

        if ($wantsPasswordChange) {
            $rules['currentPassword'] = ['required', 'string', 'max:255'];
            $rules['password'] = $this->passwordRules(required: true);
            if (array_key_exists('passwordConfirmation', $input)) {
                $rules['passwordConfirmation'] = ['required', 'string', 'max:255', 'same:password'];
            }
        }

        $validated = Validator::make($input, $rules)->validate();

        return DB::transaction(function () use ($requester, $validated, $wantsPasswordChange): JsonResponse {
            $lockedUser = User::whereKey($requester->id)->lockForUpdate()->firstOrFail();

            if ($wantsPasswordChange && ! Hash::check($validated['currentPassword'], $lockedUser->password)) {
                return response()->json([
                    'message' => 'Current password is incorrect.',
                    'errors' => [
                        'currentPassword' => ['Current password is incorrect.'],
                    ],
                ], 422);
            }

            $userAttributes = [];
            foreach ([
                'firstName' => 'first_name',
                'lastName' => 'last_name',
                'contactNumber' => 'contact_number',
            ] as $key => $column) {
                if (array_key_exists($key, $validated)) {
                    $userAttributes[$column] = $validated[$key];
                }
            }

            if (array_key_exists('position', $validated)) {
                $trimmedPos = trim((string) ($validated['position'] ?? ''));
                if ($trimmedPos !== '') {
                    $userAttributes['position'] = $trimmedPos;
                }
            }

            if (array_key_exists('middleInitial', $validated)) {
                $userAttributes['middle_initial'] = $this->normalizeMiddleInitial($validated['middleInitial'] ?? '');
            }

            $resolvedFullName = $this->resolveUpdatedFullName($lockedUser, $validated, $userAttributes);
            if ($resolvedFullName !== null) {
                $userAttributes['full_name'] = $resolvedFullName;
            }

            if ($wantsPasswordChange) {
                $userAttributes['password'] = Hash::make($validated['password']);
            }

            if ($userAttributes !== []) {
                $lockedUser->forceFill($userAttributes)->save();
            }

            $existingProfile = $lockedUser->requesterProfile()->lockForUpdate()->first();
            $profileAttributes = $this->buildRequesterProfileAttributes($validated, $existingProfile);

            if ($profileAttributes !== []) {
                if ($existingProfile) {
                    $existingProfile->forceFill($profileAttributes)->save();
                } else {
                    $lockedUser->requesterProfile()->create(array_merge([
                        'requester_type' => 'Internal',
                    ], $profileAttributes));
                }
            }

            return response()->json([
                'user' => new RequesterResource($lockedUser->fresh(['requesterProfile'])),
            ]);
        });
    }

    private function sendVerificationEmail(User $user): bool
    {
        try {
            $verificationUrl = URL::temporarySignedRoute(
                'requester.verify-email',
                now()->addMinutes(self::VERIFICATION_LINK_TTL_MINUTES),
                [
                    'id' => $user->id,
                    'hash' => sha1($user->email),
                ]
            );

            $signatories = Setting::getValue('signatories', []);
            $rawContact = is_array($signatories)
                ? trim((string) ($signatories['ficContactEmail'] ?? $signatories['contactEmail'] ?? ''))
                : '';
            $contactEmail = $rawContact !== '' ? $rawContact : 'rgantalao@sic.edu.ph';

            Mail::to($user->email)->send(new RequesterVerificationMail(
                recipientName: $user->full_name ?: $user->first_name ?: 'Requester',
                recipientEmail: $user->email,
                verificationUrl: $verificationUrl,
                expiresInMinutes: self::VERIFICATION_LINK_TTL_MINUTES,
                contactEmail: $contactEmail,
            ));

            return true;
        } catch (\Throwable $e) {
            Log::warning('Failed to send requester verification email', [
                'user_id' => $user->id,
                'email' => $user->email,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function throttleKey(string $email, string $ip): string
    {
        return 'requester-login:'.sha1(strtolower(trim($email)).'|'.$ip);
    }
}
