# Full-System & Automatic Backup Design

**Date:** 2026-12-14
**Status:** Approved
**Project:** San Isidro College — Digital Facility & Vehicle Reservation System (Laravel 11 + MySQL)

---

## 1. Intent & Why

Today, the **Backup & Cleanup** tab in the admin dashboard only exports filtered reservations from the browser (`window._allBookings`) to Excel (`.xlsx`) or JSON (`SIC_BOOKING_BACKUP_V1`). It does not back up any of the other 11 core application tables (user accounts, requester profiles, facilities, facility images, classrooms, vehicles, drivers, departments, equipment, system settings, or activity logs), it does not back up uploaded media/attachments (facility photos, payment receipts, or letters of intent), and it requires an administrator to remember to trigger backups manually.

This design replaces that partial workflow with a **server-side, full-system, automatic `.zip` backup and point-in-time restore engine** that works identically across **Hostinger shared hosting** (MySQL, local disk, optional hPanel cron) and **local XAMPP** (Windows, no cron required), while preserving existing booking-only Excel exports and legacy booking JSON restores.

---

## 2. Goals, Non-Goals & Anti-Goals

### Goals
- Back up **all 14 core database tables** plus **all uploaded application files** into a single integrity-checked `.zip` archive (`SIC_SYSTEM_BACKUP_V1`).
- Run backups **automatically** on a configurable schedule (default: **Daily at 2:00 AM PHT**) with automatic pruning (default: **keep last 14 automatic backups**).
- Guarantee automatic backups fire **both** via Laravel's Scheduler (`php artisan sic:backup --if-due` for Hostinger hPanel Cron / Windows Task Scheduler) **and** via an overdue safety-net trigger when staff open the dashboard (so local XAMPP and cron-less deployments stay protected).
- Support **full point-in-time restore** from either a server-stored backup or an uploaded `.zip`, always creating an automatic `pre-restore` safety backup first.
- Keep backup storage strictly private (`storage/app/private/backups/`), accessible only to authenticated **True Admins**, with full audit logging (`activity_logs`) and server-side password re-verification for destructive restore operations.
- Preserve existing **Booking Period Export (Excel `.xlsx` + JSON)** and legacy **`SIC_BOOKING_BACKUP_V1` `.json` merge restore**.

### Non-Goals
- Off-site cloud sync (Google Drive, S3, FTP) — out of scope for this release; admins can download any `.zip` locally from the dashboard.
- Emailing `.zip` backup attachments over SMTP (Hostinger SMTP attachment limits would break as uploads grow).
- Backing up ephemeral/framework tables (`sessions`, `cache`, `cache_locks`, `password_reset_tokens`, `migrations`).
- Emitting raw phpMyAdmin `.sql` dumps inside the `.zip` (explicitly deferred; Approach 1 chosen).

### Anti-Goals (Failure Conditions)
- Relying on `exec()`, `proc_open()`, or shell `mysqldump` (fails on Hostinger shared hosting and SQLite test runs).
- Storing backups anywhere inside `public/` or `storage/app/public/` where they could be downloaded via direct URL.
- Recursively including `storage/app/private/backups/` inside new backups.
- Allowing a failed or partial restore to corrupt the database or lose current data without a `pre-restore` snapshot.
- Allowing a restore to leave the system with zero active True Admin accounts.
- Breaking SQLite `:memory:` PHPUnit test execution (`phpunit.xml`).

---

## 3. Constraints

- **Runtime:** PHP 8.2 with `ZipArchive` and `PDO` (MySQL in production/XAMPP, SQLite `:memory:` in PHPUnit tests).
- **Hosting:** Hostinger shared hosting (hPanel) — `FILESYSTEM_DISK=local`, `QUEUE_CONNECTION=sync`, `CACHE_STORE=database`, `APP_TIMEZONE=Asia/Manila`, no Redis, no shell binary assumptions.
- **Asset Pipeline:** Frontend changes in `resources/js/` and `resources/css/` must be compiled via `npm run build` (`scripts/build-prod.js`) into `public/dist/`.
- **UI Consistency:** All new/updated cards and callouts in the Backup & Cleanup tab follow the clean uniform `1px` border institutional design (no thick `3px`/`4px` top or side accent stripes).

