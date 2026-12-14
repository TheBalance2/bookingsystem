<?php

namespace App\Services;

use App\Exceptions\InvalidBackupArchiveException;
use App\Exceptions\SystemRestoreFailedException;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use ZipArchive;

class SystemBackupService
{
    public const FORMAT = 'SIC_SYSTEM_BACKUP_V1';

    public const SCHEMA_VERSION = 1;

    public const BACKUP_DIR = 'backups';

    public const CORE_TABLES = [
        'users',
        'departments',
        'facilities',
        'facility_images',
        'classrooms',
        'vehicles',
        'drivers',
        'equipments',
        'requester_profiles',
        'bookings',
        'booking_vehicles',
        'booking_equipments',
        'settings',
        'activity_logs',
    ];

    public const FILENAME_REGEX = '/^SIC_System_Backup_(auto|manual|pre-restore)_\d{4}-\d{2}-\d{2}_\d{6}(?:_\d{2})?\.zip$/';

    public const LOCK_KEY = 'sic:system-backup-lock';

    public const RESTORE_FLAG_KEY = 'sic:restore-in-progress';

    public const MAX_UPLOAD_BYTES = 52428800; // 50 MB

    public const MAX_UPLOAD_UNCOMPRESSED_BYTES = 209715200; // 200 MB

    public const MAX_LOCAL_ARCHIVE_BYTES = 536870912; // 512 MB

    public const MAX_LOCAL_UNCOMPRESSED_BYTES = 1073741824; // 1 GB

    public const MAX_MANIFEST_BYTES = 16777216; // 16 MB

    private const SETTING_KEY = 'backup';

    private const DEFAULT_TIMEZONE = 'Asia/Manila';

    private const FAILURE_COOLDOWN_MINUTES = 60;

    private const VALID_TRIGGERS = ['auto', 'manual', 'pre-restore'];

    private const VALID_FREQUENCIES = ['daily', 'weekly'];

    private const STREAM_CHUNK_BYTES = 65536;

    private const INSERT_CHUNK_SIZE = 200;

    private const PUBLIC_FACILITY_ENTRY_REGEX = '#^files/public/facilities/([A-Za-z0-9._-]+)\z#';

    private const PRIVATE_FILE_ENTRY_REGEX = '#^files/private/(receipts|letters_of_intent)/([A-Za-z0-9._-]+)\z#';

    /**
     * Allowlisted source directories outside backups/ that are included in archives.
     *
     * @var list<array{disk: string, directory: string, zipPrefix: string, bucket: 'public'|'private'}>
     */
    private const FILE_SOURCES = [
        [
            'disk' => 'public',
            'directory' => 'facilities',
            'zipPrefix' => 'files/public/facilities',
            'bucket' => 'public',
        ],
        [
            'disk' => 'local',
            'directory' => 'receipts',
            'zipPrefix' => 'files/private/receipts',
            'bucket' => 'private',
        ],
        [
            'disk' => 'local',
            'directory' => 'letters_of_intent',
            'zipPrefix' => 'files/private/letters_of_intent',
            'bucket' => 'private',
        ],
    ];

    /**
     * Return the full backup settings merged with safe defaults.
     *
     * @return array{
     *     enabled: bool,
     *     frequency: string,
     *     runHour: int,
     *     retentionCount: int,
     *     lastAutoRunAt: ?string,
     *     lastAutoAttemptAt: ?string,
     *     lastAutoStatus: ?string,
     *     lastAutoError: ?string,
     *     lastBackupAt: ?string,
     *     lastBackupTrigger: ?string,
     *     lastBackupFile: ?string
     * }
     */
    public function getSettings(): array
    {
        return $this->normalizeSettings(Setting::getValue(self::SETTING_KEY, []));
    }

    /**
     * Validate and persist editable backup schedule settings while preserving tracking fields.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateSettings(array $input, ?int $userId = null): array
    {
        $payload = [];

        if (array_key_exists('enabled', $input)) {
            $payload['enabled'] = $input['enabled'];
        }
        if (array_key_exists('frequency', $input)) {
            $payload['frequency'] = is_string($input['frequency'])
                ? strtolower(trim($input['frequency']))
                : $input['frequency'];
        }
        if (array_key_exists('runHour', $input)) {
            $payload['runHour'] = $this->rejectBooleanForInteger($input['runHour']);
        }
        if (array_key_exists('retentionCount', $input)) {
            $payload['retentionCount'] = $this->rejectBooleanForInteger($input['retentionCount']);
        }

        $validated = Validator::make($payload, [
            'enabled' => ['sometimes', 'required', 'boolean'],
            'frequency' => ['sometimes', 'required', 'string', 'in:daily,weekly'],
            'runHour' => ['sometimes', 'required', 'integer', 'min:0', 'max:23'],
            'retentionCount' => ['sometimes', 'required', 'integer', 'min:1', 'max:90'],
        ])->validate();

        $next = $this->getSettings();

        if (array_key_exists('enabled', $validated)) {
            $next['enabled'] = (bool) $validated['enabled'];
        }
        if (array_key_exists('frequency', $validated)) {
            $next['frequency'] = (string) $validated['frequency'];
        }
        if (array_key_exists('runHour', $validated)) {
            $next['runHour'] = (int) $validated['runHour'];
        }
        if (array_key_exists('retentionCount', $validated)) {
            $next['retentionCount'] = (int) $validated['retentionCount'];
        }

        $normalized = $this->normalizeSettings($next);
        Setting::putValue(self::SETTING_KEY, $normalized, $userId);

        return $normalized;
    }

    /**
     * Determine whether an automatic backup is due as of the given timestamp.
     *
     * @return array{due: bool, reason: 'due'|'disabled'|'cooldown'|'not_due', slot: ?string}
     */
    public function isAutoBackupDue(?Carbon $now = null): array
    {
        $settings = $this->getSettings();

        if (! $settings['enabled']) {
            return [
                'due' => false,
                'reason' => 'disabled',
                'slot' => null,
            ];
        }

        $tz = $this->timezone();
        $current = $this->nowInTimezone($now, $tz);
        $slot = $this->mostRecentScheduledSlot($settings, $current);
        $slotIso = $slot->toIso8601String();

        if ($settings['lastAutoStatus'] === 'failed' && $settings['lastAutoAttemptAt'] !== null) {
            $attemptAt = $this->parseTimestamp($settings['lastAutoAttemptAt'], $tz);
            if ($attemptAt !== null && $current->lt($attemptAt->copy()->addMinutes(self::FAILURE_COOLDOWN_MINUTES))) {
                return [
                    'due' => false,
                    'reason' => 'cooldown',
                    'slot' => $slotIso,
                ];
            }
        }

        $lastRunAt = $this->parseTimestamp($settings['lastAutoRunAt'], $tz);
        if ($lastRunAt === null || $lastRunAt->lt($slot)) {
            return [
                'due' => true,
                'reason' => 'due',
                'slot' => $slotIso,
            ];
        }

        return [
            'due' => false,
            'reason' => 'not_due',
            'slot' => $slotIso,
        ];
    }

    /**
     * Compute the next upcoming scheduled automatic backup ISO-8601 timestamp, or null when disabled.
     */
    public function getNextScheduledAt(?Carbon $now = null): ?string
    {
        $settings = $this->getSettings();
        if (! $settings['enabled']) {
            return null;
        }

        $tz = $this->timezone();
        $current = $this->nowInTimezone($now, $tz);
        $slot = $this->mostRecentScheduledSlot($settings, $current);

        $next = $settings['frequency'] === 'weekly'
            ? $slot->copy()->addWeek()
            : $slot->copy()->addDay();

        return $next->toIso8601String();
    }

    /**
     * Return the effective upload size cap in bytes bounded by PHP ini limits and MAX_UPLOAD_BYTES.
     */
    public function effectiveUploadLimitBytes(): int
    {
        $candidates = [self::MAX_UPLOAD_BYTES];

        foreach (['upload_max_filesize', 'post_max_size'] as $directive) {
            $parsed = $this->parseIniSizeToBytes(ini_get($directive));
            if ($parsed !== null && $parsed > 0) {
                $candidates[] = $parsed;
            }
        }

        return min($candidates);
    }

