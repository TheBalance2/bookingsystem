# Full-System & Automatic Backup Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build a pure-PHP full-system `.zip` backup and point-in-time restore engine covering all 14 core database tables and uploaded files, executed automatically via both Laravel's Scheduler and a dashboard overdue safety-net fallback, with True Admin controls in the Backup & Cleanup dashboard tab.

**Architecture:** `App\Services\SystemBackupService` owns deterministic 14-table export, streaming `ZipArchive` packaging (`manifest.json` + `database.json` + `files/`), SHA-256 integrity verification, schedule/cooldown state in `settings.backup`, auto-backup retention pruning, and staged transactional point-in-time restore with automatic `pre-restore` snapshots. `RunSystemBackupCommand` + `routes/console.php` provide server-cron automation, while `SystemBackupController` + `RejectDuringSystemRestore` expose the True Admin REST API and staff overdue `auto-check` fallback. Frontend `BackupModel` and updated `data-management-controller.js` / `dashboard.blade.php` surface schedule controls, saved backup history, and unified `.zip` / legacy `.json` restore while keeping booking Excel export intact.

**Tech Stack:** Laravel 11, PHP 8.2 (`ZipArchive`, `PDO`), MySQL 8 (production / Hostinger / XAMPP), SQLite `:memory:` (PHPUnit), Vanilla JS MVC (`ApiClient`, `UiView`, `Session`), CleanCSS + Terser (`scripts/build-prod.js`).

**Spec:** [docs/superpowers/specs/2026-12-14-full-system-automatic-backup-design.md](../specs/2026-12-14-full-system-automatic-backup-design.md)

## Global Constraints

- Pure PHP/Laravel only — zero calls to `exec()`, `shell_exec()`, `proc_open()`, or `mysqldump`.
- Runtime compatibility: PHP 8.2 with `ZipArchive`, MySQL (Hostinger shared hosting & XAMPP), and SQLite `:memory:` with `DB_FOREIGN_KEYS=true` (PHPUnit).
- Timezone: `Asia/Manila` (`config('app.timezone')`) for all schedule calculations and archive timestamps.
- Private storage only: all archives live in `Storage::disk('local')` under `backups/` (`storage/app/private/backups/`); never store backups in `public/` or `storage/app/public/`, and never include `backups/` inside any archive.
- Strict filename allowlist regex: `/^SIC_System_Backup_(auto|manual|pre-restore)_\d{4}-\d{2}-\d{2}_\d{6}(?:_\d{2})?\.zip$/`.
- Archive format identifier: `format = 'SIC_SYSTEM_BACKUP_V1'`, `schemaVersion = 1`.
- Exact 14 core tables (parent-before-child order): `users`, `departments`, `facilities`, `facility_images`, `classrooms`, `vehicles`, `drivers`, `equipments`, `requester_profiles`, `bookings`, `booking_vehicles`, `booking_equipments`, `settings`, `activity_logs`.
- Ephemeral tables excluded from backup/restore: `sessions`, `cache`, `cache_locks`, `password_reset_tokens`, `migrations`.
- `settings.key = 'backup'` must NEVER be added to `SettingController::ALLOWED_KEYS` (public `/api/settings/backup` stays 404).
- All frontend edits in `resources/js/` and `resources/css/` must be compiled via `npm run build` into `public/dist/` and cache-busted in Blade views.
- UI consistency: zero thick `3px`/`4px` `border-top` or `border-left` accent stripes on any new or updated cards, banners, or callouts.

## Review Focus

1. **Path traversal, disallowed entries, and tampered checksums in uploaded `.zip`:** Any `.zip` containing `../`, backslashes, entries outside `manifest.json`/`database.json`/`files/public/facilities/*`/`files/private/receipts/*`/`files/private/letters_of_intent/*`, or a mismatched SHA-256 checksum must be rejected before creating a `pre-restore` snapshot or mutating live data. *(Pinned in Task 2)*
2. **Archive without an active admin or missing required tables:** Restoring an archive whose `users` array has zero rows with `role === 'admin'` and `status === 'Active'` (or omits any of the 14 table keys) must fail validation so administration can never be locked out. *(Pinned in Task 2)*
3. **Failed automatic backup 60-minute cooldown vs. manual backup non-interference:** When an `auto` backup fails, `lastAutoAttemptAt` suppresses retries for 60 minutes (avoiding synchronous storms on dashboard loads); a `manual` backup updates `lastBackupAt` without advancing `lastAutoRunAt` or skipping the next scheduled `auto` run. *(Pinned in Task 3)*
4. **Restore-in-progress HTTP `503` gate and `pre-restore` safety snapshot:** While `Cache::get('sic:restore-in-progress')` is active, concurrent API writes return `503 Service Unavailable`; every restore creates an unpruned `pre-restore` snapshot beforehand and always clears the flag in `finally`. *(Pinned in Task 4)*
5. **Post-restore session invalidation, `(id, email)` admin preservation, and preserved `settings.backup`:** Restore deletes other database sessions, matches `currentAdminPreserved` by both `id` and case-insensitive `email` (revoking the current session server-side when `false`), and keeps the server's live `settings.backup` row intact across restores. *(Pinned in Task 4)*

---

## File Map