---

## 4. Approaches Considered

| Approach | Summary | Trade-offs | Decision |
|---|---|---|---|
| **Approach 1: Pure-PHP Full-System `.zip` Engine + Dual Auto-Trigger** | `SystemBackupService` writes `manifest.json` + `database.json` (14 tables) + `files/` (public facility photos + private receipts/LOIs) using PHP `ZipArchive`. Runs via Laravel Scheduler + dashboard overdue fallback. Full point-in-time restore with auto `pre-restore` snapshot. | Portable across XAMPP, Hostinger shared hosting, and SQLite tests; zero shell binaries; single canonical restore format. Does not include a raw `.sql` file for direct phpMyAdmin import. | **Selected** |
| **Approach 2: Hybrid `.zip` (JSON + MySQL `.sql` + Files)** | Same as Approach 1, plus generates a pure-PHP `database.sql` for emergency phpMyAdmin import outside Laravel. | Larger archive and extra SQL escaping/schema maintenance for a secondary recovery path not currently required. | Rejected |
| **Approach 3: Shell `mysqldump` (`spatie/laravel-backup`)** | Shells out to `mysqldump` binary to dump MySQL. | Blocked/unreliable on shared hosting (`exec` disabled), unavailable in PATH on local XAMPP, incompatible with SQLite `:memory:` tests. | Rejected |

---

## 5. System Architecture & Technical Design

### 5.1 Scope of Backed-Up Data

**14 Core Database Tables (exact parent-before-child order):**
1. `users` *(raw rows including bcrypt `password` hash, `remember_token`, `email_verified_at`; self-referencing `created_by_user_id`)*
2. `departments`
3. `facilities`
4. `facility_images`
5. `classrooms`
6. `vehicles`
7. `drivers`
8. `equipments`
9. `requester_profiles`
10. `bookings`
11. `booking_vehicles`
12. `booking_equipments`
13. `settings`
14. `activity_logs`

**Uploaded Files Included:**
- **Public disk (`Storage::disk('public')`):** all files under `facilities/` (referenced by `facilities.thumbnail_path` and `facility_images.image_path`, skipping dotfiles). Stored inside the `.zip` at `files/public/facilities/<filename>`.
- **Local private disk (`Storage::disk('local')`):** all files under `receipts/` and `letters_of_intent/` (referenced by `bookings.receipt_path` and `bookings.letter_of_intent_path`, skipping dotfiles). Stored inside the `.zip` at `files/private/receipts/<filename>` and `files/private/letters_of_intent/<filename>`.
- **Explicitly excluded:** `storage/app/private/backups/` (and any other non-allowlisted directories) are never scanned or archived.

### 5.2 `.zip` Archive Format (`SIC_SYSTEM_BACKUP_V1`)

- **Storage directory:** `Storage::disk('local')` -> `backups/` (`storage/app/private/backups/`).
- **Filename pattern (strict allowlist):**
  `SIC_System_Backup_{trigger}_{YYYY-MM-DD}_{HHmmss}.zip`
  where `{trigger}` is one of `auto`, `manual`, `pre-restore` (timestamp in `Asia/Manila`). If a collision occurs within the same second (e.g., rapid tests or pre-restore + manual), append a unique 2-digit suffix (`_01`, `_02`, ...), so the strict filename regex is:
  `/^SIC_System_Backup_(auto|manual|pre-restore)_\d{4}-\d{2}-\d{2}_\d{6}(?:_\d{2})?\.zip$/`