    /**
     * Check whether a backup filename strictly matches the allowed archive naming pattern.
     */
    public function isValidFilename(string $filename): bool
    {
        return $filename !== ''
            && ! str_contains($filename, "\0")
            && ! str_contains($filename, "\n")
            && ! str_contains($filename, "\r")
            && preg_match(self::FILENAME_REGEX, $filename) === 1;
    }

    /**
     * Resolve and verify the absolute path to an existing archive on the private local disk.
     *
     * @throws \InvalidArgumentException
     */
    public function resolveBackupPath(string $filename): string
    {
        if (! $this->isValidFilename($filename)) {
            throw new \InvalidArgumentException('Invalid backup filename.');
        }

        $relativePath = self::BACKUP_DIR . '/' . $filename;
        $disk = Storage::disk('local');

        if (! $disk->exists($relativePath)) {
            throw new \InvalidArgumentException("Backup file not found: {$filename}");
        }

        return $disk->path($relativePath);
    }

    /**
     * Run an automatic backup only when due, guarded by a non-blocking cache lock and failure cooldown.
     *
     * @return array{
     *     ran: bool,
     *     reason: 'completed'|'disabled'|'not_due'|'cooldown'|'locked'|'failed',
     *     backup: ?array<string, mixed>,
     *     pruned: list<string>,
     *     error: ?string
     * }
     */
    public function runIfDue(string $actor = 'system-scheduler', ?Carbon $now = null): array
    {
        $due = $this->isAutoBackupDue($now);
        if (! $due['due']) {
            return [
                'ran' => false,
                'reason' => $due['reason'],
                'backup' => null,
                'pruned' => [],
                'error' => null,
            ];
        }

        $lock = Cache::lock(self::LOCK_KEY, 300);
        if (! $lock->get()) {
            return [
                'ran' => false,
                'reason' => 'locked',
                'backup' => null,
                'pruned' => [],
                'error' => null,
            ];
        }

        try {
            $recheck = $this->isAutoBackupDue($now);
            if (! $recheck['due']) {
                return [
                    'ran' => false,
                    'reason' => $recheck['reason'],
                    'backup' => null,
                    'pruned' => [],
                    'error' => null,
                ];
            }

            $nowInTz = $this->nowInTimezone($now, $this->timezone());

            try {
                // Lock is already held above; pass acquireLock: false to avoid deadlocking on LOCK_KEY.
                $backup = $this->createBackup('auto', $actor, null, false);
                $pruned = $this->pruneAutoBackups();
                $this->logAutoBackupActivity($backup, count($pruned), $actor, $nowInTz);

                return [
                    'ran' => true,
                    'reason' => 'completed',
                    'backup' => $backup,
                    'pruned' => $pruned,
                    'error' => null,
                ];
            } catch (\Throwable $e) {
                $this->recordAutoBackupFailure($e, $nowInTz);

                return [
                    'ran' => false,
                    'reason' => 'failed',
                    'backup' => null,
                    'pruned' => [],
                    'error' => $e->getMessage(),
                ];
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Record an automatic backup activity log entry.
     *
     * @param  array<string, mixed>  $backup
     */
    public function logAutoBackupActivity(
        array $backup,
        int $prunedCount,
        string $actor = 'system-scheduler',
        ?Carbon $now = null
    ): void {
        $nowInTz = $this->nowInTimezone($now, $this->timezone());
        $filename = (string) ($backup['filename'] ?? '');

        ActivityLog::create([
            'actor_user_id' => null,
            'actor_uid' => 'system',
            'actor_email' => Str::substr($actor, 0, 191),
            'actor_name' => 'Automatic Backup Scheduler',
            'actor_role' => 'system',
            'action' => 'SYSTEM_BACKUP_AUTO',
            'category' => 'Data',
            'target_id' => Str::substr($filename, 0, 100),
            'target_label' => Str::substr($filename, 0, 255),
            'details' => [
                'trigger' => 'auto',
                'totalRecords' => $backup['totalRecords'] ?? 0,
                'files' => $backup['files'] ?? ['publicCount' => 0, 'privateCount' => 0, 'totalBytes' => 0],
                'sizeBytes' => $backup['sizeBytes'] ?? 0,
                'prunedCount' => $prunedCount,
            ],
            'month_key' => $nowInTz->format('Y-m'),
            'created_at' => now(),
        ]);
    }

    /**
     * Create a full-system zip archive of all 14 core tables and allowlisted uploaded files.
     *
     * @return array{
     *     filename: string,
     *     trigger: string,
     *     sizeBytes: int,
     *     createdAt: string,
     *     createdBy: string,
     *     tables: array<string, int>,
     *     files: array{publicCount: int, privateCount: int, totalBytes: int},
     *     totalRecords: int
     * }
     */
    public function createBackup(
        string $trigger,
        string $actorEmail = 'system-scheduler',
        ?int $actorUserId = null,
        bool $acquireLock = true
    ): array {
        if (! in_array($trigger, self::VALID_TRIGGERS, true)) {
            throw new \InvalidArgumentException("Invalid backup trigger: {$trigger}");
        }

        if (! $acquireLock) {
            return $this->performCreateBackup($trigger, $actorEmail, $actorUserId);
        }

        $lock = Cache::lock(self::LOCK_KEY, 300);
        if (! $lock->get()) {
            throw new \RuntimeException('Another backup or restore operation is currently in progress.');
        }

        try {
            return $this->performCreateBackup($trigger, $actorEmail, $actorUserId);
        } finally {
            $lock->release();
        }
    }

    /**
     * List stored backup archives newest-first with manifest metadata or safe filename fallbacks.
     *
     * @return list<array{
     *     filename: string,
     *     trigger: string,
     *     sizeBytes: int,
     *     createdAt: string,
     *     createdBy: ?string,
     *     tables: array<string, int>,
     *     files: array{publicCount: int, privateCount: int, totalBytes: int},
     *     totalRecords: int
     * }>
     */
    public function listBackups(): array
    {
        $disk = Storage::disk('local');
        if (! $disk->exists(self::BACKUP_DIR)) {
            return [];
        }

        $items = [];
        foreach ($disk->files(self::BACKUP_DIR) as $relativePath) {
            $filename = basename($relativePath);
            if (! $this->isValidFilename($filename)) {
                continue;
            }

            $items[] = $this->readBackupMetadata($disk->path($relativePath), $filename);
        }

        $tz = $this->timezone();
        usort($items, function (array $a, array $b) use ($tz): int {
            $tsA = $this->parseTimestamp($a['createdAt'], $tz)?->getTimestamp() ?? 0;
            $tsB = $this->parseTimestamp($b['createdAt'], $tz)?->getTimestamp() ?? 0;

            if ($tsA !== $tsB) {
                return $tsB <=> $tsA;
            }

            return $this->filenameSortKey($b['filename']) <=> $this->filenameSortKey($a['filename']);
        });

        return $items;
    }

    /**
     * Prune oldest automatic backups beyond retentionCount while preserving manual and pre-restore archives.
     *
     * @return list<string>
     */
    public function pruneAutoBackups(?int $retentionCount = null): array
    {
        $keep = max(1, $retentionCount ?? (int) $this->getSettings()['retentionCount']);
        $disk = Storage::disk('local');
        $deleted = [];

        $autoBackups = array_values(array_filter(
            $this->listBackups(),
            static fn (array $backup): bool => ($backup['trigger'] ?? null) === 'auto'
        ));

        foreach (array_slice($autoBackups, $keep) as $expired) {
            $filename = $expired['filename'];
            if ($disk->delete(self::BACKUP_DIR . '/' . $filename)) {
                $deleted[] = $filename;
            }
        }

        return $deleted;
    }

    /**
     * Delete a single validated archive from private backup storage.
     *
     * @throws \InvalidArgumentException
     * @throws \RuntimeException
     */
    public function deleteBackup(string $filename): void
    {
        $this->resolveBackupPath($filename);
        $relativePath = self::BACKUP_DIR . '/' . $filename;

        if (! Storage::disk('local')->delete($relativePath)) {
            throw new \RuntimeException("Failed to delete backup archive: {$filename}");
        }
    }

    /**
     * Inspect and cryptographically verify a backup archive without mutating live state.
     *
     * @return array{
     *     manifest: array<string, mixed>,
     *     tables: array<string, int>,
     *     files: array{publicCount: int, privateCount: int, totalBytes: int},
     *     totalRecords: int,
     *     sizeBytes: int
     * }
     *
     * @throws InvalidBackupArchiveException
     */
    public function inspectArchive(string $zipPath, bool $isUploaded = true): array
    {
        return $this->validateAndReadArchive($zipPath, $isUploaded)['inspection'];
    }

    /**
     * Validate an archive, stage & verify files, snapshot live state, restore all 14 tables & files, and audit.
     *
     * @return array{
     *     preRestoreFile: string,
     *     restoredTables: array<string, int>,
     *     restoredFiles: array{publicCount: int, privateCount: int},
     *     totalRecords: int,
     *     currentAdminPreserved: bool
     * }
     *
     * @throws InvalidBackupArchiveException
     * @throws SystemRestoreFailedException
     */
    public function restoreFromArchive(
        string $zipPath,
        User $actor,
        string $sourceLabel,
        bool $isUploaded = true,
        ?string $currentSessionId = null
    ): array {
        $lock = Cache::lock(self::LOCK_KEY, 300);
        if (! $lock->get()) {
            throw new \RuntimeException('Another backup or restore operation is currently in progress.');
        }

        try {
            $validated = $this->validateAndReadArchive($zipPath, $isUploaded);
            $tablesData = $validated['tablesData'];
            $fileEntries = $validated['fileEntries'];
            $expectedChecksums = $validated['expectedChecksums'];
            $tableCounts = $validated['inspection']['tables'];
            $restoredFilesSummary = [
                'publicCount' => $validated['inspection']['files']['publicCount'],
                'privateCount' => $validated['inspection']['files']['privateCount'],
            ];

            $localDisk = Storage::disk('local');
            $localDisk->makeDirectory(self::BACKUP_DIR);
            $stagingDir = $localDisk->path(self::BACKUP_DIR . '/.staging_' . bin2hex(random_bytes(8)));
            $rollbackDir = null;

            try {
                $this->stageAndVerifyFiles(
                    $zipPath,
                    $stagingDir,
                    $fileEntries,
                    $expectedChecksums,
                    $validated['maxUncompressedBytes']
                );

                $preRestoreMeta = $this->createBackup('pre-restore', $actor->email, $actor->id, false);
                $preRestoreFile = $preRestoreMeta['filename'];

                Cache::put(self::RESTORE_FLAG_KEY, true, 300);
                try {
                    try {
                        $preservedBackupSetting = DB::table('settings')
                            ->where('key', self::SETTING_KEY)
                            ->first();

                        $restoredUserIds = [];
                        foreach ($tablesData['users'] as $userRow) {
                            if (isset($userRow['id'])) {
                                $restoredUserIds[(int) $userRow['id']] = true;
                            }
                        }

                        $tableColumnMaps = [];
                        foreach (self::CORE_TABLES as $table) {
                            $tableColumnMaps[$table] = array_flip(Schema::getColumnListing($table));
                        }

                        $driver = DB::connection()->getDriverName();
                        $this->setForeignKeyChecks($driver, false);
                        try {
                            DB::transaction(function () use (
                                $tablesData,
                                $tableColumnMaps,
                                $preservedBackupSetting,
                                $restoredUserIds,
                                $localDisk,
                                &$rollbackDir,
                                $stagingDir,
                                $fileEntries,
                                $preRestoreFile
                            ): void {
                                $this->restoreDatabaseTables(
                                    $tablesData,
                                    $tableColumnMaps,
                                    $preservedBackupSetting,
                                    $restoredUserIds
                                );

                                $rollbackDir = $localDisk->path(self::BACKUP_DIR . '/.rollback_' . bin2hex(random_bytes(8)));
                                $this->swapStagedFiles($stagingDir, $rollbackDir, $fileEntries, $preRestoreFile);
                            });
                        } finally {
                            $this->setForeignKeyChecks($driver, true);
                        }
                    } catch (SystemRestoreFailedException $e) {
                        throw $e;
                    } catch (\Throwable $e) {
                        throw new SystemRestoreFailedException(
                            "System restore failed (pre-restore backup saved as {$preRestoreFile}): " . $e->getMessage(),
                            $preRestoreFile,
                            0,
                            $e
                        );
                    }

                    $restoredActor = DB::table('users')->where('id', $actor->id)->first();
                    $currentAdminPreserved = $restoredActor !== null
                        && strtolower((string) ($restoredActor->email ?? '')) === strtolower((string) $actor->email)
                        && ($restoredActor->role ?? null) === 'admin'
                        && ($restoredActor->status ?? null) === 'Active';

                    $totalRecords = array_sum($tableCounts);
                    $this->logRestoreActivity(
                        $actor,
                        $restoredActor !== null ? (int) $actor->id : null,
                        $sourceLabel,
                        $preRestoreFile,
                        $totalRecords,
                        $restoredFilesSummary,
                        $currentAdminPreserved
                    );

                    if (config('session.driver') === 'database' && Schema::hasTable('sessions')) {
                        $sessionQuery = DB::table('sessions');
                        if ($currentSessionId !== null && $currentSessionId !== '') {
                            $sessionQuery->where('id', '!=', $currentSessionId);
                        }
                        $sessionQuery->delete();
                    }

                    return [
                        'preRestoreFile' => $preRestoreFile,
                        'restoredTables' => $tableCounts,
                        'restoredFiles' => $restoredFilesSummary,
                        'totalRecords' => $totalRecords,
                        'currentAdminPreserved' => $currentAdminPreserved,
                    ];
                } finally {
                    Cache::forget(self::RESTORE_FLAG_KEY);
                }
            } finally {
                $this->deleteDirectory($stagingDir);
                if ($rollbackDir !== null) {
                    $this->deleteDirectory($rollbackDir);
                }
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Execute archive assembly, atomic file move, and backup settings update.
     *
     * @return array{
     *     filename: string,
     *     trigger: string,
     *     sizeBytes: int,
     *     createdAt: string,
     *     createdBy: string,
     *     tables: array<string, int>,
     *     files: array{publicCount: int, privateCount: int, totalBytes: int},
     *     totalRecords: int
     * }
     */
    private function performCreateBackup(string $trigger, string $actorEmail, ?int $actorUserId): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new \RuntimeException('PHP ZipArchive extension is required to create backups.');
        }

        $tz = $this->timezone();
        $now = Carbon::now($tz);
        $createdAt = $now->toIso8601String();

        $localDisk = Storage::disk('local');
        $localDisk->makeDirectory(self::BACKUP_DIR);

        $filename = $this->nextAvailableFilename($localDisk, $trigger, $now);
        $finalAbsolutePath = $localDisk->path(self::BACKUP_DIR . '/' . $filename);
        $parentDir = dirname($finalAbsolutePath);
        if (! is_dir($parentDir)) {
            mkdir($parentDir, 0755, true);
        }

        [$tableCounts, $databaseJson] = $this->exportCoreTablesJson();
        $checksums = [
            'database.json' => hash('sha256', $databaseJson),
        ];

        $collected = $this->collectUploadFiles($checksums);
        $filesSummary = $collected['summary'];
        $fileEntries = $collected['entries'];

        $manifestPayload = [
            'format' => self::FORMAT,
            'schemaVersion' => self::SCHEMA_VERSION,
            'appName' => 'SIC Digital Reservation System',
            'trigger' => $trigger,
            'createdAt' => $createdAt,
            'createdBy' => $actorEmail,
            'databaseDriver' => DB::connection()->getDriverName(),
            'tables' => $tableCounts,
            'files' => $filesSummary,
            'checksums' => $checksums,
        ];

        $manifestJson = json_encode(
            $manifestPayload,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );

        $tempAbsolutePath = $localDisk->path(self::BACKUP_DIR . '/.tmp_' . bin2hex(random_bytes(8)) . '.zip');
        $this->writeZipArchive($tempAbsolutePath, $finalAbsolutePath, $manifestJson, $databaseJson, $fileEntries);

        clearstatcache(true, $finalAbsolutePath);
        $rawSize = filesize($finalAbsolutePath);
        $sizeBytes = $rawSize !== false ? (int) $rawSize : 0;

        $this->recordCreatedBackupSettings($trigger, $filename, $createdAt, $actorUserId);

        return [
            'filename' => $filename,
            'trigger' => $trigger,
            'sizeBytes' => $sizeBytes,
            'createdAt' => $createdAt,
            'createdBy' => $actorEmail,
            'tables' => $tableCounts,
            'files' => $filesSummary,
            'totalRecords' => array_sum($tableCounts),
        ];
    }

    /**
     * Dump all 14 core tables deterministically into database.json.
     *
     * @return array{0: array<string, int>, 1: string}
     */
    private function exportCoreTablesJson(): array
    {
        $tables = [];
        $counts = [];

        foreach (self::CORE_TABLES as $table) {
            $orderColumn = $table === 'settings' ? 'key' : 'id';
            $rows = DB::table($table)
                ->orderBy($orderColumn)
                ->get()
                ->map(static fn (object $row): array => (array) $row)
                ->all();

            $tables[$table] = $rows;
            $counts[$table] = count($rows);
        }

        $json = json_encode(
            [
                'format' => self::FORMAT,
                'schemaVersion' => self::SCHEMA_VERSION,
                'tables' => $tables,
            ],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );

        return [$counts, $json];
    }

    /**
     * Collect allowlisted uploaded files and populate SHA-256 checksums without reading file contents into memory.
     *
     * @param  array<string, string>  $checksums
     * @return array{
     *     summary: array{publicCount: int, privateCount: int, totalBytes: int},
     *     entries: list<array{fullPath: string, zipEntry: string}>
     * }
     */
    private function collectUploadFiles(array &$checksums): array
    {
        $counts = ['public' => 0, 'private' => 0];
        $totalBytes = 0;
        $entries = [];

        foreach (self::FILE_SOURCES as $source) {
            $disk = Storage::disk($source['disk']);
            $paths = $disk->files($source['directory']);
            sort($paths);

            foreach ($paths as $relativePath) {
                $basename = basename($relativePath);
                if ($basename === '' || str_starts_with($basename, '.')) {
                    continue;
                }

                $fullPath = $disk->path($relativePath);
                if (! is_file($fullPath) || ! is_readable($fullPath)) {
                    continue;
                }

                $sha256 = hash_file('sha256', $fullPath);
                if ($sha256 === false) {
                    throw new \RuntimeException("Unable to compute SHA-256 checksum for file: {$relativePath}");
                }

                $size = filesize($fullPath);
                $totalBytes += $size !== false ? (int) $size : 0;
                $counts[$source['bucket']]++;

                $zipEntry = $source['zipPrefix'] . '/' . $basename;
                $checksums[$zipEntry] = $sha256;
                $entries[] = [
                    'fullPath' => $fullPath,
                    'zipEntry' => $zipEntry,
                ];
            }
        }

        return [
            'summary' => [
                'publicCount' => $counts['public'],
                'privateCount' => $counts['private'],
                'totalBytes' => $totalBytes,
            ],
            'entries' => $entries,
        ];
    }

    /**
     * Stream manifest, database snapshot, and uploaded files into a temporary archive and move it atomically.
     *
     * @param  list<array{fullPath: string, zipEntry: string}>  $fileEntries
     */
    private function writeZipArchive(
        string $tempPath,
        string $finalPath,
        string $manifestJson,
        string $databaseJson,
        array $fileEntries
    ): void {
        $zip = new ZipArchive();
        $openResult = $zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($openResult !== true) {
            throw new \RuntimeException("Unable to open backup zip for writing (code {$openResult}).");
        }

        $closed = false;
        try {
            if (! $zip->addFromString('manifest.json', $manifestJson)) {
                throw new \RuntimeException('Failed to write manifest.json into backup archive.');
            }
            if (! $zip->addFromString('database.json', $databaseJson)) {
                throw new \RuntimeException('Failed to write database.json into backup archive.');
            }
            foreach ($fileEntries as $entry) {
                if (! $zip->addFile($entry['fullPath'], $entry['zipEntry'])) {
                    throw new \RuntimeException("Failed to add file to backup archive: {$entry['zipEntry']}");
                }
            }
            if (! $zip->close()) {
                throw new \RuntimeException('Failed to close and finalize backup archive.');
            }
            $closed = true;

            if (! @rename($tempPath, $finalPath)) {
                throw new \RuntimeException('Failed to move finalized backup archive into storage.');
            }
        } finally {
            if (! $closed) {
                @$zip->close();
            }
            if (is_file($tempPath)) {
                @unlink($tempPath);
            }
        }
    }

    /**
     * Update settings.backup tracking fields after a backup finishes cleanly.
     */
    private function recordCreatedBackupSettings(
        string $trigger,
        string $filename,
        string $createdAt,
        ?int $actorUserId
    ): void {
        $next = $this->getSettings();
        $next['lastBackupAt'] = $createdAt;
        $next['lastBackupTrigger'] = $trigger;
        $next['lastBackupFile'] = $filename;

        if ($trigger === 'auto') {
            $next['lastAutoRunAt'] = $createdAt;
            $next['lastAutoAttemptAt'] = $createdAt;
            $next['lastAutoStatus'] = 'ok';
            $next['lastAutoError'] = null;
        }

        Setting::putValue(self::SETTING_KEY, $next, $actorUserId);
    }

    /**
     * Persist automatic backup failure metadata without overwriting lastAutoRunAt or lastBackup* fields.
     */
    private function recordAutoBackupFailure(\Throwable $e, Carbon $nowInTz): void
    {
        $next = $this->getSettings();
        $next['lastAutoAttemptAt'] = $nowInTz->toIso8601String();
        $next['lastAutoStatus'] = 'failed';
        $next['lastAutoError'] = mb_substr($e->getMessage(), 0, 500);

        Setting::putValue(self::SETTING_KEY, $next, null);
    }

    /**
     * Generate a collision-free filename inside backups/, appending _01.._99 within the same second.
     */
    private function nextAvailableFilename(Filesystem $disk, string $trigger, Carbon $now): string
    {
        $base = sprintf('SIC_System_Backup_%s_%s', $trigger, $now->format('Y-m-d_His'));
        $primary = $base . '.zip';

        if (! $disk->exists(self::BACKUP_DIR . '/' . $primary)) {
            return $primary;
        }

        for ($suffix = 1; $suffix <= 99; $suffix++) {
            $candidate = sprintf('%s_%02d.zip', $base, $suffix);
            if (! $disk->exists(self::BACKUP_DIR . '/' . $candidate)) {
                return $candidate;
            }
        }

        throw new \RuntimeException('Exceeded maximum backup collision suffixes within the same second.');
    }

    /**
     * Read manifest metadata from an archive safely, falling back to filename attributes if unreadable.
     *
     * @return array{
     *     filename: string,
     *     trigger: string,
     *     sizeBytes: int,
     *     createdAt: string,
     *     createdBy: ?string,
     *     tables: array<string, int>,
     *     files: array{publicCount: int, privateCount: int, totalBytes: int},
     *     totalRecords: int
     * }
     */
    private function readBackupMetadata(string $fullPath, string $filename): array
    {
        $fallback = $this->fallbackMetadataFromFilename($fullPath, $filename);
        if (! class_exists(ZipArchive::class) || ! is_file($fullPath)) {
            return $fallback;
        }

        $zip = new ZipArchive();
        if ($zip->open($fullPath) !== true) {
            return $fallback;
        }

        try {
            $rawManifest = $zip->getFromName('manifest.json');
        } finally {
            @$zip->close();
        }

        if (! is_string($rawManifest)) {
            return $fallback;
        }

        $manifest = json_decode($rawManifest, true);
        if (! is_array($manifest) || ($manifest['format'] ?? null) !== self::FORMAT) {
            return $fallback;
        }

        $tables = [];
        if (is_array($manifest['tables'] ?? null)) {
            foreach ($manifest['tables'] as $table => $count) {
                $tables[(string) $table] = (int) $count;
            }
        }

        $files = is_array($manifest['files'] ?? null) ? $manifest['files'] : [];
        $trigger = is_string($manifest['trigger'] ?? null) && in_array($manifest['trigger'], self::VALID_TRIGGERS, true)
            ? $manifest['trigger']
            : $fallback['trigger'];
        $createdAt = $this->nullableString($manifest['createdAt'] ?? null) ?? $fallback['createdAt'];

        return [
            'filename' => $filename,
            'trigger' => $trigger,
            'sizeBytes' => $fallback['sizeBytes'],
            'createdAt' => $createdAt,
            'createdBy' => $this->nullableString($manifest['createdBy'] ?? null),
            'tables' => $tables,
            'files' => [
                'publicCount' => (int) ($files['publicCount'] ?? 0),
                'privateCount' => (int) ($files['privateCount'] ?? 0),
                'totalBytes' => (int) ($files['totalBytes'] ?? 0),
            ],
            'totalRecords' => array_sum($tables),
        ];
    }

    /**
     * Build fallback metadata strictly from a validated backup filename when its zip cannot be read.
     *
     * @return array{
     *     filename: string,
     *     trigger: string,
     *     sizeBytes: int,
     *     createdAt: string,
     *     createdBy: ?string,
     *     tables: array<string, int>,
     *     files: array{publicCount: int, privateCount: int, totalBytes: int},
     *     totalRecords: int
     * }
     */
    private function fallbackMetadataFromFilename(string $fullPath, string $filename): array
    {
        $tz = $this->timezone();
        $trigger = 'manual';
        $createdAt = Carbon::now($tz)->toIso8601String();

        if (preg_match(self::FILENAME_REGEX, $filename, $matches) === 1) {
            $trigger = $matches[1];
            if (preg_match('/_(\d{4}-\d{2}-\d{2})_(\d{6})(?:_\d{2})?\.zip$/', $filename, $dtMatch) === 1) {
                try {
                    $parsed = Carbon::createFromFormat('Y-m-d His', $dtMatch[1] . ' ' . $dtMatch[2], $tz);
                    if ($parsed !== false) {
                        $createdAt = $parsed->toIso8601String();
                    }
                } catch (\Throwable) {
                    // Keep current timestamp fallback if filename digits do not form a valid calendar date.
                }
            }
        }

        clearstatcache(true, $fullPath);
        $rawSize = is_file($fullPath) ? filesize($fullPath) : 0;

        return [
            'filename' => $filename,
            'trigger' => $trigger,
            'sizeBytes' => $rawSize !== false ? (int) $rawSize : 0,
            'createdAt' => $createdAt,
            'createdBy' => null,
            'tables' => [],
            'files' => [
                'publicCount' => 0,
                'privateCount' => 0,
                'totalBytes' => 0,
            ],
            'totalRecords' => 0,
        ];
    }

    private function filenameSortKey(string $filename): string
    {
        if (preg_match('/_(\d{4}-\d{2}-\d{2})_(\d{6})(?:_(\d{2}))?\.zip$/', $filename, $matches) === 1) {
            $suffix = $matches[3] ?? '00';

            return $matches[1] . '_' . $matches[2] . '_' . $suffix;
        }

        return $filename;
    }

    /**
     * Compute the most recent scheduled slot timestamp at or before $now.
     *
     * @param  array<string, mixed>  $settings
     */
    private function mostRecentScheduledSlot(array $settings, Carbon $now): Carbon
    {
        $runHour = (int) $settings['runHour'];

        if ($settings['frequency'] === 'weekly') {
            $slot = $now->copy()->subDays($now->dayOfWeek)->setTime($runHour, 0, 0);
            if ($now->lt($slot)) {
                $slot->subWeek();
            }

            return $slot;
        }

        $slot = $now->copy()->setTime($runHour, 0, 0);
        if ($now->lt($slot)) {
            $slot->subDay();
        }

        return $slot;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{
     *     enabled: bool,
     *     frequency: string,
     *     runHour: int,
     *     retentionCount: int,
     *     lastAutoRunAt: ?string,
     *     lastAutoAttemptAt: ?string,
     *     lastAutoStatus: ?string,
     *     lastAutoError: ?string,
     *     lastBackupAt: ?string,
     *     lastBackupTrigger: ?string,
     *     lastBackupFile: ?string
     * }
     */
    private function normalizeSettings(array $raw): array
    {
        $merged = array_merge([
            'enabled' => true,
            'frequency' => 'daily',
            'runHour' => 2,
            'retentionCount' => 14,
            'lastAutoRunAt' => null,
            'lastAutoAttemptAt' => null,
            'lastAutoStatus' => null,
            'lastAutoError' => null,
            'lastBackupAt' => null,
            'lastBackupTrigger' => null,
            'lastBackupFile' => null,
        ], $raw);

        $frequency = is_string($merged['frequency']) && in_array($merged['frequency'], self::VALID_FREQUENCIES, true)
            ? $merged['frequency']
            : 'daily';

        $runHour = is_numeric($merged['runHour']) ? max(0, min(23, (int) $merged['runHour'])) : 2;
        $retentionCount = is_numeric($merged['retentionCount']) ? max(1, min(90, (int) $merged['retentionCount'])) : 14;

        return [
            'enabled' => (bool) $merged['enabled'],
            'frequency' => $frequency,
            'runHour' => $runHour,
            'retentionCount' => $retentionCount,
            'lastAutoRunAt' => $this->nullableString($merged['lastAutoRunAt']),
            'lastAutoAttemptAt' => $this->nullableString($merged['lastAutoAttemptAt']),
            'lastAutoStatus' => $this->nullableString($merged['lastAutoStatus']),
            'lastAutoError' => $this->nullableString($merged['lastAutoError']),
            'lastBackupAt' => $this->nullableString($merged['lastBackupAt']),
            'lastBackupTrigger' => $this->nullableString($merged['lastBackupTrigger']),
            'lastBackupFile' => $this->nullableString($merged['lastBackupFile']),
        ];
    }

    private function parseIniSizeToBytes(string|false $raw): ?int
    {
        if ($raw === false) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^(-?\d+)\s*([KMG])B?\z/i', $trimmed, $matches) === 1) {
            $value = (int) $matches[1];
            if ($value <= 0) {
                return null;
            }

            return match (strtoupper($matches[2])) {
                'K' => $value * 1024,
                'M' => $value * 1024 * 1024,
                'G' => $value * 1024 * 1024 * 1024,
            };
        }

        if (is_numeric($trimmed)) {
            $value = (int) $trimmed;

            return $value > 0 ? $value : null;
        }

        return null;
    }

    private function rejectBooleanForInteger(mixed $value): mixed
    {
        if (is_bool($value)) {
            return 'invalid-boolean';
        }

        return is_string($value) ? trim($value) : $value;
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function timezone(): string
    {
        $tz = config('app.timezone');

        return is_string($tz) && $tz !== '' ? $tz : self::DEFAULT_TIMEZONE;
    }

    private function nowInTimezone(?Carbon $now, string $tz): Carbon
    {
        if ($now !== null) {
            return $now->copy()->setTimezone($tz);
        }

        return Carbon::now($tz);
    }

    private function parseTimestamp(?string $value, string $tz): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value, $tz)->setTimezone($tz);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Stream-validate archive size caps, entry allowlist, SHA-256 checksums, 14 tables, and active admin.
     *
     * @return array{
     *     inspection: array{
     *         manifest: array<string, mixed>,
     *         tables: array<string, int>,
     *         files: array{publicCount: int, privateCount: int, totalBytes: int},
     *         totalRecords: int,
     *         sizeBytes: int
     *     },
     *     tablesData: array<string, list<array<string, mixed>>>,
     *     fileEntries: list<array{zipEntry: string, bucket: 'public'|'private', disk: string, directory: string, filename: string}>,
     *     expectedChecksums: array<string, string>,
     *     maxUncompressedBytes: int
     * }
     *
     * @throws InvalidBackupArchiveException
     */
    private function validateAndReadArchive(string $zipPath, bool $isUploaded): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new \RuntimeException('PHP ZipArchive extension is required to inspect backup archives.');
        }

        clearstatcache(true, $zipPath);
        if (! is_file($zipPath) || ! is_readable($zipPath)) {
            throw new InvalidBackupArchiveException('Backup archive file could not be read.');
        }

        $rawSize = filesize($zipPath);
        if ($rawSize === false || $rawSize <= 0) {
            throw new InvalidBackupArchiveException('Backup archive is empty or unreadable.');
        }

        $sizeBytes = (int) $rawSize;
        $maxCompressedBytes = $isUploaded ? $this->effectiveUploadLimitBytes() : self::MAX_LOCAL_ARCHIVE_BYTES;
        $maxUncompressedBytes = $isUploaded ? self::MAX_UPLOAD_UNCOMPRESSED_BYTES : self::MAX_LOCAL_UNCOMPRESSED_BYTES;

        if ($sizeBytes > $maxCompressedBytes) {
            throw new InvalidBackupArchiveException('Backup archive exceeds the maximum allowed compressed file size.');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new InvalidBackupArchiveException('Backup file is not a valid ZIP archive.');
        }

        try {
            if ($zip->numFiles <= 0) {
                throw new InvalidBackupArchiveException('Backup archive contains no entries.');
            }

            $seenEntries = [];
            $fileEntries = [];
            $actualChecksums = [];
            $manifestJson = null;
            $databaseJson = null;
            $totalUncompressedBytes = 0;
            $publicFileCount = 0;
            $privateFileCount = 0;
            $totalFileBytes = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = $zip->getNameIndex($i);
                if (! is_string($entryName) || $entryName === '') {
                    throw new InvalidBackupArchiveException('Backup archive contains an unnamed entry.');
                }

                $normalizedEntryKey = strtolower($entryName);
                if (isset($seenEntries[$normalizedEntryKey])) {
                    throw new InvalidBackupArchiveException("Backup archive contains a duplicate entry: {$entryName}.");
                }
                $seenEntries[$normalizedEntryKey] = true;

                $classified = $this->classifyArchiveEntry($entryName);

                $opsys = 0;
                $externalAttributes = 0;
                if (
                    $zip->getExternalAttributesIndex($i, $opsys, $externalAttributes)
                    && $opsys === ZipArchive::OPSYS_UNIX
                ) {
                    $mode = ($externalAttributes >> 16) & 0xF000;
                    if ($mode === 0xA000) {
                        throw new InvalidBackupArchiveException("Symbolic links are not permitted in backup archives: {$entryName}.");
                    }
                }

                $isManifest = $classified['type'] === 'manifest';
                $hashCtx = ! $isManifest ? hash_init('sha256') : null;
                $buffer = $classified['type'] !== 'file' ? '' : null;
                $entryBytes = 0;

                $this->streamZipEntry(
                    $zip,
                    $entryName,
                    function (string $chunk) use (
                        &$totalUncompressedBytes,
                        $maxUncompressedBytes,
                        $isManifest,
                        &$entryBytes,
                        $hashCtx,
                        &$buffer
                    ): void {
                        $chunkLen = strlen($chunk);
                        $totalUncompressedBytes += $chunkLen;
                        if ($totalUncompressedBytes > $maxUncompressedBytes) {
                            throw new InvalidBackupArchiveException('Backup archive exceeds the maximum allowed uncompressed size.');
                        }

                        $entryBytes += $chunkLen;
                        if ($isManifest && $entryBytes > self::MAX_MANIFEST_BYTES) {
                            throw new InvalidBackupArchiveException('Backup manifest.json exceeds the maximum allowed size.');
                        }

                        if ($hashCtx !== null) {
                            hash_update($hashCtx, $chunk);
                        }
                        if ($buffer !== null) {
                            $buffer .= $chunk;
                        }
                    }
                );

                if ($classified['type'] === 'manifest') {
                    $manifestJson = $buffer;
                } elseif ($classified['type'] === 'database') {
                    $databaseJson = $buffer;
                    $actualChecksums['database.json'] = hash_final($hashCtx);
                } else {
                    $actualChecksums[$entryName] = hash_final($hashCtx);
                    $totalFileBytes += $entryBytes;
                    if ($classified['bucket'] === 'public') {
                        $publicFileCount++;
                    } else {
                        $privateFileCount++;
                    }
                    $fileEntries[] = [
                        'zipEntry' => $entryName,
                        'bucket' => $classified['bucket'],
                        'disk' => $classified['disk'],
                        'directory' => $classified['directory'],
                        'filename' => $classified['filename'],
                    ];
                }
            }
        } finally {
            @$zip->close();
        }

        if ($manifestJson === null || $databaseJson === null) {
            throw new InvalidBackupArchiveException('Backup archive is missing manifest.json or database.json.');
        }

        $manifest = $this->decodeJsonObject($manifestJson, 'manifest.json');
        if (($manifest['format'] ?? null) !== self::FORMAT || ($manifest['schemaVersion'] ?? null) !== self::SCHEMA_VERSION) {
            throw new InvalidBackupArchiveException('Unsupported backup archive format or schema version.');
        }

        if (! isset($manifest['checksums']) || ! is_array($manifest['checksums'])) {
            throw new InvalidBackupArchiveException('Backup manifest.json is missing checksums.');
        }

        $this->verifyArchiveChecksums($manifest['checksums'], $actualChecksums);

        $database = $this->decodeJsonObject($databaseJson, 'database.json');
        if (($database['format'] ?? null) !== self::FORMAT || ($database['schemaVersion'] ?? null) !== self::SCHEMA_VERSION) {
            throw new InvalidBackupArchiveException('Unsupported database snapshot format or schema version.');
        }

        if (! isset($database['tables']) || ! is_array($database['tables'])) {
            throw new InvalidBackupArchiveException('Backup database.json is missing tables payload.');
        }

        $tableCounts = [];
        $tablesData = [];
        foreach (self::CORE_TABLES as $table) {
            if (! array_key_exists($table, $database['tables']) || ! is_array($database['tables'][$table])) {
                throw new InvalidBackupArchiveException("Backup archive is missing required table: {$table}.");
            }

            $rows = $database['tables'][$table];
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    throw new InvalidBackupArchiveException("Backup table {$table} contains an invalid row entry.");
                }
            }

            $tablesData[$table] = array_values($rows);
            $tableCounts[$table] = count($rows);
        }

