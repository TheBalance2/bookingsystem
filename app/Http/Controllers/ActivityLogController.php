<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ActivityLogController extends Controller
{
    /**
     * List monthly activity logs newest-first (True Admin only).
     */
    public function index(Request $request): JsonResponse
    {
        $rawMonth = $request->query('month');

        if ($rawMonth === null || $rawMonth === '') {
            $monthKey = now('Asia/Manila')->format('Y-m');
        } else {
            $validated = Validator::make(
                ['month' => $this->trimIfString($rawMonth)],
                ['month' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/']]
            )->validate();
            $monthKey = $validated['month'];
        }

        $logs = ActivityLog::query()
            ->where('month_key', $monthKey)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ActivityLog $log) => [
                'id' => (string) $log->id,
                'actorUid' => (string) $log->actor_uid,
                'actorEmail' => $log->actor_email,
                'actorName' => $log->actor_name,
                'actorRole' => $log->actor_role,
                'action' => $log->action,
                'category' => $log->category,
                'targetId' => $log->target_id ?? '',
                'targetLabel' => $log->target_label ?? '',
                'details' => empty($log->details) ? new \stdClass() : $log->details,
                'monthKey' => $log->month_key,
                'createdAt' => $log->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return response()->json(['logs' => $logs]);
    }

    /**
     * Append an immutable audit log entry with server-stamped authenticated actor fields.
     */
    public function store(Request $request): JsonResponse
    {
        $raw = $this->extractAliasedInputs($request, [
            'action' => ['action'],
            'category' => ['category'],
            'targetId' => ['targetId', 'target_id'],
            'targetLabel' => ['targetLabel', 'target_label'],
            'details' => ['details'],
            'monthKey' => ['monthKey', 'month_key'],
        ]);

        foreach (['action', 'category', 'targetLabel', 'monthKey'] as $field) {
            if (array_key_exists($field, $raw)) {
                $raw[$field] = $this->trimIfString($raw[$field]);
            }
        }

        if (array_key_exists('targetId', $raw)) {
            $raw['targetId'] = is_int($raw['targetId'])
                ? (string) $raw['targetId']
                : $this->trimIfString($raw['targetId']);
        }

        if (! array_key_exists('category', $raw) || $raw['category'] === null || $raw['category'] === '') {
            $raw['category'] = 'General';
        }

        if (! array_key_exists('monthKey', $raw) || $raw['monthKey'] === null || $raw['monthKey'] === '') {
            $raw['monthKey'] = now('Asia/Manila')->format('Y-m');
        }

        $validated = Validator::make($raw, [
            'action' => ['required', 'string', 'max:100'],
            'category' => ['required', 'string', 'max:100'],
            'targetId' => ['sometimes', 'nullable', 'string', 'max:100'],
            'targetLabel' => ['sometimes', 'nullable', 'string'],
            'details' => ['sometimes', 'nullable', 'array'],
            'monthKey' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
        ])->validate();

        $user = $request->user();
        $actorName = Str::substr($user->full_name ?: $user->email, 0, 191);
        $actorEmail = Str::substr($user->email, 0, 191);
        $actorRole = Str::substr($user->role, 0, 50);
        $targetLabel = array_key_exists('targetLabel', $validated) && $validated['targetLabel'] !== null
            ? Str::substr($validated['targetLabel'], 0, 255)
            : null;

        $log = ActivityLog::create([
            'actor_user_id' => $user->id,
            'actor_uid' => (string) $user->id,
            'actor_email' => $actorEmail,
            'actor_name' => $actorName,
            'actor_role' => $actorRole,
            'action' => $validated['action'],
            'category' => $validated['category'],
            'target_id' => $validated['targetId'] ?? null,
            'target_label' => $targetLabel,
            'details' => $validated['details'] ?? [],
            'month_key' => $validated['monthKey'],
            'created_at' => now(),
        ]);

        return response()->json([
            'id' => (string) $log->id,
        ], 201);
    }

    /**
     * Permanently purge all activity logs for a specific YYYY-MM month (True Admin only).
     */
    public function destroy(string $monthKey): JsonResponse
    {
        Validator::make(
            ['monthKey' => $monthKey],
            ['monthKey' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/']]
        )->validate();

        $deletedCount = ActivityLog::query()
            ->where('month_key', $monthKey)
            ->delete();

        return response()->json([
            'deletedCount' => (int) $deletedCount,
        ]);
    }
}