- **Archive entries:**
  - `manifest.json`:
    ```json
    {
      "format": "SIC_SYSTEM_BACKUP_V1",
      "schemaVersion": 1,
      "appName": "SIC Digital Reservation System",
      "trigger": "auto",
      "createdAt": "2026-12-14T02:00:05+08:00",
      "createdBy": "system-scheduler",
      "databaseDriver": "mysql",
      "tables": {
        "users": 12,
        "departments": 18,
        "facilities": 10
      },
      "files": {
        "publicCount": 14,
        "privateCount": 6,
        "totalBytes": 2481920
      },
      "checksums": {
        "database.json": "<sha256-hex>",
        "files/public/facilities/gym.jpg": "<sha256-hex>"
      }
    }
    ```
  - `database.json`:
    ```json
    {
      "format": "SIC_SYSTEM_BACKUP_V1",
      "schemaVersion": 1,
      "tables": {
        "users": [ { "id": 1, "email": "...", "password": "$2y$..." } ],
        "departments": [ ... ]
      }
    }
    ```
    All rows are fetched via `DB::table($table)->get()` ordered deterministically (`id` ascending for tables with `id`, `key` ascending for `settings`) so backups are reproducible and preserve exact primary/foreign keys and timestamps.
  - `files/public/facilities/...`
  - `files/private/receipts/...`
  - `files/private/letters_of_intent/...`

### 5.3 Automatic Schedule, Settings & Dual Trigger

**Configuration (`settings` table, key = `backup`):**
Stored in the existing `settings` table under `key = 'backup'`. **Never** added to `SettingController::ALLOWED_KEYS` (the public `/api/settings/{key}` endpoint must continue to return 404 for `backup`).

Defaults (our call — editable by True Admin in UI):
```json
{
  "enabled": true,
  "frequency": "daily",
  "runHour": 2,
  "retentionCount": 14,
  "lastAutoRunAt": null,
  "lastAutoAttemptAt": null,
  "lastAutoStatus": null,
  "lastAutoError": null,
  "lastBackupAt": null,
  "lastBackupTrigger": null,
  "lastBackupFile": null
}
```
- `lastAutoRunAt` tracks the most recent **successful** `auto` run and drives schedule eligibility.
- `lastAutoAttemptAt` tracks the most recent `auto` attempt (success or failure) to enforce a **1-hour failure backoff cooldown** so persistent disk errors never storm synchronous dashboard loads (`auto-check`) while transient errors still retry automatically an hour later.
- `lastBackupAt` / `lastBackupTrigger` / `lastBackupFile` track the most recent successful backup of **any** trigger (`auto`, `manual`, or `pre-restore`) for Card A's "Last Backup" summary — `manual` and `pre-restore` runs do **not** advance `lastAutoRunAt` or suppress scheduled automatic runs.

Validation rules when updated via API:
- `enabled`: required boolean
- `frequency`: required, in `['daily', 'weekly']`
- `runHour`: required integer `0..23` (interpreted in `Asia/Manila`)
- `retentionCount`: required integer `1..90`

**Due-Check Algorithm (`SystemBackupService::isAutoBackupDue(?Carbon $now = null)`):**
- Uses `Asia/Manila` timezone (`config('app.timezone')`).
- Returns `false` (`disabled`) if `enabled === false`.
- If `lastAutoStatus === 'failed'` and `lastAutoAttemptAt` is within the past 60 minutes, returns `false` (`cooldown`).
- Computes the most recent scheduled slot `<= $now`:
  - `daily`: today at `runHour:00:00`; if `$now` is earlier than that, yesterday at `runHour:00:00`.
  - `weekly`: Sunday of the current week at `runHour:00:00`; if `$now` is earlier than that, previous Sunday at `runHour:00:00`.
- Backup is due iff `lastAutoRunAt` is `null` or `Carbon::parse($lastAutoRunAt)->lt($mostRecentSlot)`.
- Also exposes `getNextScheduledAt(?Carbon $now = null): ?string` for the admin dashboard UI.

**Concurrency & Retention:**
- All backup creation and restore operations acquire `Cache::lock('sic:system-backup-lock', 300)` (blocking briefly or failing gracefully with HTTP 409 / skipped status if a backup or restore is already running).
- **Retention pruning:** Runs after every `auto` backup succeeds. Lists all files in `storage/app/private/backups/` whose trigger segment is `auto`, sorts newest-first, and deletes any beyond `retentionCount`. **`manual` and `pre-restore` backups are never auto-pruned** — they persist until explicitly deleted by a True Admin.

