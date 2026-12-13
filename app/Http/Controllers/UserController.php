<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesAccountInputs;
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
    use HandlesAccountInputs;

    /**
     * List accounts filtered by ?role=staff|requester|all (defaults to staff).
     */
    public function index(Request $request): JsonResponse
    {
        $rawRole = $request->query('role');
        $roleFilter = ($rawRole === null || $rawRole === '')
            ? 'staff'
            : (is_string($rawRole) ? strtolower(trim($rawRole)) : $rawRole);

        $validated = Validator::make(
            ['role' => $roleFilter],
            ['role' => ['required', 'string', Rule::in(['staff', 'requester', 'all'])]]
        )->validate();

        $query = User::query()
            ->orderByRaw("CASE WHEN role = 'admin' THEN 0 WHEN role = 'facility_incharge' THEN 1 ELSE 2 END ASC")
            ->orderByRaw("LOWER(COALESCE(NULLIF(full_name, ''), email)) ASC")
            ->orderBy('id');

        if ($validated['role'] === 'staff') {
            $query->whereIn('role', ['admin', 'facility_incharge']);
        } elseif ($validated['role'] === 'requester') {
            $query->where('role', 'requester')->with('requesterProfile');
        } else {
            $query->with('requesterProfile');
        }

        return response()->json([
            'users' => UserResource::collection($query->get()),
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
            'email_verified_at' => now(),
            'created_by_user_id' => $request->user()->id,
        ]);

        return response()->json([
            'user' => new UserResource($user),
        ], 201);
    }

    /**
     * Update a staff or requester account's profile, status, or optional password with RBAC/last-admin guards.
     */
    public function update(Request $request, User $user): JsonResponse
    {
        $userInput = $this->extractNormalizedInput($request, forUpdate: true);
        $profileInput = $this->extractRequesterProfileInputs($request, includeType: true);
        $input = array_merge($userInput, $profileInput);

        $rules = array_merge([
            'email' => ['sometimes', 'required', 'string', 'email', 'max:191', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => array_merge(['sometimes'], $this->passwordRules(required: false)),
            'lastName' => ['sometimes', 'required', 'string', 'max:100'],
            'firstName' => ['sometimes', 'required', 'string', 'max:100'],
            'middleInitial' => ['sometimes', 'nullable', 'string', 'max:20'],
            'fullName' => ['sometimes', 'nullable', 'string', 'max:255'],
            'contactNumber' => ['sometimes', 'required', 'string', 'regex:/^09\d{9}$/'],
            'position' => ['sometimes', 'required', 'string', 'max:150'],
            'role' => ['sometimes', 'required', Rule::in(['admin', 'facility_incharge', 'requester'])],
            'status' => ['sometimes', 'required', Rule::in(['Active', 'Inactive'])],
        ], $this->requesterProfileRules(includeType: true, typeRequired: false));

        $validated = Validator::make($input, $rules)->validate();

        $actorId = (int) $request->user()->id;

        return DB::transaction(function () use ($user, $validated, $actorId): JsonResponse {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            $nextRole = $validated['role'] ?? $lockedUser->role;
            $nextStatus = $validated['status'] ?? $lockedUser->status;

            if ($lockedUser->isRequester() && $nextRole !== 'requester') {
                return response()->json([
                    'message' => 'Requester accounts cannot be promoted to staff roles.',
                    'errors' => [
                        'role' => ['Requester accounts cannot be promoted to staff roles.'],
                    ],
                ], 422);
            }

            if ($lockedUser->isStaff() && $nextRole === 'requester') {
                return response()->json([
                    'message' => 'Staff accounts cannot be converted to requester accounts.',
                    'errors' => [
                        'role' => ['Staff accounts cannot be converted to requester accounts.'],
                    ],
                ], 422);
            }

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
            if ($attributes !== []) {
                $lockedUser->forceFill($attributes)->save();
            }

            if ($lockedUser->isRequester()) {
                $existingProfile = $lockedUser->requesterProfile()->lockForUpdate()->first();
                $profileAttributes = $this->buildRequesterProfileAttributes($validated, $existingProfile);

                if ($profileAttributes !== []) {
                    if ($existingProfile) {
                        $existingProfile->forceFill($profileAttributes)->save();
                    } else {
                        $lockedUser->requesterProfile()->create(array_merge([
                            'requester_type' => $profileAttributes['requester_type'] ?? 'Internal',
                        ], $profileAttributes));
                    }
                }
            }

            $fresh = $lockedUser->fresh($lockedUser->isRequester() ? ['requesterProfile'] : []);

            return response()->json([
                'user' => new UserResource($fresh),
            ]);
        });
    }

    /**
     * Directly reset a staff or requester user's password after re-authenticating the acting Administrator.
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
                'adminPassword' => ['required', 'string', 'max:255'],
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

            $now = now('Asia/Manila');
            $actorName = Str::substr($freshActor->full_name ?: $freshActor->email, 0, 191);
            $rawTargetLabel = $user->full_name ? "{$user->full_name} ({$user->email})" : $user->email;

            ActivityLog::create([
                'actor_user_id' => $freshActor->id,
                'actor_uid' => (string) $freshActor->id,
                'actor_email' => Str::substr($freshActor->email, 0, 191),
                'actor_name' => $actorName,
                'actor_role' => Str::substr($freshActor->role, 0, 50),
                'action' => 'ACCOUNT_PASSWORD_RESET',
                'category' => 'Account',
                'target_id' => (string) $user->id,
                'target_label' => Str::substr($rawTargetLabel, 0, 255),
                'details' => [
                    'email' => $user->email,
                    'resetBy' => $freshActor->email,
                ],
                'month_key' => $now->format('Y-m'),
                'created_at' => $now,
            ]);
        });

        return response()->json(['ok' => true]);
    }

    /**
     * Permanently remove a staff or requester account unless it is the current user or the last active Admin.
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

            if ($canonical === 'status' && ! $forUpdate && ($rawValue === null || $rawValue === '')) {
                $input['status'] = 'Active';

                continue;
            }

            $input[$canonical] = is_string($rawValue) ? trim($rawValue) : $rawValue;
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

        $resolvedFullName = $this->resolveUpdatedFullName($user, $validated, $attributes);
        if ($resolvedFullName !== null) {
            $attributes['full_name'] = $resolvedFullName;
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
}