- **Create:** `app/Services/SystemBackupService.php` — Full-system export, streaming zip creation, schedule/cooldown/retention management, archive inspection, and staged transactional point-in-time restore.
- **Create:** `app/Console/Commands/RunSystemBackupCommand.php` — `php artisan sic:backup` CLI command for scheduler and manual CLI runs.
- **Create:** `app/Http/Middleware/RejectDuringSystemRestore.php` — Lightweight `503` gate while `sic:restore-in-progress` cache key is set.
- **Create:** `app/Http/Controllers/SystemBackupController.php` — HTTP endpoints for auto-check, listing, settings update, run-now, download, inspect, restore, and delete.
- **Create:** `resources/js/models/backup-model.js` — Frontend API client wrapper for `/api/system-backups/*`.
- **Modify:** `routes/console.php` — Register hourly `sic:backup --if-due` schedule.
- **Modify:** `bootstrap/app.php` — Register `RejectDuringSystemRestore` on web middleware group.
- **Modify:** `routes/web.php` — Register `POST /api/system-backups/auto-check` (`staff.active`) and 7 True Admin routes (`staff.active`, `staff.admin`).
- **Modify:** `scripts/build-prod.js` — Include `resources/js/models/backup-model.js` in the `dashboard` JS bundle.
- **Modify:** `resources/views/dashboard.blade.php` — Upgrade Section 02 cards, add Full-System Restore confirmation modal, bump `dashboard.min.css`/`dashboard.min.js` query version.
- **Modify:** `resources/views/admin.blade.php`, `resources/views/booking.blade.php`, `resources/views/portal.blade.php` — Bump CSS `?v=` query strings so Task 1 accent cleanup cache-busts cleanly.
- **Modify:** `resources/css/admin.css` — Styling for auto-backup schedule controls, saved backup history table, trigger pills, and restore modal preview (uniform 1px borders, no thick accent stripes).
- **Modify:** `resources/js/controllers/data-management-controller.js` — Wire schedule settings, manual full backup, history table (download/restore/delete), unified `.zip`/`.json` dropzone, and restore confirmation modal while preserving booking Excel/JSON export & legacy JSON restore.
- **Modify:** `resources/js/controllers/dashboard-controller.js` — Trigger 1-hour throttled `BackupModel.autoCheck()` on staff load alongside `runDailyDeniedAutoPurgeIfDue`.
- **Test:** `tests/Unit/SystemBackupExportAndScheduleTest.php`, `tests/Unit/SystemBackupRestoreTest.php`, `tests/Feature/SystemBackupCommandTest.php`, `tests/Feature/SystemBackupApiTest.php`.

---

### Task 1: Core Export, Settings, Schedule Due-Check & Retention (`SystemBackupService` Part 1)

**Files:**
- Create: `app/Services/SystemBackupService.php`
- Test: `tests/Unit/SystemBackupExportAndScheduleTest.php`