**Dual Execution Path:**
1. **Laravel Scheduler (Primary for Hostinger hPanel / Windows Task Scheduler):**
   - Artisan command `php artisan sic:backup` (`app/Console/Commands/RunSystemBackupCommand.php`):
     - Options: `--if-due` (skip silently with exit 0 if not due), `--trigger=auto|manual` (default `auto`), `--actor=system-scheduler`.
   - Registered in `routes/console.php`:
     ```php
     Schedule::command('sic:backup --if-due')
         ->hourly()
         ->withoutOverlapping();
     ```
   - Running hourly with `--if-due` lets admin schedule changes (frequency or `runHour`) take effect dynamically with a single standard Hostinger cron job (`* * * * * php /path/to/artisan schedule:run`).
2. **Dashboard Overdue Fallback (Zero-Cron Safety Net for XAMPP / Unconfigured Hosting):**
   - `POST /api/system-backups/auto-check` under `staff.active` middleware (mirrors `POST /api/bookings/purge-expired-denied`).
   - Calls `SystemBackupService::runIfDue('system-auto-fallback')`. If not due or locked, returns immediately (`{ ran: false, reason: 'not_due' | 'disabled' | 'locked' }`). If due, executes the automatic backup, updates `settings.backup`, writes an `activity_logs` entry (`SYSTEM_BACKUP_AUTO`), prunes expired `auto` backups, and returns `{ ran: true, reason: 'completed' }`.
   - Frontend (`dashboard-controller.js`) invokes it once per staff dashboard load with a 1-hour `localStorage` throttle (`sic_last_auto_backup_check_ms`) alongside `runDailyDeniedAutoPurgeIfDue`.

### 5.4 Archive Verification, Streaming & Point-in-Time Restore

**Streaming I/O & Archive Limits:**
- Both `createBackup()` and `inspectArchive()` stream files from disk (`ZipArchive::addFile`, `getStream`, `hash_file`) rather than loading entire file contents into PHP memory.
- **Browser uploads (`isUploaded = true`):** capped at `min(50 MB, effectivePhpUploadLimit())` compressed (computed dynamically from PHP `upload_max_filesize` and `post_max_size`, and surfaced in `GET /api/system-backups` -> `serverLimits.maxUploadBytes` so the UI displays and checks the exact host limit before upload) and `200 MB` total uncompressed.
- **Server-stored archives (`isUploaded = false`):** validated with generous safety caps (`512 MB` compressed / `1 GB` uncompressed) so legitimate production sites with many facility photos and PDFs can never generate a backup they cannot restore.

