<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidBackupArchiveException;
use App\Exceptions\SystemRestoreFailedException;
use App\Http\Middleware\EnsureActiveStaff;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\SystemBackupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SystemBackupController extends Controller
{
    /**
     * Trigger an automatic backup only when due (active staff dashboard fallback; minimal response).
     */
    public function autoCheck(SystemBackupService $service): JsonResponse
    {
        $result = $service->runIfDue('system-auto-fallback');

        return response()->json([
            'ran' => (bool) ($result['ran'] ?? false),
            'reason' => (string) ($result['reason'] ?? 'not_due'),
        ]);
    }

    /**
     * List saved system backups, configuration, summary stats, and upload limits (True Admin only).
     */
    public function index(SystemBackupService $service): JsonResponse
    {
        $backups = $service->listBackups();
        $totalBytes = 0;
        $autoCount = 0;
        $manualCount = 0;
        $preRestoreCount = 0;

        foreach ($backups as $backup) {
            $totalBytes += (int) ($backup['sizeBytes'] ?? 0);

            match ($backup['trigger'] ?? null) {
                'auto' => $autoCount++,
                'manual' => $manualCount++,
                'pre-restore' => $preRestoreCount++,
                default => null,
            };
        }

        return response()->json([
            'config' => $service->getSettings(),
            'nextScheduledAt' => $service->getNextScheduledAt(),
            'backups' => $backups,
            'stats' => [
                'totalCount' => count($backups),
                'totalBytes' => $totalBytes,
                'autoCount' => $autoCount,
                'manualCount' => $manualCount,
                'preRestoreCount' => $preRestoreCount,
            ],
            'serverLimits' => [
                'maxUploadBytes' => $service->effectiveUploadLimitBytes(),
            ],
        ]);
    }

    /**
     * Update automatic backup schedule and retention settings (True Admin only).
     */
    public function updateSettings(Request $request, SystemBackupService $service): JsonResponse
    {
        $actor = $this->resolveStaffActor();

        $config = $service->updateSettings(
            $request->only(['enabled', 'frequency', 'runHour', 'retentionCount']),
            $actor->id
        );

        $this->recordActivity(
            $actor,
            'SYSTEM_BACKUP_SETTINGS_UPDATE',
            'backup',
            'System Backup Schedule',
            [
                'enabled' => $config['enabled'],
                'frequency' => $config['frequency'],
                'runHour' => $config['runHour'],
                'retentionCount' => $config['retentionCount'],
            ]
        );

        return response()->json([
            'config' => $config,
            'nextScheduledAt' => $service->getNextScheduledAt(),
        ]);
    }

    /**
     * Create an on-demand manual full-system backup archive (True Admin only).
     */
    public function runNow(SystemBackupService $service): JsonResponse
    {
        $actor = $this->resolveStaffActor();

        try {
            $backup = $service->createBackup('manual', (string) $actor->email, $actor->id);
        } catch (\RuntimeException $e) {
            if ($this->isLockContentionException($e)) {
                return response()->json([
                    'code' => 'backup-in-progress',
                    'message' => $e->getMessage(),
                ], 409);
            }

            throw $e;
        }

        $this->recordActivity(
            $actor,
            'SYSTEM_BACKUP_CREATE',
            $backup['filename'],
            $backup['filename'],
            [
                'trigger' => 'manual',
                'totalRecords' => $backup['totalRecords'] ?? 0,
                'files' => $backup['files'] ?? ['publicCount' => 0, 'privateCount' => 0, 'totalBytes' => 0],
                'sizeBytes' => $backup['sizeBytes'] ?? 0,
            ]
        );

        return response()->json([
            'backup' => $backup,
            'config' => $service->getSettings(),
            'nextScheduledAt' => $service->getNextScheduledAt(),
        ], 201);
    }

    /**
     * Stream a validated private backup archive download to an authenticated True Admin.
     */
    public function download(string $filename, SystemBackupService $service): BinaryFileResponse|JsonResponse
    {
        $actor = $this->resolveStaffActor();

        try {
            $path = $service->resolveBackupPath($filename);
        } catch (\InvalidArgumentException) {
            return response()->json([
                'message' => 'Backup archive not found.',
            ], 404);
        }

        $this->recordActivity(
            $actor,
            'SYSTEM_BACKUP_DOWNLOAD',
            $filename,
            $filename,
            ['filename' => $filename]
        );

        return response()->download($path, $filename, [
            'Content-Type' => 'application/zip',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Inspect and verify either an uploaded .zip archive or a saved server backup (True Admin only).
     */
    public function inspect(Request $request, SystemBackupService $service): JsonResponse
    {
        $source = $this->resolveArchiveSource($request, $service);
        if ($source instanceof JsonResponse) {
            return $source;
        }

        try {
            $inspection = $service->inspectArchive($source['zipPath'], $source['isUploaded']);
        } catch (InvalidBackupArchiveException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'preview' => array_merge(
                ['filename' => $source['sourceLabel']],
                $inspection
            ),
        ]);
    }

    /**
     * Restore the full system from an uploaded .zip or saved server archive after re-authentication (True Admin only).
     */
    public function restore(Request $request, SystemBackupService $service): JsonResponse
    {
        $actor = $this->resolveStaffActor();

        $validated = Validator::make(
            [
                'password' => $request->input('password'),
                'confirmation' => $request->input('confirmation'),
            ],
            [
                'password' => ['required', 'string', 'max:255'],
                'confirmation' => ['required', 'string', 'max:100'],
            ]
        )->validate();

        if (trim($validated['confirmation']) !== 'RESTORE SYSTEM') {
            return response()->json([
                'message' => 'Please type RESTORE SYSTEM to confirm system restore.',
                'errors' => [
                    'confirmation' => ['Please type RESTORE SYSTEM to confirm system restore.'],
                ],
            ], 422);
        }

        if ($mismatch = $this->checkAdminPassword($validated['password'], $actor)) {
            return $mismatch;
        }

        $source = $this->resolveArchiveSource($request, $service);
        if ($source instanceof JsonResponse) {
            return $source;
        }

        $currentSessionId = $request->hasSession() ? $request->session()->getId() : null;

        try {
            $result = $service->restoreFromArchive(
                $source['zipPath'],
                $actor,
                $source['sourceLabel'],
                $source['isUploaded'],
                $currentSessionId
            );
        } catch (InvalidBackupArchiveException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        } catch (SystemRestoreFailedException $e) {
            report($e);

            $hasSafetyBackup = $e->preRestoreFile !== null && $e->preRestoreFile !== '';
            $payload = [
                'message' => $hasSafetyBackup
                    ? 'System restore failed. Your previous data was left intact and a safety backup was saved.'
                    : 'System restore failed. Your previous data was left intact.',
            ];
            if ($hasSafetyBackup) {
                $payload['preRestoreFile'] = $e->preRestoreFile;
            }

            return response()->json($payload, 500);
        } catch (\RuntimeException $e) {
            if ($this->isLockContentionException($e)) {
                return response()->json([
                    'code' => 'backup-in-progress',
                    'message' => $e->getMessage(),
                ], 409);
            }

            throw $e;
        }

        if (! ($result['currentAdminPreserved'] ?? false)) {
            if (Auth::guard('requester')->check()) {
                Auth::guard('requester')->logoutCurrentDevice();
            }

            EnsureActiveStaff::revokeSession($request, false);
        }

        return response()->json([
            'preRestoreFile' => $result['preRestoreFile'],
            'restoredTables' => $result['restoredTables'],
            'restoredFiles' => $result['restoredFiles'],
            'totalRecords' => $result['totalRecords'],
            'currentAdminPreserved' => (bool) $result['currentAdminPreserved'],
        ]);
    }

    /**
     * Permanently delete a stored backup archive after administrator password verification (True Admin only).
     */
    public function destroy(Request $request, string $filename, SystemBackupService $service): JsonResponse
    {
        $actor = $this->resolveStaffActor();

        $validated = Validator::make(
            ['password' => $request->input('password')],
            ['password' => ['required', 'string', 'max:255']]
        )->validate();

        if ($mismatch = $this->checkAdminPassword($validated['password'], $actor)) {
            return $mismatch;
        }

        try {
            $service->deleteBackup($filename);
        } catch (\InvalidArgumentException) {
            return response()->json([
                'message' => 'Backup archive not found.',
            ], 404);
        } catch (\RuntimeException $e) {
            report($e);

            return response()->json([
                'message' => 'Failed to delete backup archive from server storage.',
            ], 500);
        }

        $this->recordActivity(
            $actor,
            'SYSTEM_BACKUP_DELETE',
            $filename,
            $filename,
            ['filename' => $filename]
        );

        return response()->json([
            'deleted' => true,
            'filename' => $filename,
        ]);
    }

    private function resolveStaffActor(): User
    {
        /** @var User|null $user */
        $user = Auth::guard('web')->user();
        if ($user && $user->exists) {
            return $user->fresh() ?? $user;
        }

        abort(401, 'Unauthenticated.');
    }

    private function checkAdminPassword(string $password, User $actor): ?JsonResponse
    {
        if (! Hash::check($password, (string) $actor->password)) {
            return response()->json([
                'message' => 'Incorrect administrator password.',
                'errors' => [
                    'password' => ['Incorrect administrator password.'],
                ],
            ], 422);
        }

        return null;
    }

    /**
     * Resolve either an uploaded .zip archive or a validated server-stored backup filename.
     *
     * @return array{zipPath: string, sourceLabel: string, isUploaded: bool}|JsonResponse
     */
    private function resolveArchiveSource(Request $request, SystemBackupService $service): array|JsonResponse
    {
        $uploadedFile = $request->file('backup');
        $hasUpload = $uploadedFile !== null;
        $rawBackup = $request->exists('backup') ? $request->input('backup') : null;
        $rawFilename = $request->exists('filename') ? $request->input('filename') : null;
        $hasFilename = $rawFilename !== null && $rawFilename !== '';

        if (! $hasUpload && $rawBackup !== null) {
            return response()->json([
                'message' => 'Uploaded backup must be a valid .zip file.',
                'errors' => [
                    'backup' => ['Uploaded backup must be a valid .zip file.'],
                ],
            ], 422);
        }

        if ($hasUpload && $hasFilename) {
            return response()->json([
                'message' => 'Provide either an uploaded backup file or a saved filename, not both.',
                'errors' => [
                    'backup' => ['Provide either an uploaded backup file or a saved filename, not both.'],
                ],
            ], 422);
        }

        if (! $hasUpload && ! $hasFilename) {
            return response()->json([
                'message' => 'Please select a backup file or saved archive.',
                'errors' => [
                    'backup' => ['Please select a backup file or saved archive.'],
                ],
            ], 422);
        }

        if ($hasUpload) {
            Validator::make(
                ['backup' => $uploadedFile],
                ['backup' => ['required', 'file']]
            )->validate();

            if (strtolower((string) $uploadedFile->getClientOriginalExtension()) !== 'zip') {
                return response()->json([
                    'message' => 'Backup file must have a .zip extension.',
                    'errors' => [
                        'backup' => ['Backup file must have a .zip extension.'],
                    ],
                ], 422);
            }

            $realPath = $uploadedFile->getRealPath();
            if (! is_string($realPath) || $realPath === '' || ! is_file($realPath)) {
                return response()->json([
                    'message' => 'Uploaded backup file could not be read.',
                    'errors' => [
                        'backup' => ['Uploaded backup file could not be read.'],
                    ],
                ], 422);
            }

            return [
                'zipPath' => $realPath,
                'sourceLabel' => $uploadedFile->getClientOriginalName() ?: 'uploaded-backup.zip',
                'isUploaded' => true,
            ];
        }

        if (! is_string($rawFilename)) {
            return response()->json([
                'message' => 'Backup filename must be a string.',
                'errors' => [
                    'filename' => ['Backup filename must be a string.'],
                ],
            ], 422);
        }

        $filename = trim($rawFilename);

        try {
            $path = $service->resolveBackupPath($filename);
        } catch (\InvalidArgumentException) {
            return response()->json([
                'message' => 'Backup archive not found.',
            ], 404);
        }

        return [
            'zipPath' => $path,
            'sourceLabel' => $filename,
            'isUploaded' => false,
        ];
    }

    private function isLockContentionException(\RuntimeException $e): bool
    {
        return str_contains(strtolower($e->getMessage()), 'currently in progress');
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function recordActivity(
        User $actor,
        string $action,
        ?string $targetId,
        ?string $targetLabel,
        array $details = []
    ): void {
        $now = now('Asia/Manila');

        ActivityLog::create([
            'actor_user_id' => $actor->id,
            'actor_uid' => Str::substr((string) $actor->id, 0, 64),
            'actor_email' => Str::substr((string) $actor->email, 0, 191),
            'actor_name' => Str::substr((string) ($actor->full_name ?: $actor->email), 0, 191),
            'actor_role' => Str::substr((string) $actor->role, 0, 50),
            'action' => $action,
            'category' => 'Data',
            'target_id' => $targetId !== null ? Str::substr($targetId, 0, 100) : null,
            'target_label' => $targetLabel !== null ? Str::substr($targetLabel, 0, 255) : null,
            'details' => $details,
            'month_key' => $now->format('Y-m'),
            'created_at' => $now,
        ]);
    }
}