        $hasActiveAdmin = false;
        foreach ($tablesData['users'] as $userRow) {
            if (($userRow['role'] ?? null) === 'admin' && ($userRow['status'] ?? null) === 'Active') {
                $hasActiveAdmin = true;
                break;
            }
        }

        if (! $hasActiveAdmin) {
            throw new InvalidBackupArchiveException('Backup archive must contain at least one Active admin account.');
        }

        return [
            'inspection' => [
                'manifest' => $manifest,
                'tables' => $tableCounts,
                'files' => [
                    'publicCount' => $publicFileCount,
                    'privateCount' => $privateFileCount,
                    'totalBytes' => $totalFileBytes,
                ],
                'totalRecords' => array_sum($tableCounts),
                'sizeBytes' => $sizeBytes,
            ],
            'tablesData' => $tablesData,
            'fileEntries' => $fileEntries,
            'expectedChecksums' => $actualChecksums,
            'maxUncompressedBytes' => $maxUncompressedBytes,
        ];
    }

    /**
     * Classify and strictly validate an archive entry path against the allowlist.
     *
     * @return array{
     *     type: 'manifest'|'database'|'file',
     *     bucket?: 'public'|'private',
     *     disk?: string,
     *     directory?: string,
     *     filename?: string
     * }
     *
     * @throws InvalidBackupArchiveException
     */
    private function classifyArchiveEntry(string $entryName): array
    {
        if (
            str_contains($entryName, "\0")
            || str_contains($entryName, "\n")
            || str_contains($entryName, "\r")
            || str_contains($entryName, '\\')
            || str_starts_with($entryName, '/')
            || str_contains($entryName, '..')
        ) {
            throw new InvalidBackupArchiveException("Unsafe path detected inside backup archive: {$entryName}.");
        }

        if ($entryName === 'manifest.json') {
            return ['type' => 'manifest'];
        }

        if ($entryName === 'database.json') {
            return ['type' => 'database'];
        }

        if (preg_match(self::PUBLIC_FACILITY_ENTRY_REGEX, $entryName, $match) === 1) {
            $filename = $match[1];
            if (str_starts_with($filename, '.')) {
                throw new InvalidBackupArchiveException("Hidden dotfiles are not permitted in backup archive: {$entryName}.");
            }

            return [
                'type' => 'file',
                'bucket' => 'public',
                'disk' => 'public',
                'directory' => 'facilities',
                'filename' => $filename,
            ];
        }

        if (preg_match(self::PRIVATE_FILE_ENTRY_REGEX, $entryName, $match) === 1) {
            $directory = $match[1];
            $filename = $match[2];
            if (str_starts_with($filename, '.')) {
                throw new InvalidBackupArchiveException("Hidden dotfiles are not permitted in backup archive: {$entryName}.");
            }

            return [
                'type' => 'file',
                'bucket' => 'private',
                'disk' => 'local',
                'directory' => $directory,
                'filename' => $filename,
            ];
        }

        throw new InvalidBackupArchiveException("Disallowed entry path inside backup archive: {$entryName}.");
    }

    /**
     * @return array<string, mixed>
     *
     * @throws InvalidBackupArchiveException
     */
    private function decodeJsonObject(string $rawJson, string $entryName): array
    {
        try {
            $decoded = json_decode($rawJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new InvalidBackupArchiveException("Backup {$entryName} contains malformed JSON.");
        }

        if (! is_array($decoded)) {
            throw new InvalidBackupArchiveException("Backup {$entryName} must decode to a JSON object.");
        }

        return $decoded;
    }

    /**
     * @param  array<mixed, mixed>  $expectedChecksums
     * @param  array<string, string>  $actualChecksums
     *
     * @throws InvalidBackupArchiveException
     */
    private function verifyArchiveChecksums(array $expectedChecksums, array $actualChecksums): void
    {
        foreach ($actualChecksums as $entry => $actualHash) {
            $expectedHash = $expectedChecksums[$entry] ?? null;
            if (! is_string($expectedHash) || preg_match('/^[a-f0-9]{64}$/i', $expectedHash) !== 1) {
                throw new InvalidBackupArchiveException("Missing or malformed SHA-256 checksum for {$entry}.");
            }

            if (! hash_equals(strtolower($expectedHash), $actualHash)) {
                throw new InvalidBackupArchiveException("SHA-256 checksum mismatch for {$entry}.");
            }
        }

        foreach (array_keys($expectedChecksums) as $listedEntry) {
            if (! array_key_exists((string) $listedEntry, $actualChecksums)) {
                throw new InvalidBackupArchiveException("Manifest references missing archive entry: {$listedEntry}.");
            }
        }
    }

    /**
     * Stream all allowlisted files into an isolated staging directory and verify SHA-256 checksums on disk.
     *
     * @param  list<array{zipEntry: string, bucket: 'public'|'private', disk: string, directory: string, filename: string}>  $fileEntries
     * @param  array<string, string>  $expectedChecksums
     */
    private function stageAndVerifyFiles(
        string $zipPath,
        string $stagingDir,
        array $fileEntries,
        array $expectedChecksums,
        int $maxUncompressedBytes
    ): void {
        if (! is_dir($stagingDir) && ! mkdir($stagingDir, 0755, true) && ! is_dir($stagingDir)) {
            throw new \RuntimeException('Unable to create temporary staging directory for restore.');
        }

        if ($fileEntries === []) {
            return;
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new InvalidBackupArchiveException('Unable to re-open backup archive for staging.');
        }

        $stagedBytes = 0;

        try {
            foreach ($fileEntries as $entry) {
                $zipEntry = $entry['zipEntry'];
                $targetPath = $stagingDir . '/' . $zipEntry;
                $targetDir = dirname($targetPath);
                if (! is_dir($targetDir) && ! mkdir($targetDir, 0755, true) && ! is_dir($targetDir)) {
                    throw new \RuntimeException("Unable to create staging subdirectory for {$zipEntry}.");
                }

                $writeStream = @fopen($targetPath, 'wb');
                if ($writeStream === false) {
                    throw new \RuntimeException("Unable to open staging target file for writing: {$zipEntry}.");
                }

                try {
                    $this->streamZipEntry(
                        $zip,
                        $zipEntry,
                        function (string $chunk) use (&$stagedBytes, $maxUncompressedBytes, $writeStream, $zipEntry): void {
                            $chunkLen = strlen($chunk);
                            $stagedBytes += $chunkLen;
                            if ($stagedBytes > $maxUncompressedBytes) {
                                throw new InvalidBackupArchiveException('Staged files exceed maximum uncompressed size limit.');
                            }

                            if (fwrite($writeStream, $chunk) !== $chunkLen) {
                                throw new \RuntimeException("Failed writing staged file bytes for {$zipEntry}.");
                            }
                        }
                    );
                } finally {
                    fclose($writeStream);
                }

                $diskHash = hash_file('sha256', $targetPath);
                if ($diskHash === false || ! hash_equals($expectedChecksums[$zipEntry], $diskHash)) {
                    throw new InvalidBackupArchiveException("Staged file checksum verification failed for {$zipEntry}.");
                }
            }
        } finally {
            @$zip->close();
        }
    }

    private function setForeignKeyChecks(string $driver, bool $enabled): void
    {
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement($enabled ? 'SET FOREIGN_KEY_CHECKS=1' : 'SET FOREIGN_KEY_CHECKS=0');
        } elseif ($driver === 'sqlite') {
            DB::statement($enabled ? 'PRAGMA foreign_keys = ON' : 'PRAGMA foreign_keys = OFF');
        }
    }

    /**
     * Delete and re-insert all 14 core tables inside the active transaction while preserving settings.backup.
     *
     * @param  array<string, list<array<string, mixed>>>  $tablesData
     * @param  array<string, array<string, int>>  $tableColumnMaps
     * @param  array<int, true>  $restoredUserIds
     */
    private function restoreDatabaseTables(
        array $tablesData,
        array $tableColumnMaps,
        ?object $preservedBackupSetting,
        array $restoredUserIds
    ): void {
        foreach (array_reverse(self::CORE_TABLES) as $table) {
            DB::table($table)->delete();
        }

        foreach (self::CORE_TABLES as $table) {
            $rows = $tablesData[$table] ?? [];
            if ($rows === []) {
                continue;
            }

            $allowedColumns = $tableColumnMaps[$table] ?? [];
            $normalizedRows = [];
            foreach ($rows as $row) {
                $filtered = array_intersect_key($row, $allowedColumns);
                if ($filtered === []) {
                    continue;
                }

                foreach ($filtered as $column => $value) {
                    if (is_array($value) || is_object($value)) {
                        $filtered[$column] = json_encode(
                            $value,
                            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
                        );
                    } elseif (is_bool($value)) {
                        $filtered[$column] = $value ? 1 : 0;
                    }
                }

                $normalizedRows[] = $filtered;
            }

            foreach (array_chunk($normalizedRows, self::INSERT_CHUNK_SIZE) as $chunk) {
                if ($this->chunkHasUniformKeys($chunk)) {
                    DB::table($table)->insert($chunk);
                } else {
                    foreach ($chunk as $singleRow) {
                        DB::table($table)->insert($singleRow);
                    }
                }
            }
        }

        if ($preservedBackupSetting !== null) {
            $updatedBy = $preservedBackupSetting->updated_by_user_id;
            if ($updatedBy !== null && ! isset($restoredUserIds[(int) $updatedBy])) {
                $updatedBy = null;
            }

            $value = $preservedBackupSetting->value;
            if (is_array($value) || is_object($value)) {
                $value = json_encode(
                    $value,
                    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
                );
            }

            DB::table('settings')->updateOrInsert(
                ['key' => self::SETTING_KEY],
                [
                    'value' => $value,
                    'updated_by_user_id' => $updatedBy,
                    'updated_at' => $preservedBackupSetting->updated_at,
                ]
            );
        }
    }

    /**
     * @param  non-empty-list<array<string, mixed>>  $chunk
     */
    private function chunkHasUniformKeys(array $chunk): bool
    {
        $firstKeys = array_keys($chunk[0]);
        foreach ($chunk as $row) {
            if (array_keys($row) !== $firstKeys) {
                return false;
            }
        }

        return true;
    }

    /**
     * Swap verified staged files into live public/private upload directories with rollback recovery.
     *
     * @param  list<array{zipEntry: string, bucket: 'public'|'private', disk: string, directory: string, filename: string}>  $fileEntries
     */
    private function swapStagedFiles(
        string $stagingDir,
        string $rollbackDir,
        array $fileEntries,
        string $preRestoreFile
    ): void {
        foreach (self::FILE_SOURCES as $source) {
            $disk = Storage::disk($source['disk']);
            $disk->makeDirectory($source['directory']);

            $rollbackSubdir = $rollbackDir . '/' . $source['zipPrefix'];
            if (! is_dir($rollbackSubdir) && ! mkdir($rollbackSubdir, 0755, true) && ! is_dir($rollbackSubdir)) {
                throw new \RuntimeException("Unable to create rollback directory for {$source['directory']}.");
            }

            foreach ($disk->files($source['directory']) as $relativePath) {
                $basename = basename($relativePath);
                if ($basename === '' || str_starts_with($basename, '.')) {
                    continue;
                }

                $livePath = $disk->path($relativePath);
                if (is_file($livePath) && ! @copy($livePath, $rollbackSubdir . '/' . $basename)) {
                    throw new \RuntimeException("Failed to snapshot live file before restore: {$relativePath}");
                }
            }
        }

        try {
            $this->clearLiveSourceDirectories();

            foreach ($fileEntries as $entry) {
                $disk = Storage::disk($entry['disk']);
                $stagedPath = $stagingDir . '/' . $entry['zipEntry'];
                $targetPath = $disk->path($entry['directory'] . '/' . $entry['filename']);
                $targetParent = dirname($targetPath);
                if (! is_dir($targetParent) && ! mkdir($targetParent, 0755, true) && ! is_dir($targetParent)) {
                    throw new \RuntimeException("Unable to create target directory for {$entry['directory']}.");
                }
                if (! @copy($stagedPath, $targetPath)) {
                    throw new \RuntimeException("Failed to copy restored file: {$entry['directory']}/{$entry['filename']}");
                }
            }
        } catch (\Throwable $e) {
            $this->rollbackLiveFiles($rollbackDir);
            throw new SystemRestoreFailedException(
                "Failed to sync restored files (pre-restore backup saved as {$preRestoreFile}): " . $e->getMessage(),
                $preRestoreFile,
                0,
                $e
            );
        }
    }

    /**
     * Stream an entry from an open ZipArchive in bounded chunks without buffering whole files.
     *
     * @param  callable(string): void  $onChunk
     */
    private function streamZipEntry(ZipArchive $zip, string $entryName, callable $onChunk): void
    {
        $stream = $zip->getStream($entryName);
        if ($stream === false) {
            throw new InvalidBackupArchiveException("Unable to read entry stream from backup archive: {$entryName}.");
        }

        $emptyReads = 0;

        try {
            while (! feof($stream)) {
                $chunk = fread($stream, self::STREAM_CHUNK_BYTES);
                if ($chunk === false) {
                    throw new InvalidBackupArchiveException("Failed reading archive entry: {$entryName}.");
                }

                if ($chunk === '') {
                    if (++$emptyReads > 5) {
                        break;
                    }

                    continue;
                }
                $emptyReads = 0;

                $onChunk($chunk);
            }
        } finally {
            fclose($stream);
        }
    }

    private function clearLiveSourceDirectories(bool $throwOnFailure = true): void
    {
        foreach (self::FILE_SOURCES as $source) {
            $disk = Storage::disk($source['disk']);
            foreach ($disk->files($source['directory']) as $relativePath) {
                $basename = basename($relativePath);
                if ($basename === '' || str_starts_with($basename, '.')) {
                    continue;
                }

                if (! $disk->delete($relativePath) && $throwOnFailure) {
                    throw new \RuntimeException("Failed to delete live file during restore: {$relativePath}");
                }
            }
        }
    }

    private function rollbackLiveFiles(string $rollbackDir): void
    {
        try {
            $this->clearLiveSourceDirectories(false);

            foreach (self::FILE_SOURCES as $source) {
                $disk = Storage::disk($source['disk']);
                $rollbackSubdir = $rollbackDir . '/' . $source['zipPrefix'];
                if (! is_dir($rollbackSubdir)) {
                    continue;
                }

                $items = scandir($rollbackSubdir);
                if (! is_array($items)) {
                    continue;
                }

                foreach ($items as $item) {
                    if ($item === '.' || $item === '..' || str_starts_with($item, '.')) {
                        continue;
                    }
                    $src = $rollbackSubdir . '/' . $item;
                    $dst = $disk->path($source['directory'] . '/' . $item);
                    if (is_file($src)) {
                        @copy($src, $dst);
                    }
                }
            }
        } catch (\Throwable) {
            // Best-effort rollback recovery; caller still receives original exception with preRestoreFile.
        }
    }

    /**
     * @param  array{publicCount: int, privateCount: int}  $restoredFilesSummary
     */
    private function logRestoreActivity(
        User $actor,
        ?int $restoredActorUserId,
        string $sourceLabel,
        string $preRestoreFile,
        int $totalRecords,
        array $restoredFilesSummary,
        bool $currentAdminPreserved
    ): void {
        $now = Carbon::now($this->timezone());

        ActivityLog::create([
            'actor_user_id' => $restoredActorUserId,
            'actor_uid' => Str::substr((string) $actor->id, 0, 64),
            'actor_email' => Str::substr((string) $actor->email, 0, 191),
            'actor_name' => Str::substr((string) ($actor->full_name ?: $actor->email), 0, 191),
            'actor_role' => Str::substr((string) $actor->role, 0, 50),
            'action' => 'SYSTEM_BACKUP_RESTORE',
            'category' => 'Data',
            'target_id' => Str::substr($sourceLabel, 0, 100),
            'target_label' => Str::substr($sourceLabel, 0, 255),
            'details' => [
                'source' => $sourceLabel,
                'preRestoreFile' => $preRestoreFile,
                'totalRecords' => $totalRecords,
                'publicFiles' => $restoredFilesSummary['publicCount'],
                'privateFiles' => $restoredFilesSummary['privateCount'],
                'currentAdminPreserved' => $currentAdminPreserved,
            ],
            'month_key' => $now->format('Y-m'),
            'created_at' => $now,
        ]);
    }

    private function deleteDirectory(string $dir): void
    {
        if ($dir === '' || ! is_dir($dir)) {
            return;
        }

        $entries = scandir($dir);
        if (is_array($entries)) {
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $full = $dir . DIRECTORY_SEPARATOR . $entry;
                if (is_dir($full)) {
                    $this->deleteDirectory($full);
                } elseif (is_file($full) || is_link($full)) {
                    @unlink($full);
                }
            }
        }

        @rmdir($dir);
    }
}