**Verification (`SystemBackupService::inspectArchive(string $zipPath, bool $isUploaded = true)`):**
1. Enforce the compressed size cap for uploaded vs. server-stored archives.
2. Open with `ZipArchive`; validate every entry path:
   - Reject entries with `..`, leading `/`, backslashes `\`, null bytes, or paths outside:
     - `manifest.json`
     - `database.json`
     - `files/public/facilities/<safe-filename>`
     - `files/private/receipts/<safe-filename>`
     - `files/private/letters_of_intent/<safe-filename>`
   - Reject if total uncompressed size across entries exceeds the uncompressed cap (zip-bomb guard).
3. Parse `manifest.json` and `database.json`:
   - Require `manifest.format === 'SIC_SYSTEM_BACKUP_V1'` and `manifest.schemaVersion === 1`.
   - Stream-hash `database.json` and every `files/...` entry in the zip and require exact SHA-256 match against `manifest.checksums`.
   - Require all 14 core table keys to exist as arrays in `database.json['tables']`.
   - Require `users` array to contain at least one row with `role === 'admin'` and `status === 'Active'`.
4. Return normalized preview metadata (createdAt, trigger, createdBy, table counts, file counts, total bytes) without modifying live state.

**Live Traffic Gate During Restore (our call):**
- While `restoreFromArchive()` executes, it sets a cache flag `Cache::put('sic:restore-in-progress', true, 300)` (always cleared in `finally`).
- A lightweight middleware (`RejectDuringSystemRestore`) registered on web/API routes checks this flag and returns HTTP `503 Service Unavailable` (`{ message: 'A system backup restore is currently in progress. Please try again in a moment.' }`) for concurrent requests while allowing the active restore request itself to complete cleanly — preventing booking writes or receipt/LOI uploads from racing the DB commit and file swap.

**Point-in-Time Restore (`SystemBackupService::restoreFromArchive(string $zipPath, User $actor, string $sourceLabel, bool $isUploaded = true)`):**
1. Acquire `Cache::lock('sic:system-backup-lock', 300)`.
2. Run `inspectArchive($zipPath, $isUploaded)` — abort immediately on any validation or checksum error.
3. **Stage & verify files BEFORE mutating live state:** Extract all archive `files/public/facilities/*` and `files/private/*` into a temporary staging directory under `storage/app/private/backups/.staging_<uniq>/`, verifying every extracted file's SHA-256 checksum on disk. If extraction fails, abort before touching the database or live files.
4. **Automatic `pre-restore` safety snapshot:** Call `createBackup('pre-restore', $actor->email)` (internal lock-reentrant helper). If this fails, clean up staging and abort immediately.
5. **Enable restore-in-progress gate** (`Cache::put('sic:restore-in-progress', true, 300)`), wrapped in `try ... finally { Cache::forget(...); }`.
6. **Transactional database restore (MySQL + SQLite safe):**
   - Capture the server's current `settings.key = 'backup'` row beforehand.
   - Detect driver (`$driver = DB::connection()->getDriverName()`).
   - **Outside transaction** (required for SQLite!): disable foreign-key checks:
     - MySQL: `DB::statement('SET FOREIGN_KEY_CHECKS=0')`
     - SQLite: `DB::statement('PRAGMA foreign_keys = OFF')`
   - Inside `try { DB::transaction(function () { ... }); } finally { /* re-enable FK checks */ }`:
     - Delete rows from all 14 tables in reverse dependency order using `DB::table($table)->delete()` (never `TRUNCATE`, because MySQL `TRUNCATE` triggers an implicit commit and breaks transaction rollback).
     - Insert rows for all 14 tables in parent-before-child order in chunks of 200 rows per batch, normalizing any array/object values for JSON columns (`json_encode`) and preserving exact IDs and timestamps.
     - **Preserve server backup configuration (our call):** Re-apply the server's current `settings.key = 'backup'` row inside the same transaction so restoring an older snapshot never breaks the server's automatic schedule or overwrites latest `lastBackupFile`/`lastAutoRunAt` tracking (all other settings — `bookingId`, `signatories`, `system` — restore faithfully from the snapshot).
   - Re-enable FK checks in `finally`:
     - MySQL: `DB::statement('SET FOREIGN_KEY_CHECKS=1')`
     - SQLite: `DB::statement('PRAGMA foreign_keys = ON')`
7. **Staged file sync (after DB commit):**
   - Move/copy current live `facilities/`, `receipts/`, and `letters_of_intent/` files into a temporary `.rollback_<uniq>/` folder, move/write the pre-verified `.staging_<uniq>/` files into place, and remove `.rollback_<uniq>/` on success (or restore `.rollback_<uniq>/` and report the `pre-restore` archive filename if an unexpected filesystem error occurs). Always clean up `.staging_<uniq>/` in `finally`.
   - `storage/app/private/backups/` is untouched, so the `pre-restore` safety backup and all other saved backups remain intact on disk.
8. **Session Invalidation, Audit & Admin Continuity (our call):**
   - Append a `SYSTEM_BACKUP_RESTORE` record to `activity_logs` noting actor, source filename, pre-restore safety backup filename, and row/file counts.
   - When `config('session.driver') === 'database'` and the `sessions` table exists, delete all **other** active sessions (`DB::table('sessions')->where('id', '!=', session()->getId())->delete()`) so rolled-back or deactivated accounts cannot remain logged in.
   - Compute `currentAdminPreserved`: `true` iff a row exists in the restored `users` table matching **both** `$actor->id` **and** `strtolower($actor->email)` with `role === 'admin'` and `status === 'Active'`.
   - If `currentAdminPreserved === false`, immediately log out / invalidate the current session on the server before returning the HTTP 200 JSON payload so the UI displays a clear toast and redirects cleanly to `/admin`.

### 5.5 HTTP API Endpoints (`routes/web.php`)

Under `staff.active`:
- `POST /api/system-backups/auto-check` -> `SystemBackupController@autoCheck`

Under `['staff.active', 'staff.admin']` (True Admin only):
- `GET /api/system-backups` -> `SystemBackupController@index`
- `PUT /api/system-backups/settings` -> `SystemBackupController@updateSettings`
- `POST /api/system-backups/run` -> `SystemBackupController@runNow`
- `GET /api/system-backups/{filename}/download` -> `SystemBackupController@download`
- `POST /api/system-backups/inspect` -> `SystemBackupController@inspect`
- `POST /api/system-backups/restore` -> `SystemBackupController@restore` *(validates `password` via `Hash::check` and `confirmation === 'RESTORE SYSTEM'` server-side)*
- `DELETE /api/system-backups/{filename}` -> `SystemBackupController@destroy` *(validates `password` server-side)*

### 5.6 Admin Dashboard UI (`Backup & Cleanup` Tab)

Section 02 (**Database Backup & Recovery**) in `resources/views/dashboard.blade.php` is reorganized into clean, uniform-1px bordered cards (no thick accent stripes):

1. **Card A — Full-System & Automatic Backup** *(full-width card)*:
   - Header: title + live status pill (`Auto-Backup: Active` / `Auto-Backup: Paused`) + primary action button **Run Full Backup Now**.
   - Schedule controls bar: Enable/Disable toggle, Frequency (`Daily` / `Weekly`), Run Time (`00:00` – `23:00 PHT`), Keep Last (`1`–`90` auto backups), **Save Schedule** button, plus a subtle summary strip showing Last Backup, Next Scheduled Run, and what's included (`All 14 tables + facility photos, receipts & LOIs`).
   - **Saved Backups History Table**: Date/Time, Type badge (`Auto`, `Manual`, `Pre-Restore`), Summary (record count & file count), Size, and row actions (**Download `.zip`**, **Restore**, **Delete**).
2. **Card B — Restore from Backup File (`.zip` or Legacy `.json`)**:
   - Unified file dropzone accepting `.zip` (Full-System Backup) or `.json` (Legacy Bookings-Only Backup).
   - Also supports selecting a saved server backup from Card A's **Restore** action (opens a focused restore confirmation modal showing the verified manifest preview, requiring typing `RESTORE SYSTEM` + admin password).
   - For uploaded `.zip`: calls `POST /api/system-backups/inspect` to show exact counts of users, facilities, vehicles, bookings, settings, logs, and files before enabling restore.
   - For uploaded `.json`: preserves the existing client-side preview & non-destructive `BookingModel.restoreMany` flow.
3. **Card C — Export Bookings Report (Month or Year)**:
   - Keeps the existing period selector (Specific Month / Specific Year) with **Download Excel (`.xlsx`)** and **Download Bookings JSON (`.json`)** buttons unchanged for reporting workflows.

---

## 6. Builder's Discretion (Left to Implementation Plan)

- Exact CSS class naming and responsive breakpoints for the new Backup & Cleanup layout inside `resources/css/admin.css`.
- Exact helper method decomposition inside `SystemBackupService` and `BackupModel` (`resources/js/models/backup-model.js`, registered in `scripts/build-prod.js`).
- Exact PHPUnit test file organization (e.g., `tests/Feature/SystemBackupTest.php` and `tests/Unit/SystemBackupScheduleTest.php`) and investigating/fixing any Windows PHPUnit bootstrap path quirk encountered during test execution.
- Exact Hostinger hPanel cron documentation note (one-line helper text in the schedule card footer showing the optional `php artisan schedule:run` cron command for shared hosting).
