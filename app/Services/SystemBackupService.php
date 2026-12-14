<?php

namespace App\Services;

use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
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

    private const SETTING_KEY = 'backup';

    private const DEFAULT_TIMEZONE = 'Asia/Manila';

    private const FAILURE_COOLDOWN_MINUTES = 60;

    private const VALID_TRIGGERS = ['auto', 'manual', 'pre-restore'];

    private const VALID_FREQUENCIES = ['daily', 'weekly'];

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
     */
    public function deleteBackup(string $filename): void
    {
        $this->resolveBackupPath($filename);
        Storage::disk('local')->delete(self::BACKUP_DIR . '/' . $filename);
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
}