**Interfaces:**
- Consumes: `App\Models\Setting`, `App\Models\ActivityLog`, `Illuminate\Support\Facades\DB`, `Illuminate\Support\Facades\Storage`, `Illuminate\Support\Facades\Cache`, `Carbon\Carbon`.
- Produces (on `App\Services\SystemBackupService`):
  - `public const FORMAT = 'SIC_SYSTEM_BACKUP_V1';`
  - `public const SCHEMA_VERSION = 1;`
  - `public const BACKUP_DIR = 'backups';`
  - `public const CORE_TABLES = ['users', 'departments', 'facilities', 'facility_images', 'classrooms', 'vehicles', 'drivers', 'equipments', 'requester_profiles', 'bookings', 'booking_vehicles', 'booking_equipments', 'settings', 'activity_logs'];`
  - `public const FILENAME_REGEX = '/^SIC_System_Backup_(auto|manual|pre-restore)_\d{4}-\d{2}-\d{2}_\d{6}(?:_\d{2})?\.zip$/';`
  - `public const LOCK_KEY = 'sic:system-backup-lock';`
  - `public const RESTORE_FLAG_KEY = 'sic:restore-in-progress';`
  - `public const MAX_UPLOAD_BYTES = 52428800;` (50 MB)
  - `public const MAX_UPLOAD_UNCOMPRESSED_BYTES = 209715200;` (200 MB)
  - `public const MAX_LOCAL_ARCHIVE_BYTES = 536870912;` (512 MB)
  - `public const MAX_LOCAL_UNCOMPRESSED_BYTES = 1073741824;` (1 GB)
  - `public function getSettings(): array`
  - `public function updateSettings(array $input, ?int $userId = null): array`
  - `public function isAutoBackupDue(?Carbon $now = null): array` — returns `['due' => bool, 'reason' => 'due'|'disabled'|'cooldown'|'not_due', 'slot' => ?string]`
  - `public function getNextScheduledAt(?Carbon $now = null): ?string`
  - `public function effectiveUploadLimitBytes(): int`
  - `public function isValidFilename(string $filename): bool`
  - `public function resolveBackupPath(string $filename): string` — throws `\InvalidArgumentException` on invalid filename or missing file
  - `public function createBackup(string $trigger, string $actorEmail = 'system-scheduler', ?int $actorUserId = null, bool $acquireLock = true): array` — returns metadata array (`filename`, `trigger`, `sizeBytes`, `createdAt`, `createdBy`, `tables`, `files`, `totalRecords`)
  - `public function listBackups(): array` — newest-first list of metadata arrays (reads each archive's `manifest.json` safely, falls back cleanly if a zip is unreadable)
  - `public function pruneAutoBackups(?int $retentionCount = null): array` — returns list of deleted `auto` filenames; never deletes `manual` or `pre-restore`
  - `public function deleteBackup(string $filename): void`

- [ ] **Step 1: Write failing unit tests for export, schedule due-check, settings, and retention**

Create `tests/Unit/SystemBackupExportAndScheduleTest.php` (extending `Tests\TestCase` with `RefreshDatabase`, using `Storage::fake('local')` and `Storage::fake('public')`):
- `test_create_backup_exports_all_14_tables_and_uploaded_files_while_excluding_backups_dir`:
  - Seed representative rows across all 14 tables (admin user, requester + `requester_profiles`, department, facility + `facility_images`, classroom, vehicle, driver, equipment, booking + `booking_vehicles` + `booking_equipments`, `settings`, `activity_logs`) plus fake files in `public/facilities/gym.jpg`, `local/receipts/rcpt.png`, `local/letters_of_intent/loi.pdf`, AND a pre-existing dummy file `local/backups/SIC_System_Backup_manual_2026-12-01_020000.zip`.
  - Call `$service->createBackup('manual', 'admin@sic.edu.ph')`.
  - Assert filename matches `SystemBackupService::FILENAME_REGEX`, file exists on `local` disk under `backups/`, opening the `.zip` contains `manifest.json`, `database.json`, `files/public/facilities/gym.jpg`, `files/private/receipts/rcpt.png`, `files/private/letters_of_intent/loi.pdf`, and does **not** contain any `backups/` entry.
  - Assert `manifest.json` has `format === 'SIC_SYSTEM_BACKUP_V1'`, `schemaVersion === 1`, exact SHA-256 checksums for `database.json` and every file entry, and all 14 keys in `database.json['tables']` including hashed `users.password`.
  - Assert `settings.backup` updated `lastBackupFile`/`lastBackupTrigger`/`lastBackupAt` while leaving `lastAutoRunAt` null.
- `test_schedule_due_check_handles_daily_weekly_disabled_and_failure_cooldown`:
  - Assert default settings (`enabled=true`, `frequency='daily'`, `runHour=2`, `retentionCount=14`, `lastAutoRunAt=null`) return `due === true` at `2026-12-14 08:00:00 Asia/Manila`.
  - After setting `lastAutoRunAt = '2026-12-14T02:05:00+08:00'`, assert `due === false` (`not_due`) at `2026-12-14 23:00:00`, and `due === true` at `2026-12-15 02:00:00`.
  - With `frequency = 'weekly'` and `runHour = 2`, assert Sunday `2026-12-13 02:00:00` slot makes Monday `2026-12-14 10:00:00` due when `lastAutoRunAt` is `2026-12-06T02:05:00+08:00`, and not due once `lastAutoRunAt` is `2026-12-13T02:05:00+08:00`.
  - With `enabled = false`, assert `due === false` (`disabled`) and `getNextScheduledAt()` returns `null`.
  - With `lastAutoStatus = 'failed'` and `lastAutoAttemptAt` 30 minutes ago, assert `due === false` (`cooldown`); 61 minutes ago, assert `due === true`.
- `test_prune_auto_backups_deletes_oldest_auto_only_and_preserves_manual_and_pre_restore`:
  - Create 4 `auto` backups, 2 `manual` backups, and 2 `pre-restore` backups; call `pruneAutoBackups(2)`.
  - Assert 2 oldest `auto` backups are deleted, 2 newest `auto` backups remain, and all 4 `manual` + `pre-restore` backups remain untouched.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=SystemBackupExportAndScheduleTest`
Expected: FAIL (`Class "App\Services\SystemBackupService" not found`)

- [ ] **Step 3: Implement `App\Services\SystemBackupService` (Part 1)**

Implement the methods listed in **Interfaces** above in `app/Services/SystemBackupService.php`:
- Stream files into `ZipArchive` via `addFile($disk->path($relPath), $zipEntry)` and compute checksums via `hash_file('sha256', ...)` (never reading binary uploads into memory via `get()`).
- Skip hidden dotfiles (`basename` starting with `.`) and strictly scan only `public/facilities`, `local/receipts`, and `local/letters_of_intent`.
- Generate unique filenames within the same second by appending `_01`, `_02`, ... if the target filename already exists on disk.
- Update `settings.backup` metadata: `auto` backups update `lastAutoRunAt`, `lastAutoAttemptAt`, `lastAutoStatus = 'ok'`, `lastAutoError = null`, AND `lastBackupAt`/`lastBackupTrigger`/`lastBackupFile`; `manual` and `pre-restore` update `lastBackupAt`/`lastBackupTrigger`/`lastBackupFile` only.
- Implement `effectiveUploadLimitBytes()` parsing PHP `ini_get('upload_max_filesize')` and `ini_get('post_max_size')` (handling `K`/`M`/`G` suffixes) and returning `min(self::MAX_UPLOAD_BYTES, $phpUpload, $phpPost)` (falling back to `self::MAX_UPLOAD_BYTES` if an ini value is `0` / unlimited).

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=SystemBackupExportAndScheduleTest`
Expected: PASS (all 3 tests green)

- [ ] **Step 5: Commit**

```bash
git add app/Services/SystemBackupService.php tests/Unit/SystemBackupExportAndScheduleTest.php
git commit -m "feat(backup): add full-system zip export, schedule due-check, and retention pruning"
```

---

### Task 2: Archive Inspection, Security Validation & Point-in-Time Restore (`SystemBackupService` Part 2)

**Files:**
- Modify: `app/Services/SystemBackupService.php`
- Test: `tests/Unit/SystemBackupRestoreTest.php`

**Interfaces:**
- Consumes: Task 1's `SystemBackupService` constants, `createBackup()`, `getSettings()`, `CORE_TABLES`, `LOCK_KEY`, `RESTORE_FLAG_KEY`.
- Produces (added to `App\Services\SystemBackupService`):
  - `public function inspectArchive(string $zipPath, bool $isUploaded = true): array` — validates zip caps, entry allowlist, uncompressed byte cap, format/schemaVersion, streaming SHA-256 checksums, 14 table keys, and `>= 1` active admin; throws `\Illuminate\Validation\ValidationException` (or dedicated `RuntimeException` mapped cleanly to 422 in controller — use `App\Exceptions\InvalidBackupArchiveException extends \RuntimeException`) on invalid archives; returns `['manifest' => ..., 'tables' => [...counts], 'files' => [...], 'totalRecords' => int, 'sizeBytes' => int]`.
  - `public function restoreFromArchive(string $zipPath, User $actor, string $sourceLabel, bool $isUploaded = true, ?string $currentSessionId = null): array` — returns `['preRestoreFile' => string, 'restoredTables' => array<string, int>, 'restoredFiles' => array{publicCount: int, privateCount: int}, 'totalRecords' => int, 'currentAdminPreserved' => bool]`.
- Create: `app/Exceptions/InvalidBackupArchiveException.php` — simple domain exception representing invalid/corrupted/unsafe archives (HTTP 422).

- [ ] **Step 1: Write failing unit tests for archive validation and full point-in-time restore**

Create `tests/Unit/SystemBackupRestoreTest.php` (extending `Tests\TestCase` with `RefreshDatabase`, `Storage::fake('local')`, `Storage::fake('public')`):
- `test_restore_recovers_all_14_tables_and_uploaded_files_creates_pre_restore_and_preserves_backup_settings`:
  - Seed initial data across all 14 tables + files (`public/facilities/orig.jpg`, `local/receipts/orig.png`, `local/letters_of_intent/orig.pdf`), create a full backup `.zip`.
  - Mutate live state heavily: delete facility/vehicle/booking/requester, add a new rogue user & rogue file (`public/facilities/rogue.jpg`), change `settings.signatories` and `settings.backup` (set `retentionCount = 21`, `frequency = 'weekly'`).
  - Call `$service->restoreFromArchive($zipPath, $admin, basename($zipPath), false)`.
  - Assert a `pre-restore` `.zip` was created and contains the mutated pre-restore state.
  - Assert all original 14-table records (including exact `id`s, foreign keys, hashed passwords, `settings.signatories`) are restored and rogue records are gone.
  - Assert `public/facilities/orig.jpg`, `local/receipts/orig.png`, `local/letters_of_intent/orig.pdf` exist with original bytes and `public/facilities/rogue.jpg` was removed.
  - Assert server's live `settings.backup` (`retentionCount === 21`, `frequency === 'weekly'`) was preserved across restore.
  - Assert `activity_logs` contains a newly appended `SYSTEM_BACKUP_RESTORE` entry.
  - Assert `currentAdminPreserved === true` and `Cache::has(SystemBackupService::RESTORE_FLAG_KEY)` is `false`.
- `test_inspect_and_restore_reject_path_traversal_disallowed_paths_and_bad_checksums`:
  - Build 3 malformed `.zip` archives: (a) entry named `files/public/facilities/../../evil.php`, (b) entry named `files/private/backups/sneaky.zip`, (c) valid structure where `database.json` was modified by 1 byte after manifest checksum calculation.
  - Assert `inspectArchive()` and `restoreFromArchive()` throw `InvalidBackupArchiveException` for each, leaving live DB untouched and creating zero `pre-restore` snapshots.
- `test_restore_rejects_archive_without_active_admin_or_missing_tables`:
  - Build valid-checksum archives where (a) `users` has only an `Inactive` admin and an active `requester`, and (b) `vehicles` key is omitted from `database.json['tables']`.
  - Assert `inspectArchive()` throws `InvalidBackupArchiveException` for both.
- `test_restore_sets_current_admin_preserved_false_when_id_or_email_differs`:
  - Create backup with Admin A (`id=1, email='admin-a@sic.edu.ph'`), then create Admin B (`id=2, email='admin-b@sic.edu.ph'`) and invoke `restoreFromArchive()` as Admin B.
  - Assert `result['currentAdminPreserved'] === false`.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=SystemBackupRestoreTest`
Expected: FAIL (`InvalidBackupArchiveException` / `restoreFromArchive` not found)

- [ ] **Step 3: Implement `InvalidBackupArchiveException` and `inspectArchive()` / `restoreFromArchive()`**

Create `app/Exceptions/InvalidBackupArchiveException.php` and add `inspectArchive()` + `restoreFromArchive()` to `app/Services/SystemBackupService.php`:
- Enforce size caps: uploaded archives use `effectiveUploadLimitBytes()` / `MAX_UPLOAD_UNCOMPRESSED_BYTES`; server-stored archives (`$isUploaded === false`) use `MAX_LOCAL_ARCHIVE_BYTES` / `MAX_LOCAL_UNCOMPRESSED_BYTES`.
- Validate every entry path against strict allowlist regexes (`manifest.json`, `database.json`, `^files/public/facilities/[A-Za-z0-9._-]+$`, `^files/private/(receipts|letters_of_intent)/[A-Za-z0-9._-]+$`, forbidding `..` and `\0`).
- Stream-hash every entry using `ZipArchive::getStream()` + `hash_init('sha256')` / `hash_update_stream()` and verify `hash_equals()` against `manifest.checksums` while accumulating actual uncompressed byte count (never trusting zip header `size` alone for zip-bomb checks).
- During `restoreFromArchive()`:
  1. Acquire `LOCK_KEY`, run `inspectArchive($zipPath, $isUploaded)`.
  2. Extract all `files/...` into `backups/.staging_<uniq>/` via streaming and re-verify SHA-256 on disk BEFORE touching DB or live files.
  3. Create automatic `pre-restore` snapshot (`$this->createBackup('pre-restore', $actor->email, $actor->id, false)`).
  4. Set `Cache::put(self::RESTORE_FLAG_KEY, true, 300)` in `try ... finally`.
  5. Capture current `settings.backup` row, disable FK checks **outside** transaction (`SET FOREIGN_KEY_CHECKS=0` on MySQL, `PRAGMA foreign_keys = OFF` on SQLite), execute `DB::transaction()` deleting all 14 tables in reverse `CORE_TABLES` order via `DB::table($table)->delete()` and inserting in forward `CORE_TABLES` order in 200-row chunks (JSON-encoding array/object columns if needed), re-upsert the captured `settings.backup` row inside the transaction, and re-enable FK checks in `finally`.
  6. Swap staged files into `public/facilities`, `local/receipts`, `local/letters_of_intent` using a `.rollback_<uniq>/` copy of previous files (restoring rollback dir if write fails, cleaning up both temp dirs in `finally`).
  7. Append `SYSTEM_BACKUP_RESTORE` to `activity_logs`, prune other DB sessions when `config('session.driver') === 'database'` and `Schema::hasTable('sessions')`, and compute `currentAdminPreserved` checking `users` for matching `id`, case-insensitive `email`, `role === 'admin'`, and `status === 'Active'`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=SystemBackupRestoreTest`
Expected: PASS (all 4 tests green)

- [ ] **Step 5: Commit**

```bash
git add app/Exceptions/InvalidBackupArchiveException.php app/Services/SystemBackupService.php tests/Unit/SystemBackupRestoreTest.php
git commit -m "feat(backup): add archive checksum verification and staged transactional point-in-time restore"
```

---

### Task 3: Artisan Command `sic:backup`, `runIfDue()` & Scheduler Registration

**Files:**
- Modify: `app/Services/SystemBackupService.php` (add `runIfDue()`)
- Create: `app/Console/Commands/RunSystemBackupCommand.php`
- Modify: `routes/console.php`
- Test: `tests/Feature/SystemBackupCommandTest.php`

**Interfaces:**
- Consumes: Task 1's `SystemBackupService::isAutoBackupDue()`, `createBackup()`, `pruneAutoBackups()`, `getSettings()`.
- Produces:
  - `SystemBackupService::runIfDue(string $actor = 'system-scheduler', ?Carbon $now = null): array` — returns `['ran' => bool, 'reason' => 'completed'|'disabled'|'not_due'|'cooldown'|'locked'|'failed', 'backup' => ?array, 'pruned' => list<string>, 'error' => ?string]`. Acquires `LOCK_KEY` (non-blocking `block(0)` or `get()`), re-checks `isAutoBackupDue($now)` inside lock, creates `'auto'` backup, prunes expired `auto` backups, writes `SYSTEM_BACKUP_AUTO` audit log on success, and on failure records `lastAutoAttemptAt`, `lastAutoStatus = 'failed'`, `lastAutoError` in `settings.backup`.
  - Artisan signature: `sic:backup {--if-due : Only run when the configured auto-backup schedule is due} {--trigger=auto : Backup trigger label (auto or manual)} {--actor=system-scheduler : Actor label stored in manifest and audit log}`.
  - Scheduler registration in `routes/console.php`: `Schedule::command('sic:backup --if-due')->hourly()->withoutOverlapping();`.

- [ ] **Step 1: Write failing feature tests for `sic:backup` command, scheduler, and failure cooldown**

Create `tests/Feature/SystemBackupCommandTest.php` (`RefreshDatabase`, `Storage::fake('local')`, `Storage::fake('public')`):
- `test_sic_backup_if_due_creates_auto_backup_logs_activity_and_skips_second_run_same_day`:
  - Run `artisan('sic:backup', ['--if-due' => true])->assertExitCode(0)`.
  - Assert 1 `auto` backup created, `activity_logs` has `SYSTEM_BACKUP_AUTO`, `settings.backup.lastAutoStatus === 'ok'`.
  - Run `artisan('sic:backup', ['--if-due' => true])->assertExitCode(0)` immediately again -> assert still only 1 backup (skipped as `not_due`).
- `test_auto_backup_cooldown_after_failure_and_manual_run_does_not_suppress_schedule`:
  - Seed `settings.backup` with `enabled=true`, `frequency='daily'`, `runHour=2`, `lastAutoRunAt=null`.
  - Run a `manual` backup (`artisan('sic:backup', ['--trigger' => 'manual'])`) -> assert `lastAutoRunAt` is still `null` and `isAutoBackupDue()['due'] === true`.
  - Simulate a failed auto attempt by recording `lastAutoAttemptAt = now()->subMinutes(15)->toIso8601String()`, `lastAutoStatus = 'failed'`, `lastAutoError = 'Disk full'`.
  - Call `runIfDue()` -> assert `ran === false` and `reason === 'cooldown'`.
  - Advance `lastAutoAttemptAt` to 65 minutes ago -> call `runIfDue()` -> assert `ran === true` and `reason === 'completed'`.
- `test_console_schedule_registers_hourly_sic_backup_command`:
  - Resolve `Illuminate\Console\Scheduling\Schedule` and assert an event exists whose command contains `sic:backup --if-due` with cron expression `0 * * * *`.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=SystemBackupCommandTest`
Expected: FAIL (`Command "sic:backup" is not defined`)

- [ ] **Step 3: Implement `runIfDue()`, `RunSystemBackupCommand`, and `routes/console.php` schedule**

- Add `runIfDue()` to `app/Services/SystemBackupService.php`.
- Create `app/Console/Commands/RunSystemBackupCommand.php` delegating to `SystemBackupService::runIfDue()` when `--if-due` is passed, or `createBackup($trigger, $actor)` + `pruneAutoBackups()` (when `$trigger === 'auto'`) otherwise, returning `self::SUCCESS` or `self::FAILURE`.
- Update `routes/console.php` to register `Schedule::command('sic:backup --if-due')->hourly()->withoutOverlapping();`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=SystemBackupCommandTest`
Expected: PASS (all 3 tests green)

- [ ] **Step 5: Commit**

```bash
git add app/Services/SystemBackupService.php app/Console/Commands/RunSystemBackupCommand.php routes/console.php tests/Feature/SystemBackupCommandTest.php
git commit -m "feat(backup): add sic:backup artisan command and hourly scheduler registration"
```

---

### Task 4: Restore-In-Progress `503` Middleware, `SystemBackupController` & Routes

**Files:**
- Create: `app/Http/Middleware/RejectDuringSystemRestore.php`
- Create: `app/Http/Controllers/SystemBackupController.php`
- Modify: `bootstrap/app.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/SystemBackupApiTest.php`

**Interfaces:**
- Consumes: `SystemBackupService` (Tasks 1–3), `EnsureActiveStaff::revokeSession()`, `App\Exceptions\InvalidBackupArchiveException`, `App\Models\ActivityLog`.
- Produces (HTTP routes in `routes/web.php`):
  - Under `staff.active`:
    - `POST /api/system-backups/auto-check` -> `SystemBackupController@autoCheck` -> `200 { ran: bool, reason: string }`
  - Under `['staff.active', 'staff.admin']`:
    - `GET /api/system-backups` -> `SystemBackupController@index` -> `200 { config, nextScheduledAt, backups, stats, serverLimits: { maxUploadBytes } }`
    - `PUT /api/system-backups/settings` -> `SystemBackupController@updateSettings` -> `200 { config, nextScheduledAt }`
    - `POST /api/system-backups/run` -> `SystemBackupController@runNow` -> `201 { backup, config, nextScheduledAt }`
    - `GET /api/system-backups/{filename}/download` -> `SystemBackupController@download` -> streamed `.zip` download (`Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`)
    - `POST /api/system-backups/inspect` -> `SystemBackupController@inspect` (accepts either multipart file `backup` OR JSON `{ filename }`) -> `200 { preview }`
    - `POST /api/system-backups/restore` -> `SystemBackupController@restore` (accepts `password`, `confirmation: 'RESTORE SYSTEM'`, plus either multipart file `backup` OR `filename`) -> `200 { preRestoreFile, restoredTables, restoredFiles, totalRecords, currentAdminPreserved }`
    - `DELETE /api/system-backups/{filename}` -> `SystemBackupController@destroy` (accepts JSON `{ password }`) -> `200 { deleted: true, filename }`

- [ ] **Step 1: Write failing feature tests covering full API lifecycle, auth matrix, `503` gate, and session revocation**

Create `tests/Feature/SystemBackupApiTest.php` (`RefreshDatabase`, `Storage::fake('local')`, `Storage::fake('public')`):
- `test_authorization_matrix_enforces_true_admin_on_management_routes_and_keeps_public_settings_closed`:
  - Assert `GET /api/settings/backup` returns `404`.
  - Assert unauthenticated calls to `GET /api/system-backups` and `POST /api/system-backups/auto-check` return `401`.
  - Assert Facility-In-Charge (`role = 'facility_incharge'`) gets `200` on `POST /api/system-backups/auto-check` (minimal `{ ran, reason }`, no filenames/stats exposed) and `403` on `GET /api/system-backups`, `PUT /api/system-backups/settings`, `POST /api/system-backups/run`, `POST /api/system-backups/restore`, `DELETE /api/system-backups/{file}`.
- `test_admin_can_configure_schedule_run_list_download_inspect_and_delete_backups`:
  - Acting as True Admin: `PUT /api/system-backups/settings` (`enabled=true, frequency='weekly', runHour=3, retentionCount=10`) -> `200`.
  - `POST /api/system-backups/run` -> `201`, returns `backup.filename`; `GET /api/system-backups` lists it with stats and `serverLimits.maxUploadBytes`.
  - `GET /api/system-backups/{filename}/download` returns `200` with `application/zip` and valid ZIP bytes; invalid filename `../.env` returns `404`.
  - `POST /api/system-backups/inspect` with `{ filename }` and with uploaded `UploadedFile` returns `200` with table/file preview counts.
  - `DELETE /api/system-backups/{filename}` rejects wrong password (`422`/`403`) and deletes with valid password (`200`), logging `SYSTEM_BACKUP_DELETE`.
- `test_restore_gate_returns_503_during_active_restore_and_pre_restore_snapshot_is_preserved`:
  - Set `Cache::put(SystemBackupService::RESTORE_FLAG_KEY, true, 60)` -> assert `POST /api/public/bookings` and `GET /api/system-backups` return `503` JSON; forget key -> requests succeed again.
  - Perform `POST /api/system-backups/restore` (wrong password -> `422`, wrong confirmation phrase -> `422`, valid `{ filename, password, confirmation: 'RESTORE SYSTEM' }` -> `200` with `preRestoreFile` existing on disk).
- `test_restore_invalidates_other_sessions_revokes_non_preserved_admin_and_keeps_backup_settings`:
  - Create backup as Admin 1 (`admin1@sic.edu.ph`), then add Admin 2 (`admin2@sic.edu.ph`), customize `settings.backup.retentionCount = 25`, insert a fake row in `sessions` for another user when testing with `config(['session.driver' => 'database'])`.
  - Acting as Admin 2, call `POST /api/system-backups/restore` with Admin 1's archive -> assert `200`, `currentAdminPreserved === false`, other session row deleted, Admin 2's session revoked (subsequent `GET /api/auth/me` returns `authenticated: false` or `401`), and `settings.backup.retentionCount === 25`.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=SystemBackupApiTest`
Expected: FAIL (`404` routes not defined)

- [ ] **Step 3: Implement `RejectDuringSystemRestore`, `SystemBackupController`, `bootstrap/app.php`, and `routes/web.php`**

- Create `app/Http/Middleware/RejectDuringSystemRestore.php`: if `Cache::get(SystemBackupService::RESTORE_FLAG_KEY)` is truthy, return HTTP `503` JSON `{ code: 'system-restore-in-progress', message: 'A system backup restore is currently in progress. Please try again in a moment.' }` (or simple 503 response for non-JSON requests).
- Register `RejectDuringSystemRestore` in `bootstrap/app.php` (`$middleware->append(RejectDuringSystemRestore::class);`).
- Create `app/Http/Controllers/SystemBackupController.php` with server-side `Hash::check($password, $user->password)` on `restore` and `destroy`, `InvalidBackupArchiveException` mapped to HTTP `422`, audit log writes (`SYSTEM_BACKUP_SETTINGS_UPDATE`, `SYSTEM_BACKUP_CREATE`, `SYSTEM_BACKUP_DOWNLOAD`, `SYSTEM_BACKUP_DELETE`), and `EnsureActiveStaff::revokeSession($request, false)` (plus logging out `requester` guard if set) whenever `$result['currentAdminPreserved'] === false`.
- Register all 8 routes in `routes/web.php` inside the existing `staff.active` and `['staff.active', 'staff.admin']` groups.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=SystemBackupApiTest`
Expected: PASS (all 4 tests green)

- [ ] **Step 5: Commit**

```bash
git add app/Http/Middleware/RejectDuringSystemRestore.php app/Http/Controllers/SystemBackupController.php bootstrap/app.php routes/web.php tests/Feature/SystemBackupApiTest.php
git commit -m "feat(backup): add SystemBackupController endpoints and restore-in-progress 503 middleware"
```

---

### Task 5: Admin Dashboard Backup & Cleanup UI, `BackupModel`, Auto-Check Hook & Production Build

**Files:**
- Create: `resources/js/models/backup-model.js`
- Modify: `scripts/build-prod.js`
- Modify: `resources/views/dashboard.blade.php`
- Modify: `resources/views/admin.blade.php`
- Modify: `resources/views/booking.blade.php`
- Modify: `resources/views/portal.blade.php`
- Modify: `resources/css/admin.css`
- Modify: `resources/js/controllers/data-management-controller.js`
- Modify: `resources/js/controllers/dashboard-controller.js`

**Interfaces:**
- Consumes: Task 4's `/api/system-backups/*` endpoints, `ApiClient`, `UiView`, `Session`, `Utils`, `BookingModel`, `ActivityLogModel`.
- Produces (on `window.BackupModel`):
  - `list(): Promise<{ config, nextScheduledAt, backups, stats, serverLimits }>`
  - `saveSettings({ enabled, frequency, runHour, retentionCount }): Promise<{ config, nextScheduledAt }>`
  - `runNow(): Promise<{ backup, config, nextScheduledAt }>`
  - `autoCheck(): Promise<{ ran, reason }>`
  - `downloadUrl(filename): string`
  - `inspectFile(file): Promise<{ preview }>`
  - `inspectSaved(filename): Promise<{ preview }>`
  - `restore({ file, filename, password, confirmation }): Promise<{ preRestoreFile, restoredTables, restoredFiles, totalRecords, currentAdminPreserved }>`
  - `remove(filename, password): Promise<{ deleted, filename }>`

- [ ] **Step 1: Create `resources/js/models/backup-model.js` and add it to `scripts/build-prod.js`**

- Implement `window.BackupModel` using `ApiClient` (`get`, `put`, `post`, `del`, `url`) including `FormData` upload support for `inspectFile` and `restore({ file, ... })`.
- Register `'resources/js/models/backup-model.js'` in `JS_BUNDLES.dashboard` inside `scripts/build-prod.js` right after `settings-model.js`.

- [ ] **Step 2: Update `resources/views/dashboard.blade.php` (Section 02 + Restore Modal + cache-bust) and `resources/css/admin.css`**

- In `resources/views/dashboard.blade.php` Section 02 (`Database Backup & Recovery`):
  - **Card A (Full-System & Automatic Backup — All Data + Files):** Status pill (`#sysBackupStatusBadge`), **Run Full Backup Now** button (`#runSystemBackupNowBtn`), schedule config bar (`#sysBackupEnabledToggle`, `#sysBackupFrequencySelect`, `#sysBackupHourSelect`, `#sysBackupRetentionInput`, `#saveSystemBackupSettingsBtn`), summary strip (`#sysBackupMetaStrip` showing Last Backup, Next Run, and included scope: all 14 tables + facility photos, receipts & LOIs), saved backups table (`#systemBackupsTableBody` with Download / Restore / Delete actions), and one-line footer hint with optional Hostinger hPanel cron command (`php artisan schedule:run`).
  - **Card B (Restore from Backup File — `.zip` or Legacy `.json`):** Update existing restore dropzone (`#restoreJsonFileInput`) to accept `.zip,.json,application/zip,application/json`, displaying effective upload limit dynamically (`#restoreMaxUploadHint`), calling `BackupModel.inspectFile(file)` for `.zip` or running existing client-side validation for `.json`, and enabling the restore trigger.
  - **Card C (Export Bookings Report — Month or Year):** Keep existing `#backupScopeType`, `#backupMonthInput`, `#backupYearSelect`, `#downloadBackupJsonBtn`, `#downloadBackupExcelBtn` intact.
  - **Add Full-System Restore Confirmation Modal (`#systemRestoreModal`):** Shows verified archive manifest summary (created date, record counts per category, file count, automatic `pre-restore` safety backup notice), requires typing `RESTORE SYSTEM` (`#sysRestoreConfirmPhraseInput`) and entering current Admin password (`#sysRestorePasswordInput`), and submits to `BackupModel.restore(...)`.
- Add clean uniform-1px CSS rules in `resources/css/admin.css` for the schedule controls grid, trigger badges (`auto`, `manual`, `pre-restore`), and restore preview grid — **zero** `border-top` / `border-left` stripes thicker than `1px`.
- Bump `?v=` cache-busting query params in `dashboard.blade.php` (`v=36`), `admin.blade.php` (`v=25`), `booking.blade.php` (`v=35`), and `portal.blade.php` (`v=8`).

- [ ] **Step 3: Wire `data-management-controller.js` and `dashboard-controller.js`**

- In `resources/js/controllers/data-management-controller.js`:
  - Load and render full-system backup config + saved backups table via `BackupModel.list()` when `refreshView()` runs (True Admin only).
  - Wire Save Schedule (`#saveSystemBackupSettingsBtn`), Run Full Backup Now (`#runSystemBackupNowBtn`), and delegated table row actions (Download via `BackupModel.downloadUrl(filename)`, Restore opening `#systemRestoreModal` after `BackupModel.inspectSaved(filename)`, Delete prompting password via `UiView.requirePassword`? Note: since `DELETE /api/system-backups/{filename}` verifies password server-side, prompt via a small password input or extend `UiView.requirePassword` — **important:** check `UiView.requirePassword()` currently returns boolean only! Add a lightweight `UiView.promptPassword(actionLabel)` returning `Promise<string|null>` OR pass the entered password from `#systemRestoreModal` / a dedicated confirm flow so the raw password reaches the server endpoint cleanly without double-prompting!).
  - Handle unified `.zip` / `.json` selection in `#restoreJsonFileInput`: `.zip` inspects via `BackupModel.inspectFile(file)` and opens `#systemRestoreModal` on button click; `.json` runs the existing `BookingModel.restoreMany` flow unchanged.
  - On restore success: if `res.currentAdminPreserved` is `false`, clear session and redirect to `admin.html` after showing toast; otherwise show toast with `preRestoreFile` name, invalidate all `ApiClient` channels, and refresh the page cleanly (`window.location.reload()` after short delay so all cached Vue/controller state reflects the restored snapshot).
- In `resources/js/controllers/dashboard-controller.js`:
  - Add `runAutomaticBackupCheckIfDue()` alongside `runDailyDeniedAutoPurgeIfDue()` using a 1-hour `localStorage` throttle (`sic_last_auto_backup_check_ms`) calling `BackupModel.autoCheck()`. If `result.ran === true` and `Session.isAdmin()`, show a quiet info toast and refresh `DataManagementController` if loaded.

- [ ] **Step 4: Build production bundles and run full verification suite**

- Run: `npm run build` -> Expected: exits 0, builds all 5 JS and 5 CSS bundles in `public/dist/`.
- Verify zero stray thick accent borders in `resources/css/*.css`:
  Run: `Select-String -Path resources/css/*.css -Pattern "border-(top|left):\s*[2-9]px|border-(top|left)-color:"`
  Expected: ONLY the 2 `.spinner` lines in `components.css`.
- Run all PHPUnit tests (`php artisan test` — covering all existing + 4 new backup test suites) -> Expected: all tests PASS.
- Run `graphify update .` to update the project knowledge graph.

- [ ] **Step 5: Commit**

```bash
git add resources/js/models/backup-model.js resources/js/views/ui-view.js resources/js/controllers/data-management-controller.js resources/js/controllers/dashboard-controller.js resources/views/dashboard.blade.php resources/views/admin.blade.php resources/views/booking.blade.php resources/views/portal.blade.php resources/css/admin.css scripts/build-prod.js public/dist/
git commit -m "feat(backup): add admin dashboard automatic backup controls, history table, and full-system restore UI"
```

---

## Self-Review Checklist (Verified)

1. **Spec coverage:** Every requirement in Sections 5.1–5.6 (14 tables, public/private files excluding `backups/`, `SIC_SYSTEM_BACKUP_V1`, `settings.backup` state machine + 60-min failure cooldown + non-public key, dual trigger `sic:backup --if-due` + `POST /api/system-backups/auto-check`, streaming zip/hash + distinct upload vs. local caps, `503` restore gate, staged pre-verified file swap, automatic `pre-restore` snapshot, SQLite + MySQL FK-safe transaction, DB session invalidation + `(id, email)` admin preservation, 8 endpoints, Backup & Cleanup UI with legacy booking Excel/JSON preserved) maps to Tasks 1–5.
2. **Type & signature consistency:** `SystemBackupService` constants (`FORMAT`, `SCHEMA_VERSION`, `CORE_TABLES`, `LOCK_KEY`, `RESTORE_FLAG_KEY`, `FILENAME_REGEX`) and method names (`createBackup`, `inspectArchive`, `restoreFromArchive`, `runIfDue`, `isAutoBackupDue`, `pruneAutoBackups`, `listBackups`, `deleteBackup`, `effectiveUploadLimitBytes`) match across Tasks 1–4; `BackupModel` methods match Task 4 routes and Task 5 controller calls.
3. **Review Focus pinned:** All 5 high-risk edge cases have dedicated named tests in Tasks 2, 3, and 4.
4. **Password prompt detail caught during planning:** Noted in Task 5 Step 3 that `UiView.requirePassword()` only resolves a boolean today, so adding `UiView.promptPassword(actionLabel)` (which validates via `AuthModel.reauthenticate` or returns the entered password string cleanly for `DELETE /api/system-backups/{filename}`) avoids double-prompting the admin.
