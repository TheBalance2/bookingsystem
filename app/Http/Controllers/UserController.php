<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    /**
     * List all staff accounts sorted with True Administrators first, then by full name.
     */
    public function index(): JsonResponse
    {
        $users = User::query()
            ->orderByRaw("CASE WHEN role = 'admin' THEN 0 ELSE 1 END ASC")
            ->orderByRaw("LOWER(COALESCE(NULLIF(full_name, ''), email)) ASC")
            ->orderBy('id')
            ->get();

        return response()->json([
            'users' => UserResource::collection($users),
        ]);
    }

    /**
     * Create a new Administrator or Facility-In-Charge account in one step.
     */
    public function store(Request $request): JsonResponse
    {
        $input = $this->extractNormalizedInput($request, forUpdate: false);

        $validated = Validator::make($input, [
            'email' => ['required', 'string', 'email', 'max:191', 'unique:users,email'],
            'password' => $this->passwordRules(required: true),
            'lastName' => ['required', 'string', 'max:100'],
            'firstName' => ['required', 'string', 'max:100'],
            'middleInitial' => ['nullable', 'string', 'max:20'],
            'fullName' => ['nullable', 'string', 'max:255'],
            'contactNumber' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'position' => ['required', 'string', 'max:150'],
            'role' => ['required', Rule::in(['admin', 'facility_incharge'])],
            'status' => ['required', Rule::in(['Active', 'Inactive'])],
        ])->validate();

        $middleInitial = $this->normalizeMiddleInitial($validated['middleInitial'] ?? '');
        $fullName = trim((string) ($validated['fullName'] ?? ''))
            ?: $this->formatCombinedName($validated['lastName'], $validated['firstName'], $middleInitial);

        $user = User::create([
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'last_name' => $validated['lastName'],
            'first_name' => $validated['firstName'],
            'middle_initial' => $middleInitial,
            'full_name' => $fullName,
            'contact_number' => $validated['contactNumber'],
            'position' => $validated['position'],
            'role' => $validated['role'],
            'status' => $validated['status'],
            'created_by_user_id' => $request->user()->id,
        ]);

        return response()->json([
            'user' => new UserResource($user),
        ], 201);
    }

    /**
     * Update a staff account's profile, status, role, or optional password with last-admin guards.
     */
    public function update(Request $request, User $user): JsonResponse
    {
        $input = $this->extractNormalizedInput($request, forUpdate: true);

        $validated = Validator::make($input, [
            'email' => ['sometimes', 'required', 'string', 'email', 'max:191', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => array_merge(['sometimes'], $this->passwordRules(required: false)),
            'lastName' => ['sometimes', 'required', 'string', 'max:100'],
            'firstName' => ['sometimes', 'required', 'string', 'max:100'],
            'middleInitial' => ['sometimes', 'nullable', 'string', 'max:20'],
            'fullName' => ['sometimes', 'nullable', 'string', 'max:255'],
            'contactNumber' => ['sometimes', 'required', 'string', 'regex:/^09\d{9}$/'],
            'position' => ['sometimes', 'required', 'string', 'max:150'],
            'role' => ['sometimes', 'required', Rule::in(['admin', 'facility_incharge'])],
            'status' => ['sometimes', 'required', Rule::in(['Active', 'Inactive'])],
        ])->validate();

        $actorId = (int) $request->user()->id;

        return DB::transaction(function () use ($user, $validated, $actorId): JsonResponse {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            $nextRole = $validated['role'] ?? $lockedUser->role;
            $nextStatus = $validated['status'] ?? $lockedUser->status;

            if ((int) $lockedUser->id === $actorId && $nextStatus === 'Inactive') {
                return response()->json([
                    'message' => 'You cannot deactivate your own Administrator account.',
                ], 422);
            }

            if ((int) $lockedUser->id === $actorId && $nextRole !== 'admin') {
                return response()->json([
                    'message' => 'You cannot downgrade your own Administrator role.',
                ], 422);
            }

            if (
                $lockedUser->role === 'admin'
                && $lockedUser->status === 'Active'
                && ($nextStatus !== 'Active' || $nextRole !== 'admin')
                && $this->countOtherActiveAdmins($lockedUser->id) === 0
            ) {
                return response()->json([
                    'message' => 'Cannot deactivate or downgrade the last active Administrator account.',
                ], 422);
            }

            $attributes = $this->buildUpdateAttributes($lockedUser, $validated);
            $lockedUser->forceFill($attributes)->save();

            return response()->json([
                'user' => new UserResource($lockedUser->fresh()),
            ]);
        });
    }

    /**
     * Directly reset a staff user's password after re-authenticating the acting Administrator.
     */
    public function resetPassword(Request $request, User $user): JsonResponse
    {
        $rawAdminPassword = $request->input('adminPassword', $request->input('admin_password'));
        $rawNewPassword = $request->input('newPassword', $request->input('new_password'));

        $validated = Validator::make(
            [
                'adminPassword' => $rawAdminPassword,
                'newPassword' => $rawNewPassword,
            ],
            [
                'adminPassword' => ['required', 'string'],
                'newPassword' => $this->passwordRules(required: true),
            ]
        )->validate();

        $actor = $request->user();
        $freshActor = $actor->exists ? ($actor->fresh() ?? $actor) : $actor;

        if (! Hash::check($validated['adminPassword'], $freshActor->password)) {
            return response()->json([
                'message' => 'Administrator password is incorrect.',
                'errors' => [
                    'adminPassword' => ['Administrator password is incorrect.'],
                ],
            ], 422);
        }

        DB::transaction(function () use ($user, $freshActor, $validated): void {
            $user->forceFill([
                'password' => Hash::make($validated['newPassword']),
            ])->save();

            $actorName = Str::substr($freshActor->full_name ?: $freshActor->email, 0, 191);
            $rawTargetLabel = $user->full_name ? "{$user->full_name} ({$user->email})" : $user->email;

            ActivityLog::create([
                'actor_user_id' => $freshActor->id,
                'actor_uid' => (string) $freshActor->id,
                'actor_email' => $freshActor->email,
                'actor_name' => $actorName,
                'actor_role' => $freshActor->role,
                'action' => 'ACCOUNT_PASSWORD_RESET',
                'category' => 'Account',
                'target_id' => (string) $user->id,
                'target_label' => Str::substr($rawTargetLabel, 0, 255),
                'details' => [
                    'email' => $user->email,
                    'resetBy' => $freshActor->email,
                ],
                'month_key' => now()->format('Y-m'),
                'created_at' => now(),
            ]);
        });

        return response()->json(['ok' => true]);
    }

    /**
     * Permanently remove a staff account unless it is the current user or the last active Admin.
     */
    public function destroy(Request $request, User $user): JsonResponse
    {
        $actorId = (int) $request->user()->id;

        return DB::transaction(function () use ($user, $actorId): JsonResponse {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedUser->id === $actorId) {
                return response()->json([
                    'message' => 'You cannot delete your own Administrator account.',
                ], 422);
            }

            if (
                $lockedUser->role === 'admin'
                && $lockedUser->status === 'Active'
                && $this->countOtherActiveAdmins($lockedUser->id) === 0
            ) {
                return response()->json([
                    'message' => 'Cannot remove the last active Administrator account.',
                ], 422);
            }

            $lockedUser->delete();

            return response()->json(['ok' => true]);
        });
    }

    /**
     * @return list<string>
     */
    private function passwordRules(bool $required): array
    {
        $rules = ['string', 'min:8', 'regex:/[A-Za-z]/', 'regex:/\d/'];

        if ($required) {
            array_unshift($rules, 'required');
        }

        return $rules;
    }

    /**
     * Extract and normalize camelCase or snake_case request inputs for user creation/updates.
     *
     * @return array<string, mixed>
     */
    private function extractNormalizedInput(Request $request, bool $forUpdate): array
    {
        $aliases = [
            'email' => ['email'],
            'password' => ['password'],
            'lastName' => ['lastName', 'last_name'],
            'firstName' => ['firstName', 'first_name'],
            'middleInitial' => ['middleInitial', 'middle_initial'],
            'fullName' => ['fullName', 'full_name'],
            'contactNumber' => ['contactNumber', 'contact_number'],
            'position' => ['position'],
            'role' => ['role'],
            'status' => ['status'],
        ];

        $input = [];
        foreach ($aliases as $canonical => $keys) {
            $matched = false;
            $rawValue = null;
            foreach ($keys as $key) {
                if ($request->exists($key)) {
                    $matched = true;
                    $rawValue = $request->input($key);
                    break;
                }
            }

            if (! $matched) {
                if (! $forUpdate && $canonical === 'status') {
                    $input['status'] = 'Active';
                }

                continue;
            }

            if ($canonical === 'password') {
                if ($forUpdate && ($rawValue === null || $rawValue === '')) {
                    continue;
                }
                $input['password'] = $rawValue;

                continue;
            }

            if ($canonical === 'email') {
                $input['email'] = is_string($rawValue) ? strtolower(trim($rawValue)) : $rawValue;

                continue;
            }

            if (in_array($canonical, ['lastName', 'firstName', 'middleInitial', 'fullName', 'contactNumber', 'position'], true)) {
                $input[$canonical] = is_string($rawValue) ? trim($rawValue) : $rawValue;

                continue;
            }

            if ($canonical === 'status' && ($rawValue === null || $rawValue === '')) {
                if (! $forUpdate) {
                    $input['status'] = 'Active';
                }

                continue;
            }

            $input[$canonical] = $rawValue;
        }

        return $input;
    }

    /**
     * Build database column updates for a validated partial or full user update payload.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function buildUpdateAttributes(User $user, array $validated): array
    {
        $attributes = [];
        $directMap = [
            'email' => 'email',
            'lastName' => 'last_name',
            'firstName' => 'first_name',
            'contactNumber' => 'contact_number',
            'position' => 'position',
            'role' => 'role',
            'status' => 'status',
        ];

        foreach ($directMap as $inputKey => $column) {
            if (array_key_exists($inputKey, $validated)) {
                $attributes[$column] = $validated[$inputKey];
            }
        }

        if (array_key_exists('middleInitial', $validated)) {
            $attributes['middle_initial'] = $this->normalizeMiddleInitial($validated['middleInitial'] ?? '');
        }

        $hasNamePartChange = array_key_exists('lastName', $validated)
            || array_key_exists('firstName', $validated)
            || array_key_exists('middleInitial', $validated);

        if ($hasNamePartChange) {
            $lastName = $attributes['last_name'] ?? $user->last_name;
            $firstName = $attributes['first_name'] ?? $user->first_name;
            $middleInitial = $attributes['middle_initial'] ?? $user->middle_initial;
            $explicitFullName = trim((string) ($validated['fullName'] ?? ''));
            $attributes['full_name'] = $explicitFullName !== ''
                ? $explicitFullName
                : $this->formatCombinedName($lastName, $firstName, $middleInitial);
        } elseif (! empty($validated['fullName'])) {
            $attributes['full_name'] = $validated['fullName'];
        }

        if (! empty($validated['password'])) {
            $attributes['password'] = Hash::make($validated['password']);
        }

        return $attributes;
    }

    private function countOtherActiveAdmins(int $excludedUserId): int
    {
        return User::where('role', 'admin')
            ->where('status', 'Active')
            ->where('id', '!=', $excludedUserId)
            ->lockForUpdate()
            ->count();
    }

    private function normalizeMiddleInitial(?string $value): string
    {
        $cleaned = strtoupper(rtrim(trim((string) $value), '.'));

        if ($cleaned === '' || preg_match('/^(N\/?A|N\.A\.?|NONE|-|\.)$/i', $cleaned) === 1) {
            return 'N/A';
        }

        return $cleaned;
    }

    private function formatCombinedName(string $lastName, string $firstName, string $middleInitial): string
    {
        $last = trim($lastName);
        $first = trim($firstName);
        $mi = $this->normalizeMiddleInitial($middleInitial);

        $miDisplay = $mi === 'N/A' ? '' : ($mi.'.');
        $firstAndMi = trim(implode(' ', array_filter([$first, $miDisplay], fn (string $part) => $part !== '')));

        if ($last !== '' && $firstAndMi !== '') {
            return "{$last}, {$firstAndMi}";
        }

        return $last !== '' ? $last : $firstAndMi;
    }
}
