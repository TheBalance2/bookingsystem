# SIC Digital Reservation System — Laravel & MySQL Migration Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Migrate the San Isidro College Digital Reservation System from Firebase Auth/Firestore to a normalized PHP Laravel 11 + MySQL application with **authenticated Requester Accounts**, running natively on XAMPP and Hostinger / SIC's Laravel school domain with zero Firebase dependencies and 100% UI/UX parity.

**Architecture:** Restructure the workspace into a Laravel 11 application serving the 4 existing pages as Blade templates (`home`, `booking`, `admin`, `dashboard`) backed by **14 normalized MySQL `InnoDB` tables** with foreign keys (including `requester_profiles` and `bookings.requester_user_id`), Laravel Dual-Guard Session Auth (`web` for Staff, `requester` for Requesters) + CSRF, three-role RBAC middleware (`admin`, `facility_incharge`, `requester`), private disk storage for LOI PDFs and payment receipts, symlink-free facility media streaming, and Laravel `RateLimiter` + `Mail`. On the frontend, replace `firebase-config.js` with `api-client.js`, add `requester-auth-model.js` + Requester Sign-In/Register & `"My Bookings"` UI on `booking.blade.php` + Admin Requester Accounts oversight on `dashboard.blade.php`, and rewrite the 11 `resources/js/models/*.js` modules to use `fetch()` + HTTP polling (including a `{ docs, docChanges }` diff adapter for `BookingNotifier`).

**Tech Stack:** PHP 8.2 (`C:\xampp\php\php.exe`), Laravel 11, MySQL 8 / MariaDB (XAMPP + Hostinger), PHPUnit, Vanilla JS (MVC) + Vue.js 3.5.13, FullCalendar 6, jsPDF 2.5, SheetJS 0.20.3, Node.js (`terser`, `javascript-obfuscator`, `clean-css`).

**Spec:** `docs/superpowers/specs/2026-12-08-laravel-mysql-migration-design.md`

## Global Constraints

- Runtime: PHP 8.2+ (`C:\xampp\php\php.exe` locally) and MySQL/MariaDB (`InnoDB`, `utf8mb4_unicode_ci`), `APP_TIMEZONE=Asia/Manila`.
- Complete Firebase Removal: zero `firebase-config.js`, `firestore.rules`, `firebase.json`, `gstatic.com/firebasejs/*` scripts, `firebaseio.com`/`firebaseapp.com` CSP entries, or UI text mentioning `"Firebase"` / `"Firestore"` / `"firestore.rules"`.
- Preserve pre-migration snapshot on git branch `backup/firebase-pre-laravel` before restructuring root files.
- Relational 3NF MySQL schema: **14 domain tables** with explicit foreign keys (`users`, `requester_profiles`, `facilities`, `facility_images`, `classrooms`, `vehicles`, `drivers`, `departments`, `equipments`, `bookings` with `requester_user_id`, `booking_vehicles`, `booking_equipments`, `activity_logs`, `settings`) — never store bookings or files as NoSQL JSON/Base64 blobs in MySQL.
- Authenticated Requester Accounts: Landing page and `GET /api/public/schedule` remain public (zero PII), while `POST /api/public/bookings`, `lookup-receipt`, `{booking}/receipt`, and `GET /api/requester/bookings` enforce `requester.active` (`requester` guard) and bind bookings strictly to `requester_user_id`. Staff endpoints (`staff.active`, `staff.admin`) use `web` guard and strictly reject `role === 'requester'`.
- Filesystem storage: confidential LOI PDFs (up to `5 MB`, `%PDF-` magic-byte verified) and receipts (up to `5 MB`) in `storage/app/private/`; public facility photos in `storage/app/public/facilities/` streamed via `GET /media/facilities/{filename}` (no `public/storage` symlink dependency).
- XAMPP & Hostinger URL portability: root `.htaccess` + Blade `<meta name="app-base-url">` and `<meta name="csrf-token">` so `http://localhost/bookingsystem/`, `http://127.0.0.1:8000/`, and `https://sicreservations.com/` all work without `/public/` in URLs.
- Local `.env` defaults to `MAIL_MAILER=log`, `SESSION_DRIVER=database`, `CACHE_STORE=database`.

## Review Focus

1. **Mid-session staff deactivation (`status` flipped to `'Inactive'` while logged in):** Subsequent staff `/api/*` requests must immediately log out the session and return `403 { "code": "account-inactive" }`, and `GET /api/auth/me` must return `{ "user": null, "revoked": true }` so the browser redirects to `admin.html?reason=revoked`.
2. **Back-to-back vs. overlapping bookings & venue aliases:** Half-open intervals `[start, end)` must allow `08:00–12:00` followed by `12:00–15:00` on the same resource, while blocking overlaps across `"Conference Room"` / `"SDMC Conference Room"` / `"SMDC Conference Room"`, case-insensitive `classroom` names when facility is `"Classroom"`, shared vehicles, and assigned drivers.
3. **Spoofed non-PDF Letter of Intent or `> 5 MB` upload:** External bookings whose `letterOfIntentData.dataUrl` lacks `%PDF-` magic bytes (`0x25 0x50 0x44 0x46 0x2D`) or exceeds `5,242,880` bytes must fail with `422` without creating a `bookings` row, saving a disk file, or incrementing `settings.bookingId.nextSequence`.
4. **Unauthorized External receipt upload against mismatched requester/email or non-payable booking:** `POST /api/public/bookings/{booking}/receipt` must require `requester.active` and reject requests where `$booking->requester_user_id !== $requester->id`, `UPPER(referenceId)` + `LOWER(email)` do not match the booking, or `status !== 'Pending Payment'` (`401`/`403`/`422`), preventing cross-account tampering or reopening `Payment Under Review`/`Approved`/`Rejected` bookings.
5. **Firebase JSON backup restore with Firestore `{ seconds, nanoseconds }` timestamps, duplicates, and extra fields:** `POST /api/bookings/restore-backup` must parse Firestore timestamp objects and ISO strings, rebuild `booking_vehicles` and `booking_equipments` pivot rows, strip fields outside `ALLOWED_RESTORE_FIELDS`, skip existing `legacy_doc_id` or `reference_id`, and leave `settings.bookingId.nextSequence` unchanged.
6. **Requester authentication, role isolation & dual-guard session independence:** Unauthenticated guests must receive `401` on `POST /api/public/bookings`; a logged-in Requester must NEVER pass `staff.active` or `staff.admin` (and must receive `403 staff-role-required` if attempting `POST /api/auth/login`); a logged-in Requester must only see their own rows from `GET /api/requester/bookings`; mid-session Admin deactivation of a Requester must immediately revoke the `requester` guard (`403 account-inactive`) without terminating an active Staff `web` session in another tab.

---

### Task 1: Git Backup, Laravel 11 Scaffold, 13-Table MySQL Schema, Eloquent Models & Seeder

**Files:**
- Create: `composer.json`, `artisan`, `bootstrap/app.php`, `config/*`, `public/index.php`, `public/.htaccess`, `.htaccess`, `.env.example`, `phpunit.xml`
- Create: `database/migrations/0001_01_01_000000_create_users_table.php` (includes `sessions`), `0001_01_01_000001_create_cache_table.php`, `2026_12_08_000001_create_catalog_tables.php` (`facilities`, `facility_images`, `classrooms`, `vehicles`, `drivers`, `departments`, `equipments`), `2026_12_08_000002_create_bookings_tables.php` (`bookings`, `booking_vehicles`, `booking_equipments`), `2026_12_08_000003_create_activity_logs_and_settings_tables.php` (`activity_logs`, `settings`)
- Create: `app/Models/User.php`, `app/Models/Facility.php`, `app/Models/FacilityImage.php`, `app/Models/Classroom.php`, `app/Models/Vehicle.php`, `app/Models/Driver.php`, `app/Models/Department.php`, `app/Models/Equipment.php`, `app/Models/Booking.php`, `app/Models/BookingVehicle.php`, `app/Models/BookingEquipment.php`, `app/Models/ActivityLog.php`, `app/Models/Setting.php`
- Create: `database/seeders/SicDefaultDataSeeder.php`, `database/seeders/DatabaseSeeder.php`
- Move: `js/*` -> `resources/js/*`, `css/*` -> `resources/css/*`, `images/*` -> `public/images/*`, `*.html` -> temporary `resources/legacy-html/*.html` (converted to Blade in Task 6)
- Delete: `firebase.json`, `firestore.rules`, `resources/js/core/firebase-config.js`, `api/send-email.php`, `api/rate-limit.php`, `dist/*`
- Test: `tests/Feature/SchemaAndSeederTest.php`

**Interfaces:**
- Produces:
  - 13 Eloquent models in `App\Models\*`:
    - `User` (`createdBy()`, `bookings()`, `activityLogs()`; helper `isAdmin(): bool`, `isActive(): bool`)
    - `Facility` (`images(): HasMany` ordered by `sort_order`)
    - `FacilityImage` (`facility(): BelongsTo`)
    - `Classroom`, `Vehicle`, `Driver`, `Department`, `Equipment`
    - `Booking` (`facility(): BelongsTo`, `classroom(): BelongsTo`, `departmentRel(): BelongsTo`, `assignedDriver(): BelongsTo`, `createdByUser(): BelongsTo`, `vehicles(): HasMany` -> `BookingVehicle`, `equipments(): HasMany` -> `BookingEquipment`; casts `address_details => 'array'`, `archived => 'boolean'`, `has_letter_of_intent => 'boolean'`, `has_receipt => 'boolean'`, `is_special_booking => 'boolean'`, `start_date => 'date:Y-m-d'`, `end_date => 'date:Y-m-d'`, `denied_at => 'datetime'`, `archived_at => 'datetime'`, `receipt_uploaded_at => 'datetime'`)
    - `BookingVehicle`, `BookingEquipment`
    - `ActivityLog` (`actor(): BelongsTo`; `public $timestamps = false`, casts `details => 'array'`, `created_at => 'datetime'`)
    - `Setting` (`protected $primaryKey = 'key'`, `$incrementing = false`, `$keyType = 'string'`, `$timestamps = false`, casts `value => 'array'`, `updated_at => 'datetime'`; static helpers `Setting::getValue(string $key, array $default = []): array` and `Setting::putValue(string $key, array $value, ?int $userId = null): self`)
  - `SicDefaultDataSeeder`: idempotently seeds `admin@sic.edu.ph` (`Admin@1234`, role `admin`) and `fic@sic.edu.ph` (`Fic@1234`, role `facility_incharge`), 6 facilities, 3 classrooms, 2 vehicles, 2 drivers, 9 College departments, 8 equipments, and 3 `settings` rows (`bookingId`, `signatories`, `system`).

- [ ] **Step 1: Create `backup/firebase-pre-laravel` git branch and enable XAMPP `zip`/`gd` + Composer**

Run `git branch backup/firebase-pre-laravel` so the pre-migration commit is preserved. Uncomment `extension=zip` and `extension=gd` in `C:\xampp\php\php.ini` if commented, and download `composer.phar` into tools/workspace (excluded via `.gitignore`) if global `composer` is absent. Verify with `C:\xampp\php\php.exe -m` showing `zip` and `gd`.

- [ ] **Step 2: Scaffold Laravel 11 into the workspace and relocate frontend assets**

Create a clean Laravel 11 skeleton (`laravel/framework: ^11.0`), merge into workspace root preserving `.git/`, `.agents/`, `docs/`, `graphify-out/`, `scripts/`, `package.json`, `DEFENSE_STUDY_GUIDE.md`, `FACILITY_IN_CHARGE_MANUAL.md`, `SYSTEM_TECHNICAL_GUIDE.md`, and `SIC_Digital_Reservation_System_User_Manual.docx`. Move `js/` -> `resources/js/`, `css/` -> `resources/css/`, `images/` -> `public/images/`, and `*.html` -> `resources/legacy-html/`. Delete `firebase.json`, `firestore.rules`, `resources/js/core/firebase-config.js`, and `api/`. Configure root `.htaccess` rewriting requests into `public/` while blocking direct access to `.env`, `storage/`, `database/`, `resources/`, `tests/`, and `vendor/`. Set `APP_TIMEZONE=Asia/Manila` in `config/app.php` and `.env.example`, and configure `phpunit.xml` with `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:`.

- [ ] **Step 3: Write failing schema, foreign-key, and seeder test `tests/Feature/SchemaAndSeederTest.php`**

```php
public function test_migrations_and_seeder_populate_normalized_sic_schema(): void
{
    $this->seed(\Database\Seeders\DatabaseSeeder::class);
    $this->seed(\Database\Seeders\DatabaseSeeder::class); // idempotent second run

    $this->assertDatabaseCount('users', 2);
    $this->assertDatabaseHas('users', ['email' => 'admin@sic.edu.ph', 'role' => 'admin', 'status' => 'Active']);
    $this->assertDatabaseHas('users', ['email' => 'fic@sic.edu.ph', 'role' => 'facility_incharge', 'status' => 'Active']);
    $this->assertDatabaseCount('facilities', 6);
    $this->assertDatabaseCount('classrooms', 3);
    $this->assertDatabaseCount('vehicles', 2);
    $this->assertDatabaseCount('drivers', 2);
    $this->assertDatabaseCount('departments', 9);
    $this->assertDatabaseCount('equipments', 8);
    $this->assertSame(1, \App\Models\Setting::getValue('bookingId')['nextSequence']);

    $facility = \App\Models\Facility::first();
    $facility->images()->create(['image_path' => 'facilities/test.jpg', 'sort_order' => 0]);
    $booking = \App\Models\Booking::create([
        'reference_id' => 'SIC-2026-001',
        'user_type' => 'Internal',
        'facility_id' => $facility->id,
        'facility_name' => $facility->name,
        'first_name' => 'JUAN',
        'last_name' => 'DELA CRUZ',
        'middle_initial' => 'N/A',
        'contact_number' => '09171234567',
        'email' => 'juan@sic.edu.ph',
        'start_date' => '2026-12-15',
        'end_date' => '2026-12-15',
        'start_time' => '08:00',
        'end_time' => '10:00',
        'num_persons' => 20,
        'purpose' => 'Department Assembly',
        'status' => 'Pending',
    ]);
    $booking->vehicles()->create(['vehicle_name' => 'Toyota Grandia Van']);
    $booking->equipments()->create(['item_name' => 'Projector', 'quantity' => 1]);

    $booking->delete();
    $this->assertDatabaseCount('booking_vehicles', 0);
    $this->assertDatabaseCount('booking_equipments', 0);
}
```

- [ ] **Step 4: Run test to verify it fails**

Run: `C:\xampp\php\php.exe artisan test --filter=SchemaAndSeederTest`
Expected: FAIL (missing tables / models / `SicDefaultDataSeeder`).

- [ ] **Step 5: Implement migrations, 13 Eloquent models, and `SicDefaultDataSeeder`**

Create all migrations matching Spec Section 5.2 exact columns, types, indexes, and foreign keys (`ON DELETE CASCADE` on `facility_images`, `booking_vehicles`, `booking_equipments`; `ON DELETE SET NULL` on nullable `bookings`, `users`, `activity_logs`, `settings` FKs). Implement all 13 models in `app/Models/` and `SicDefaultDataSeeder` using the exact default catalog arrays from the existing JS models (`Gymnasium`, `Chapel`, `Guest House/College H.E`, `Field/Oval`, `Conference Room`, `Classroom`; `Room 101`, `Room 102`, `Room 201`; `Toyota Grandia Van`, `KIA Utility Van`; 2 sample drivers; 9 College schools; 8 equipments; `bookingId` `{ prefix: 'SIC', year: '2026', nextSequence: 1 }`, `signatories` `{ facilitiesInCharge: '', comptroller: '', generalAdminCoordinator: '', vpAdminFinance: '', ficContactEmail: 'rgantalao@sic.edu.ph' }`, `system` `{ testingMode: true }`).

- [ ] **Step 6: Run test to verify it passes**

Run: `C:\xampp\php\php.exe artisan test --filter=SchemaAndSeederTest`
Expected: PASS.

- [ ] **Step 7: Commit**

```powershell
git add -A
git commit -m "feat: scaffold Laravel 11 app with 13-table MySQL schema and SIC seeders"
```

---

### Task 2: Staff Session Authentication, RBAC Middleware, Direct Password Reset & Account Management API

**Files:**
- Create: `app/Http/Resources/UserResource.php`
- Create: `app/Http/Middleware/EnsureActiveStaff.php`, `app/Http/Middleware/EnsureTrueAdmin.php`
- Create: `app/Http/Controllers/AuthController.php`, `app/Http/Controllers/UserController.php`
- Modify: `bootstrap/app.php` (register middleware aliases `staff.active` and `staff.admin`), `routes/web.php`
- Test: `tests/Feature/StaffAuthAndUserManagementTest.php`

**Interfaces:**
- Consumes: `App\Models\User`, `App\Models\ActivityLog`
- Produces:
  - `UserResource::toArray($request): array` returning camelCase shape: `{ uid: (string) $id, email, lastName, firstName, middleInitial, fullName, contactNumber, position, role, status, createdBy: (string) ($created_by_user_id ?? ''), createdAt: ISO8601|null, updatedAt: ISO8601|null, lastLoginAt: ISO8601|null }`
  - Middleware aliases: `staff.active` (`EnsureActiveStaff`) and `staff.admin` (`EnsureTrueAdmin`)
  - Routes:
    - `POST /api/auth/login` -> `{ user: UserResource }` (`401` invalid credentials, `403 { code: 'account-inactive' }` if `Inactive`, `429 { code: 'auth/too-many-requests' }` after 5 failed attempts/min)
    - `POST /api/auth/logout` -> `{ ok: true }`
    - `GET /api/auth/me` -> `{ user: UserResource|null, revoked?: true }`
    - `POST /api/auth/reauthenticate` (`staff.active`) -> `{ ok: true }` (`422` wrong password)
    - `GET /api/users` (`staff.admin`) -> `{ users: UserResource[] }` (sorted admins first, then `full_name`)
    - `POST /api/users` (`staff.admin`) -> `{ user: UserResource }` (validates unique email, PH mobile `^09\d{9}$`, password >= 8 chars with letter + digit)
    - `PATCH /api/users/{user}` (`staff.admin`) -> `{ user: UserResource }` (optional `password` update; blocks self-deactivation and deactivating last active admin)
    - `POST /api/users/{user}/reset-password` (`staff.admin`) -> `{ ok: true }` (validates `adminPassword` against current user + `newPassword` >= 8 chars with letter + digit, updates hash, writes `ACCOUNT_PASSWORD_RESET` in `activity_logs`)
    - `DELETE /api/users/{user}` (`staff.admin`) -> `{ ok: true }` (blocks self-delete and deleting last active admin)

- [ ] **Step 1: Write failing auth, revocation, RBAC, and account lifecycle test `tests/Feature/StaffAuthAndUserManagementTest.php`**

Include tests for:
1. Valid login updates `last_login_at` and returns `uid` as string; 6th bad login returns `429` with `code: 'auth/too-many-requests'`.
2. **Review Focus #1 (`test_deactivated_staff_session_is_immediately_logged_out_and_blocked`):** Login as FIC, flip `$fic->update(['status' => 'Inactive'])`, assert `GET /api/users` or protected staff route returns `403` with `code === 'account-inactive'` and invalidates auth session; also assert `GET /api/auth/me` on an inactive logged-in user logs them out and returns `{ "user": null, "revoked": true }`.
3. FIC receives `403` on `staff.admin` routes (`POST /api/users`, `DELETE /api/users/{id}`).
4. True Admin creates FIC account, resets FIC password via `POST /api/users/{user}/reset-password` (verifying `adminPassword` check and new login works), and is blocked (`422`) from deactivating or deleting themselves or the last active Admin.

- [ ] **Step 2: Run test to verify it fails**

Run: `C:\xampp\php\php.exe artisan test --filter=StaffAuthAndUserManagementTest`
Expected: FAIL (`404` routes not defined).

- [ ] **Step 3: Implement `UserResource`, `EnsureActiveStaff`, `EnsureTrueAdmin`, `AuthController`, and `UserController`**

Register `staff.active` and `staff.admin` aliases in `bootstrap/app.php`. In `EnsureActiveStaff`, check `$user = $request->user()`; if unauthenticated return `401 { message: 'Unauthenticated.' }`; if `$user->status !== 'Active'`, call `Auth::guard('web')->logout()`, invalidate session, and return `403 { code: 'account-inactive', message: 'Your account has been deactivated.' }`. Wire routes in `routes/web.php`.

- [ ] **Step 4: Run test to verify it passes**

Run: `C:\xampp\php\php.exe artisan test --filter=StaffAuthAndUserManagementTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Http/Resources/UserResource.php app/Http/Middleware app/Http/Controllers/AuthController.php app/Http/Controllers/UserController.php bootstrap/app.php routes/web.php tests/Feature/StaffAuthAndUserManagementTest.php
git commit -m "feat: add Laravel session auth, RBAC middleware, and staff user management API"
```

---

### Task 3: Catalogs, Symlink-Free Facility Media, Settings & Immutable Activity Logs API

**Files:**
- Create: `app/Http/Controllers/FacilityController.php`, `app/Http/Controllers/MediaController.php`, `app/Http/Controllers/ClassroomController.php`, `app/Http/Controllers/VehicleController.php`, `app/Http/Controllers/DriverController.php`, `app/Http/Controllers/DepartmentController.php`, `app/Http/Controllers/EquipmentController.php`, `app/Http/Controllers/SettingController.php`, `app/Http/Controllers/ActivityLogController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/CatalogSettingsAndAuditLogTest.php`

**Interfaces:**
- Consumes: `Facility`, `FacilityImage`, `Classroom`, `Vehicle`, `Driver`, `Department`, `Equipment`, `Setting`, `ActivityLog`, `staff.active`, `staff.admin`
- Produces:
  - Public read routes:
    - `GET /api/facilities` -> `{ facilities: [{ id: string, name, description, capacity, status, visibility, amenities: string[], thumbnail: string|null, order: int }] }`
    - `GET /api/facilities/{facility}/images` -> `{ images: string[] }` (full `/media/facilities/{filename}` URLs)
    - `GET /media/facilities/{filename}` -> binary image response from `storage/app/public/facilities/{filename}` with `Cache-Control` header (basename-validated against path traversal)
    - `GET /api/classrooms`, `GET /api/vehicles`, `GET /api/departments`, `GET /api/equipments` -> `{ items: [...] }` with string `id` and `order` (`headName` uppercased on departments; `maxQty` int|null on equipments)
    - `GET /api/settings/{key}` (`key` in `bookingId|signatories|system`) -> `{ setting: array }`
  - Staff routes (`staff.active`):
    - `GET /api/drivers` -> `{ items: [...] }`
    - `PUT|PATCH /api/settings/signatories` -> `{ setting: array }`
    - `POST /api/activity-logs` -> `{ id: string }` (stamps authenticated user's `id`, `email`, `full_name`, `role`, `month_key`, `created_at`)
  - True Admin routes (`staff.admin`):
    - `POST /api/facilities`, `PUT|PATCH /api/facilities/{facility}`, `DELETE /api/facilities/{facility}` (decodes any `data:image/(jpeg|png|webp);base64,...` entries in `images[]` to `storage/app/public/facilities/{uuid}.{ext}`, retains existing `/media/facilities/...` entries, deletes orphaned image files on update/delete)
    - `POST`, `PUT|PATCH`, `DELETE` for `/api/classrooms`, `/api/vehicles`, `/api/drivers`, `/api/departments`, `/api/equipments`
    - `PUT|PATCH /api/settings/bookingId`, `PUT|PATCH /api/settings/system`
    - `GET /api/activity-logs?month=YYYY-MM` -> `{ logs: [{ id: string, actorUid, actorEmail, actorName, actorRole, action, category, targetId, targetLabel, details, monthKey, createdAt: ISO8601 }] }` (newest first)
    - `DELETE /api/activity-logs/{monthKey}` -> `{ deletedCount: int }`

- [ ] **Step 1: Write failing test `tests/Feature/CatalogSettingsAndAuditLogTest.php`**

Test:
1. Admin creates facility with a real 1x1 PNG `data:image/png;base64,...` image; `GET /api/facilities/{id}/images` returns a `/media/facilities/*.png` URL (no Base64 stored in MySQL), `GET /media/facilities/{filename}` streams `200 image/png`, `GET /media/facilities/..%2F.env` returns `404`, and deleting the facility removes `facility_images` rows and disk file.
2. Department `headName` auto-uppercases; FIC can update `PUT /api/settings/signatories` and write `POST /api/activity-logs`, but receives `403` on `PUT /api/settings/system`, `PUT /api/settings/bookingId`, `POST /api/equipments`, and `GET /api/activity-logs`.
3. Admin lists logs for `2026-12` newest-first and purges `2026-12` via `DELETE /api/activity-logs/2026-12`.

- [ ] **Step 2: Run test to verify it fails**

Run: `C:\xampp\php\php.exe artisan test --filter=CatalogSettingsAndAuditLogTest`
Expected: FAIL.

- [ ] **Step 3: Implement catalog controllers, `MediaController`, `SettingController`, and `ActivityLogController`**

Use `Storage::disk('public')` for `facilities/` files so `Storage::fake('public')` works cleanly in tests. Reject invalid image MIME/base64 with `422`. Wire all routes in `routes/web.php`.

- [ ] **Step 4: Run test to verify it passes**

Run: `C:\xampp\php\php.exe artisan test --filter=CatalogSettingsAndAuditLogTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Http/Controllers routes/web.php tests/Feature/CatalogSettingsAndAuditLogTest.php
git commit -m "feat: add catalog CRUD, symlink-free facility media, settings, and audit log APIs"
```

---

### Task 4: Requester Accounts Schema (`requester_profiles` & `bookings.requester_user_id`), Dual-Guard Session Auth, Registration/Login API & Staff Guard Hardening

**Files:**
- Modify: `database/migrations/0001_01_01_000000_create_users_table.php` (extend `users.role` enum to `['admin', 'facility_incharge', 'requester']` so both MySQL and SQLite enforce native constraints cleanly)
- Create: `database/migrations/2026_12_10_000001_add_requester_profiles_and_booking_owner.php` (`requester_profiles` table + `bookings.requester_user_id` FK → `users.id` `ON DELETE SET NULL`, indexed)
- Create: `app/Models/RequesterProfile.php`, `app/Http/Resources/RequesterResource.php`, `app/Http/Middleware/EnsureActiveRequester.php`, `app/Http/Controllers/RequesterAuthController.php`
- Modify: `config/auth.php` (register `'requester'` session guard backed by `'users'` provider)
- Modify: `bootstrap/app.php` (register middleware alias `'requester.active' => EnsureActiveRequester::class`)
- Modify: `app/Models/User.php` (`requesterProfile(): HasOne`, `submittedBookings(): HasMany` via `requester_user_id`, `isStaff(): bool`, `isRequester(): bool`), `app/Models/Booking.php` (`requester_user_id` fillable + `requester(): BelongsTo`)
- Modify: `app/Http/Middleware/EnsureActiveStaff.php` (reject non-staff roles with `403 { code: 'staff-role-required' }`, guard-scoped logout that preserves an active `requester` guard if signed in simultaneously)
- Modify: `app/Http/Controllers/AuthController.php` (reject `role === 'requester'` on `POST /api/auth/login` with `403 { code: 'staff-role-required' }`; guard-scoped `logout` and `me` using `Auth::guard('web')`)
- Modify: `app/Http/Controllers/UserController.php` (`GET /api/users?role=staff|requester|all` defaulting to staff; allow True Admin to deactivate/reactivate/reset-password/delete requester accounts safely without unintended role escalation)
- Modify: `app/Http/Resources/UserResource.php` (include optional `requesterProfile` summary when loaded / requester role)
- Modify: `database/seeders/SicDefaultDataSeeder.php` (idempotently seed `requester.internal@sic.edu.ph` / `Requester@1234` and `requester.external@example.com` / `Requester@1234` with `RequesterProfile`)
- Modify: `routes/web.php`, `tests/Feature/SchemaAndSeederTest.php`
- Test: `tests/Feature/RequesterAuthTest.php`

**Interfaces:**
- Consumes: `User`, `Department`, `Setting`, `ActivityLog`, `staff.active`, `staff.admin`
- Produces:
  - `App\Models\RequesterProfile` (`user(): BelongsTo`, `departmentRel(): BelongsTo`, `address_details => 'array'`)
  - `Auth::guard('requester')` isolated session guard & middleware alias `requester.active` (`EnsureActiveRequester`)
  - `RequesterResource::toArray($request): array` returning `{ uid: string, email, lastName, firstName, middleInitial, fullName, contactNumber, position, role: 'requester', status, requesterType: 'Internal'|'External', departmentId: string|null, department, parentDepartment, collegeSchool, officeHead, employeeId, agencyType, agencyName, officeName, organization, address, shortAddress, addressDetails, createdAt, updatedAt, lastLoginAt }`
  - Routes:
    - `POST /api/requester/register` (`throttle:10,1`) -> `201 { user: RequesterResource }` (validates unique email, password `min:8` letter+digit+`passwordConfirmation`, PH mobile `^09\d{9}$`, `requesterType` `Internal|External`; enforces `@sic.edu.ph`/`@gmail.com` for `Internal` when `settings/system.testingMode === false`; creates `users` + `requester_profiles` in `DB::transaction()`; logs `REQUESTER_REGISTERED` to `activity_logs`; logs into `requester` guard)
    - `POST /api/requester/login` -> `{ user: RequesterResource }` (`5` attempts/min per email+IP -> `429 auth/too-many-requests`; `401 auth/invalid-credential`; `403 requester-role-required` for staff; `403 account-inactive` if deactivated)
    - `POST /api/requester/logout` -> `{ ok: true }` (logs out only `requester` guard; invalidates session only if `web` guard is not logged in)
    - `GET /api/requester/me` -> `{ user: RequesterResource|null, revoked?: true }` (forces `requester` logout if deactivated or deleted)
    - `PATCH /api/requester/profile` (`requester.active`) -> `{ user: RequesterResource }` (updates profile fields and optional password requiring `currentPassword`)
    - Extended `GET /api/users?role=staff|requester|all` (`staff.admin`) -> `{ users: UserResource[] }` (default `staff` preserves existing Staff table behavior; `requester` lists registered requesters with their `requesterProfile`)

- [ ] **Step 1: Write failing test `tests/Feature/RequesterAuthTest.php` and update `tests/Feature/SchemaAndSeederTest.php`**

Cover:
1. Self-registration creates `users` (`role = 'requester'`, Bcrypt hashed password) + 1:1 `requester_profiles`, writes `REQUESTER_REGISTERED` to `activity_logs`, enforces Internal `@sic.edu.ph`/`@gmail.com` domain when `settings/system.testingMode === false`, and signs in the `requester` guard (`GET /api/requester/me` returns profile).
2. **Review Focus #6 (`test_requester_cannot_access_staff_portal_or_apis_and_dual_guards_stay_isolated`):**
   - Requester attempting `POST /api/auth/login` receives `403 { code: 'staff-role-required' }`.
   - Logged-in Requester (`requester` guard) calling `GET /api/users`, `GET /api/drivers`, or `POST /api/activity-logs` receives `401` (not authenticated on `web` guard).
   - Even if a requester model were forced onto `web` guard, `EnsureActiveStaff` rejects it with `403 { code: 'staff-role-required' }`.
   - Staff (`admin@sic.edu.ph`) on `web` guard and Requester on `requester` guard can stay logged in simultaneously in the same session; calling `POST /api/requester/logout` leaves `GET /api/auth/me` authenticated as Admin, and vice versa.
3. Mid-session deactivation by Admin (`PATCH /api/users/{requester}` with `status: 'Inactive'`) causes the Requester's next `PATCH /api/requester/profile` call to return `403 { code: 'account-inactive' }` and `GET /api/requester/me` to return `{ user: null, revoked: true }`.
4. `GET /api/users` defaults to staff (`admin` + `facility_incharge`), while `GET /api/users?role=requester` returns registered requesters with their `requesterType` and Admin can reset a requester's password via `POST /api/users/{requester}/reset-password`.
5. Update `SchemaAndSeederTest` to verify 4 seeded accounts (2 staff + 2 demo requesters) and `requester_profiles` cascade delete + `bookings.requester_user_id` `nullOnDelete`.

- [ ] **Step 2: Run tests to verify they fail**

Run: `C:\xampp\php\php.exe artisan test --filter=RequesterAuthTest`
Expected: FAIL.

- [ ] **Step 3: Implement schema migration, models, `requester` guard, middleware, controllers & seeder**

Wire `requester` guard in `config/auth.php`, `requester.active` in `bootstrap/app.php`, harden `EnsureActiveStaff` & `AuthController`, implement `RequesterProfile`, `RequesterResource`, `EnsureActiveRequester`, `RequesterAuthController`, extend `UserController` + `SicDefaultDataSeeder`, and add routes in `routes/web.php`.

- [ ] **Step 4: Run full test suite to verify Task 1–4 tests all pass**

Run: `C:\xampp\php\php.exe artisan test`
Expected: PASS (zero regressions in `SchemaAndSeederTest`, `StaffAuthAndUserManagementTest`, `CatalogSettingsAndAuditLogTest`, `SubdirectoryRoutingTest`, plus all `RequesterAuthTest` cases green).

- [ ] **Step 5: Commit**

```powershell
git add -A
git commit -m "feat: add requester accounts, requester_profiles schema, dual-guard auth, and staff RBAC hardening"
```

---

### Task 5: Conflict Detection Service, Authenticated Requester & Staff Booking Lifecycle, Private Uploads & PDF Payload API

**Files:**
- Create: `app/Services/ConflictDetectionService.php`
- Create: `app/Http/Resources/BookingResource.php`
- Create: `app/Http/Requests/StoreBookingRequest.php`, `app/Http/Requests/UpdateBookingStatusRequest.php`
- Create: `app/Http/Controllers/PublicBookingController.php`, `app/Http/Controllers/BookingController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/BookingLifecycleTest.php`

**Interfaces:**
- Consumes: `Booking`, `BookingVehicle`, `BookingEquipment`, `Facility`, `Classroom`, `Vehicle`, `Driver`, `Department`, `Setting`, `User`, `RequesterProfile`, `requester.active`, `staff.active`
- Produces:
  - `ConflictDetectionService`:
    - `normalizeFacility(?string $name): string` (`"conference room" | "smdc conference room" | "sdmc conference room"` -> `"sdmc conference room"`; `/^class\s*rooms?$/i` -> `"classroom"`)
    - `findConflicts(array $target, ?int $excludeBookingId = null, array $statuses = ['Approved']): array` returning matching `Booking` records with `reasons: string[]` using strict half-open interval `(newStart < existingEnd && newEnd > existingStart)` across facility, exact classroom, shared vehicles, and assigned driver (`assigned_driver_id` or case-insensitive `assigned_driver_name`).
  - `BookingResource::toArray($request): array` returning exact frontend camelCase shape: `id` (string), `referenceId`, `requesterUserId` (string|null), `userType`, `firstName`, `lastName`, `middleInitial`, `name`, `contactPerson`, `department`, `parentDepartment`, `collegeSchool`, `officeHead`, `position`, `employeeId`, `agencyType`, `agencyName`, `officeName`, `organization`, `agency` (alias of `agency_name`), `contactNumber`, `email`, `address`, `shortAddress`, `addressDetails`, `facility` (`facility_name`), `classroom` (`classroom_name`), `vehicle` (`string[]` from `vehicles` pivot), `destination`, `assignedDriverId` (string), `assignedDriverName`, `assignedDriverPhone`, `date` (`start_date`), `startDate`, `endDate`, `startTime`, `endTime`, `numPersons` (string), `purpose`, `equipment` (`[{ item, qty }]` from `equipments` pivot), `otherEquipment`, `considerations`, `dateSubmitted`, `status`, `denialReason`, `deniedAt` (ISO8601|null), `archived`, `archivedAt`, `archivedBy`, `archiveYear`, `hasLetterOfIntent`, `letterOfIntentFileName`, `hasReceipt`, `receiptUploadedAt` (ISO8601|null), `isSpecialBooking`, `createdByAdmin`, `createdAt` (ISO8601), `updatedAt` (ISO8601).
  - Routes:
    - `GET /api/public/schedule` (public — no login required) -> `{ bookings: [{ id, facility, classroom, vehicle: string[], userType, status, date, startDate, endDate, startTime, endTime }] }` (excludes `archived = true` and `status = 'Rejected'`, contains zero PII)
    - `POST /api/public/bookings` & `POST /api/requester/bookings` (`requester.active`) -> `{ referenceId: string, id: string }` (stamps `requester_user_id = $requester->id` and binds `email` to `$requester->email`; `401` if guest; `409` if overlapping `Approved` booking exists; `422` validation failure)
    - `GET /api/requester/bookings` (`requester.active`) -> `{ bookings: BookingResource[] }` (strictly filtered to `requester_user_id = $requester->id` and `archived = false`, newest first)
    - `POST /api/public/bookings/lookup-receipt` (`requester.active`, `throttle:15,1`) -> `{ booking: { id, referenceId, status } | null }` (scoped to `requester_user_id = $requester->id` + `UPPER(reference_id)` + `LOWER(email)`)
    - `POST /api/public/bookings/{booking}/receipt` (`requester.active`, `throttle:10,1`) -> `{ ok: true, status: 'Payment Under Review' }` (requires `$booking->requester_user_id === $requester->id`, matching `referenceId` + `email`, and `status === 'Pending Payment'`)
    - `GET /api/public/bookings/{booking}/approved-pdf` -> `{ booking: BookingResource }` (`404` unless `status === 'Approved'` and `!archived`)
    - `GET /api/bookings` (`staff.active`) -> `{ bookings: BookingResource[] }`
    - `POST /api/bookings/special` (`staff.active`) -> `{ booking: BookingResource, referenceId: string }` (`409` on Approved conflict)
    - `PATCH /api/bookings/{booking}/status` (`staff.active`) -> `{ booking: BookingResource }` (`409` if approving overlaps an existing Approved facility/classroom/vehicle/driver; sets `denied_at` when `Rejected`; saves optional `pdfFormToken`, `assignedDriverId`, `assignedDriverName`, `assignedDriverPhone`, `denialReason`)
    - `GET /api/bookings/{booking}/receipt` (`staff.active`) -> `{ dataUrl: string, uploadedAt: string|null }`
    - `GET /api/bookings/{booking}/letter-of-intent` (`staff.active`) -> `{ dataUrl: string, fileName: string, uploadedAt: string|null }`

- [ ] **Step 1: Write failing test `tests/Feature/BookingLifecycleTest.php`**

Cover:
1. Unauthenticated guest calling `POST /api/public/bookings`, `GET /api/requester/bookings`, or `POST /api/public/bookings/{booking}/receipt` receives `401` and creates zero database rows; `GET /api/public/schedule` remains `200` for guests with zero PII.
2. Authenticated Internal requester booking allocates `SIC-2026-001`, stamps `requester_user_id` and enforces authenticated account `email` (ignoring any spoofed `email` in request body), resolves `facility_id` + `booking_vehicles` + `booking_equipments`, and appears only in that requester's `GET /api/requester/bookings` (never in another requester's list).
3. **Review Focus #2 (`test_conflict_detection_allows_back_to_back_and_catches_facility_classroom_and_driver_overlaps`):** Approve `08:00–12:00` on `"Conference Room"`; verify `12:00–15:00` on `"SDMC Conference Room"` succeeds (back-to-back allowed), `10:00–13:00` on `"SDMC Conference Room"` is blocked (`409`), `"Classroom"` `Room 101` allows concurrent `Room 102` but blocks `room 101`, and approving two vehicle bookings with the same `assignedDriverId` on overlapping times fails (`409`).
4. **Review Focus #3 (`test_external_booking_rejects_non_pdf_magic_bytes_without_advancing_sequence`):** Submit External booking (as authenticated External requester) with `data:application/pdf;base64,` wrapping `"HELLO NOT A PDF"`; assert `422`, `bookings` count unchanged, `Storage::disk('local')` empty, and `bookingId.nextSequence` unchanged. Valid `%PDF-1.4...` payload creates private file in `letters_of_intent/` readable only by `staff.active`.
5. **Review Focus #4 (`test_receipt_upload_requires_owning_requester_matching_reference_and_payable_status`):** External booking in `Pending Payment` rejects receipt upload from a different signed-in requester (`403`), wrong email/ref (`403`), or after booking becomes `Payment Under Review`/`Approved`/`Rejected` (`422`), and accepts valid JPEG data URL from the owning requester with matching `referenceId` + `email`, transitioning status to `Payment Under Review`.
6. When `settings/system.testingMode === false`, `POST /api/public/bookings` rejects past dates, `< 3` days advance notice, outside `08:00–17:00` (`Carbon::setTestNow`), and non-`@sic.edu.ph`/`@gmail.com` Internal emails.

- [ ] **Step 2: Run test to verify it fails**

Run: `C:\xampp\php\php.exe artisan test --filter=BookingLifecycleTest`
Expected: FAIL.

- [ ] **Step 3: Implement `ConflictDetectionService`, `BookingResource`, `StoreBookingRequest`, `PublicBookingController`, and `BookingController`**

Store confidential LOIs (`letters_of_intent/{bookingId}.pdf`) and receipts (`receipts/{bookingId}.{ext}`) on `Storage::disk('local')` (mapped to `storage/app/private` in Laravel 11 `config/filesystems.php`). Inside `DB::transaction()`, lock the `bookingId` row in `settings` with `Setting::where('key', 'bookingId')->lockForUpdate()->first()` before formatting `SIC-YYYY-NNN` (zero-padded to at least 3 digits).

- [ ] **Step 4: Run test to verify it passes**

Run: `C:\xampp\php\php.exe artisan test --filter=BookingLifecycleTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Services/ConflictDetectionService.php app/Http/Resources/BookingResource.php app/Http/Requests app/Http/Controllers/PublicBookingController.php app/Http/Controllers/BookingController.php routes/web.php tests/Feature/BookingLifecycleTest.php
git commit -m "feat: implement authenticated booking lifecycle, conflict engine, and private LOI/receipt storage"
```

---

### Task 6: Admin Booking Data Management, Rate Limiter & Laravel Mail API

**Files:**
- Modify: `app/Http/Controllers/BookingController.php`, `routes/web.php`
- Create: `app/Http/Controllers/RateLimitController.php`, `app/Http/Controllers/EmailController.php`
- Create: `app/Mail/ReservationNotificationMail.php`, `resources/views/emails/reservation-notification.blade.php`
- Test: `tests/Feature/BookingAdminAndMailTest.php`

**Interfaces:**
- Consumes: `Booking`, `BookingVehicle`, `BookingEquipment`, `BookingResource`, `Setting`, `staff.active`, `staff.admin`
- Produces:
  - Booking data-management routes:
    - `POST /api/bookings/{booking}/archive` (`staff.admin`) -> `{ archived: true, archiveYear: int }` (only `status === 'Rejected'`; `422` otherwise)
    - `POST /api/bookings/archive-year` (`staff.admin`) -> `{ archivedCount: int }` (validates `year < currentYear`, archives all non-archived bookings whose `start_date` year matches `year`)
    - `POST /api/bookings/restore-archived` (`staff.admin`) -> `{ restoredCount: int }` (accepts `ids: int[]`)
    - `POST /api/bookings/purge-expired-denied` (`staff.active`) -> `{ purgedCount: int, purgedRefs: string[], stampedCount: int }` (stamps `Rejected` rows missing `denied_at` with `now()`; permanently deletes `Rejected` rows with `denied_at <= now()->subDays(30)` plus private receipt/LOI files)
    - `DELETE /api/bookings/{booking}` (`staff.admin`) -> `{ ok: true }` (requires `status === 'Rejected' && archived === true`, else `422`; deletes private receipt/LOI files)
    - `POST /api/bookings/bulk-delete` (`staff.admin`) -> `{ deletedCount: int }` (accepts `ids: int[]`, deletes rows + private files)
    - `POST /api/bookings/restore-backup` (`staff.admin`) -> `{ restoredCount: int, skippedCount: int }` (accepts `items: array`, whitelists `ALLOWED_RESTORE_FIELDS`, parses Firestore `{ seconds, nanoseconds }` & ISO timestamps, populates `booking_vehicles` & `booking_equipments`, skips duplicates by `legacy_doc_id` or `reference_id`, preserves `bookingId.nextSequence`)
  - Rate-limit & Mail routes:
    - `POST /api/rate-limit` and `POST /api/rate-limit.php` -> `{ ok: true, emailToken: string }` or `429 { ok: false, blocked: true, reason: 'email'|'ip', retryAfterSeconds: int, message: string }` (max `3` per `5 min` per email, max `5` per `5 min` per IP; stores single-use `emailToken` in `Cache` for 10 minutes bound to normalized email)
    - `POST /api/send-email` and `POST /api/send-email.php` -> `{ ok: true, provider: 'laravel-mail' }` (accepts existing `EmailService` payload keys `to_email`, `to_name`, `facility`, `vehicle`, `destination`, `driver_name`, `driver_phone`, `date`, `start_time`, `end_time`, `purpose`, `status`, `reference_id`, `email_token`, `message`, `denial_reason`, `contact_email`, `pdf_download_url`, `pdf_base64`, `pdf_filename`; requires active staff session on `web` guard — never `requester` guard alone — OR valid single-use `email_token` matching `to_email`; attaches decoded `%PDF-` `pdf_base64` when provided; suppresses identical replay within 60s)

- [ ] **Step 1: Write failing test `tests/Feature/BookingAdminAndMailTest.php`**

Cover:
1. Single archive rejects `Approved`/`Pending` (`422`), archives `Rejected`; permanent `DELETE /api/bookings/{id}` rejects unarchived `Rejected` (`422`) and deletes archived `Rejected` + its private receipt/LOI files; `archive-year` rejects current/future year (`422`) and archives past-year bookings; `restore-archived` restores them.
2. `purge-expired-denied` stamps legacy `Rejected` rows lacking `denied_at` without deleting them, and deletes `Rejected` rows where `denied_at` is 31 days ago along with their private files.
3. **Review Focus #5 (`test_json_backup_restore_handles_firestore_timestamps_pivots_duplicates_and_whitelist`):** Restore a JSON backup payload with `_docId: 'fs_abc123'`, `createdAt: { seconds: 1765000000, nanoseconds: 0 }`, `vehicle: ['Toyota Grandia Van']`, `equipment: [{ item: 'Projector', qty: 2 }]`, and `maliciousField: 'drop'`; assert booking + pivot rows are created, duplicate second import increments `skippedCount`, and `settings.bookingId.nextSequence` is untouched.
4. `POST /api/rate-limit` blocks 4th request for same email within 5 minutes (`429`, `reason: 'email'`), and `POST /api/send-email` (`Mail::fake()`) rejects missing/replayed `email_token` for guests (`403`), accepts valid `email_token` once, allows authenticated staff without `email_token`, and attaches the PDF on `ReservationNotificationMail`.

- [ ] **Step 2: Run test to verify it fails**

Run: `C:\xampp\php\php.exe artisan test --filter=BookingAdminAndMailTest`
Expected: FAIL.

- [ ] **Step 3: Implement data-management actions, `RateLimitController`, `EmailController`, and `ReservationNotificationMail`**

Port the clean HTML reservation summary layout from the former `send-email.php` into `resources/views/emails/reservation-notification.blade.php` (escaping all fields via Blade `{{ }}`), strip CR/LF from subject/recipient headers, validate `%PDF-` header before attaching decoded `pdf_base64` (`<= 2.5 MB`), and wire routes (including `.php` aliases) in `routes/web.php`.

- [ ] **Step 4: Run test to verify it passes**

Run: `C:\xampp\php\php.exe artisan test --filter=BookingAdminAndMailTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Http/Controllers app/Mail resources/views/emails routes/web.php tests/Feature/BookingAdminAndMailTest.php
git commit -m "feat: add booking archive/purge/restore endpoints, Laravel rate limiter, and mail delivery"
```

---

### Task 7: Blade Views (with Requester Auth & My Bookings), Page Routes, Frontend `ApiClient` + 12 `fetch()`/Polling JS Models & Production Bundle Build

**Files:**
- Create: `app/Http/Controllers/PageController.php`
- Create: `resources/views/home.blade.php`, `resources/views/booking.blade.php`, `resources/views/admin.blade.php`, `resources/views/dashboard.blade.php`
- Create: `resources/js/core/api-client.js`, `resources/js/models/requester-auth-model.js`
- Modify: `resources/js/models/auth-model.js`, `resources/js/models/user-model.js`, `resources/js/models/settings-model.js`, `resources/js/models/facility-model.js`, `resources/js/models/classroom-model.js`, `resources/js/models/vehicle-model.js`, `resources/js/models/driver-model.js`, `resources/js/models/department-model.js`, `resources/js/models/equipment-model.js`, `resources/js/models/activity-log-model.js`, `resources/js/models/booking-model.js`
- Modify: `resources/js/controllers/account-controller.js`, `resources/js/controllers/booking-controller.js`, `resources/js/controllers/dashboard-controller.js`, `resources/js/controllers/data-management-controller.js`, `resources/js/services/email-service.js`, `resources/js/services/rate-limit-service.js`, `resources/js/vue-apps/login-app.js`
- Modify: `scripts/build-prod.js`, `package.json`, `routes/web.php`
- Delete: `resources/legacy-html/`
- Test: `tests/Feature/BladePagesAndZeroFirebaseTest.php`

**Interfaces:**
- Consumes: All `/api/*` endpoints from Tasks 2–6
- Produces:
  - Web routes in `routes/web.php`: `GET /` & `GET /index.html` (`home`), `GET /booking` & `GET /booking.html` (`booking`), `GET /admin` & `GET /admin.html` (`admin`), `GET /dashboard` & `GET /dashboard.html` (`dashboard`).
  - `window.ApiClient` (`resources/js/core/api-client.js`):
    - Sets `window.APP_PUBLIC_BASE_URL` from `<meta name="app-base-url">` (with trailing `/`) and initializes `window.SIC_TESTING_MODE = true`.
    - `request(method, path, body)`: prefixes relative `/api/...` paths with base URL, attaches `X-CSRF-TOKEN` + `Accept: application/json` + `credentials: 'same-origin'`, throws structured `{ status, code, message }` on non-2xx, and redirects staff pages to `admin.html?reason=revoked` (or signs out requester UI cleanly on `booking.html`) on `403` `code === 'account-inactive'`.
    - `get(path)`, `post(path, body)`, `put(path, body)`, `patch(path, body)`, `del(path, body)`
    - `poll(channel, fetcher, onUpdate, onError, intervalMs)`: runs immediately, polls on `intervalMs` without overlapping in-flight fetches, registers listener on `channel`, returns `unsubscribe()`.
    - `invalidate(channel)`: triggers immediate out-of-band refresh on all active pollers for `channel`.
  - `window.RequesterAuthModel` (`resources/js/models/requester-auth-model.js`): `me()`, `register(payload)`, `login(email, password)`, `logout()`, `updateProfile(payload)`, `getMyBookings()`, `listenSession(onChange)`.
  - Preserved global JS Model interfaces (`window.AuthModel`, `window.UserModel`, `window.SettingsModel`, `window.FacilityModel`, `window.ClassroomModel`, `window.VehicleModel`, `window.DriverModel`, `window.DepartmentModel`, `window.EquipmentModel`, `window.ActivityLogModel`, `window.BookingModel`):
    - Keep every method name and return shape identical to what existing controllers/views call, backed by `ApiClient` (`5000 ms` poll for `BookingModel.listenAll` with `{ docs, docChanges: () => diffs }` adapter for `BookingNotifier.processSnapshot`; `15000 ms` for `BookingModel.listenApprovedAndPending`, `AuthModel.onChange`, and `UserModel.listenProfile`; `30000 ms` for catalogs/settings/`UserModel.listenAll`).
    - Extend `UserModel` with `listenRequesters(cb)` / `getRequesters()` backed by `GET /api/users?role=requester`.
    - Pure synchronous helpers on `BookingModel` (`PUBLIC_FIELDS`, `toPublicSchedule`, `normalizeFacilityForConflict`, `findApprovedConflicts`, `buildConflictIndex`) remain untouched so Conflict tabs and client-side conflict previews behave identically.

- [ ] **Step 1: Write failing test `tests/Feature/BladePagesAndZeroFirebaseTest.php`**

Test:
1. `GET /`, `/index.html`, `/booking`, `/booking.html`, `/admin`, `/admin.html`, `/dashboard`, `/dashboard.html` all return `200`, include `<meta name="csrf-token"` and `<meta name="app-base-url"`, and load their respective `dist/{home,booking,admin,dashboard}.min.js` and `.min.css` bundles.
2. `home` HTML does NOT contain `no account required`; `booking` HTML contains the Requester Auth gate (`#requesterAuthGate`), Requester Account Bar (`#requesterAccountBar`), and `"My Bookings"` tab (`#toggleMyBookings`); `dashboard` HTML contains the Requester Accounts sub-tab and does NOT contain `registerExistingLoginBtn`, `registerExistingModal`, `syncPublicScheduleBtn`, `Firebase Console`, or `firestore.rules`.
3. Recursive scan across `app/`, `resources/`, `routes/`, `config/`, and `public/dist/` asserts **zero** matches for `firebaseapp.com`, `firebaseio.com`, `gstatic.com/firebasejs`, `firebase.initializeApp`, `firebase.firestore`, or `firestore.rules`.

- [ ] **Step 2: Run test to verify it fails**

Run: `C:\xampp\php\php.exe artisan test --filter=BladePagesAndZeroFirebaseTest`
Expected: FAIL.

- [ ] **Step 3: Convert HTML pages to Blade views (with Requester Auth & My Bookings) and wire `PageController`**

Create `PageController` and the 4 Blade files in `resources/views/` from `resources/legacy-html/*.html`. Remove all Firebase `<script>` tags, keep CSP clean without `firebaseio.com`/`firebaseapp.com`/`gstatic.com`, inject `<meta name="csrf-token" content="{{ csrf_token() }}">` and `<meta name="app-base-url" content="{{ rtrim(url('/'), '/') }}">`:
- **`home.blade.php`:** Replace *"— no account required"* with accurate copy explaining visitors check live schedules publicly and sign in / register a requester account to submit requests.
- **`booking.blade.php`:** Add `#requesterAuthGate` (Sign In & Register tabs supporting Internal/External registration with password policy hints), `#requesterAccountBar` (displaying signed-in requester's name, email, type badge, and Sign Out button), and `#toggleMyBookings` / `#myBookingsSection` tab listing the signed-in requester's own bookings with status badges, receipt upload shortcuts for `Pending Payment`, and PDF download buttons for `Approved`. Keep `?form=...` / `?pdf=...` approved PDF card accessible directly.
- **`dashboard.blade.php`:** Delete `#registerExistingLoginBtn`, `#registerExistingModal`, and `#syncPublicScheduleBtn`; add a `"Requester Accounts"` view/tab inside Manage Accounts so True Admin can inspect registered requesters, deactivate/reactivate accounts, or reset passwords; update copy mentioning `"Firestore"` / `"firestore.rules"` to `"MySQL"` / `"Laravel backend"`.
Delete `resources/legacy-html/`.

- [ ] **Step 4: Implement `api-client.js`, `requester-auth-model.js`, rewrite the 11 `resources/js/models/*.js` modules, and update controllers**

Implement `resources/js/core/api-client.js` and `resources/js/models/requester-auth-model.js`, and rewrite the 11 model files to call Tasks 2–6 endpoints with `ApiClient.invalidate(...)` on every mutation. Update:
- `account-controller.js`: create staff accounts in one call (`UserModel.create(...)`), add `"Requester Accounts"` tab rendering (`GET /api/users?role=requester`) with Active/Inactive toggle & Reset Password action, remove `#registerExistingForm` logic, and update `window.sendAccountPasswordReset(uid)` to prompt for new password (`>= 8` chars with letter + digit) + Admin password confirmation and call `UserModel.resetPassword(uid, adminPassword, newPassword)`.
- `booking-controller.js` & `booking-model.js`: initialize `RequesterAuthModel.me()` on page load; gate booking forms & receipt tab behind `#requesterAuthGate` until signed in; auto-fill & lock email (`readonly`) plus prefill name/contact/department/agency from `requester.requesterType`; wire `"My Bookings"` tab (`RequesterAuthModel.getMyBookings()`); raise `MAX_LOI_PDF_BYTES` to `5 * 1024 * 1024` (`5 MB`); update error copy from `"700 KB"` / `"Firestore permissions"` / `"Firebase"` to `"5 MB"` / server error messages; have `BookingModel.findForReceipt(refId, email)` cache `{ referenceId: refId, email }` by `booking.id` for `POST /api/public/bookings/{booking}/receipt`.
- `data-management-controller.js`, `dashboard-controller.js`, `login-app.js`, `email-service.js`, `rate-limit-service.js`: remove `syncPublicScheduleBtn` handler, replace any `"firestore.rules"` alert strings, and include CSRF headers via `ApiClient` on `/api/rate-limit` and `/api/send-email`.

- [ ] **Step 5: Update `scripts/build-prod.js` & `package.json`, and build `public/dist/` bundles**

Update `scripts/build-prod.js` so `JS_BUNDLES` reads from `resources/js/...` (replacing `'js/core/firebase-config.js'` with `'resources/js/core/api-client.js'`, and adding `'resources/js/models/requester-auth-model.js'` into the `booking` bundle), `CSS_BUNDLES` reads from `resources/css/...`, and output writes to `public/dist/`. Add `--dev` flag support (`"build:dev": "node scripts/build-prod.js --dev"` skipping hex obfuscation while `"build": "node scripts/build-prod.js"` runs full Terser + obfuscation). Run `npm run build` and verify `public/dist/{home,booking,admin,dashboard}.min.{js,css}` are generated.

- [ ] **Step 6: Run full test suite to verify everything passes**

Run: `C:\xampp\php\php.exe artisan test`
Expected: PASS (all feature tests green, zero Firebase occurrences across source and compiled `public/dist/`).

- [ ] **Step 7: Commit**

```powershell
git add -A
git commit -m "feat: migrate Blade views, requester auth UI, and frontend JS models from Firebase to Laravel API"
```

---

### Task 8: Live XAMPP MySQL Provisioning, Hostinger/SIC Laravel SQL Export, End-to-End Smoke Verification & Defense Docs

**Files:**
- Create: `.env.production.example`, `database/sic_bookingsystem_hostinger.sql`
- Modify: `README.md`, `SYSTEM_TECHNICAL_GUIDE.md`, `DEFENSE_STUDY_GUIDE.md`

**Interfaces:**
- Consumes: Complete Laravel 11 + MySQL application (with Requester Accounts) and compiled `public/dist/` bundles from Tasks 1–7
- Produces:
  - Migrated & seeded local XAMPP MySQL database `sic_bookingsystem` (14 domain tables + Laravel infrastructure tables)
  - Ready-to-import Hostinger / SIC Laravel domain SQL dump `database/sic_bookingsystem_hostinger.sql` and `.env.production.example`
  - Updated technical & capstone defense manuals + refreshed `graphify-out/` knowledge graph

- [ ] **Step 1: Provision XAMPP MySQL `sic_bookingsystem`, run `migrate:fresh --seed`, and export Hostinger SQL dump**

Ensure XAMPP MySQL (`C:\xampp\mysql\bin\mysqld.exe`) is running, create database `sic_bookingsystem` (`utf8mb4_unicode_ci`), configure local `.env` (`DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=sic_bookingsystem`, `DB_USERNAME=root`, `DB_PASSWORD=`), run `C:\xampp\php\php.exe artisan migrate:fresh --seed`, and export `database/sic_bookingsystem_hostinger.sql` via `C:\xampp\mysql\bin\mysqldump.exe` (or PDO schema+data exporter) alongside `.env.production.example` for `sicreservations.com` / SIC's Laravel domain.

- [ ] **Step 2: Run live HTTP end-to-end smoke check against MySQL**

Start `C:\xampp\php\php.exe artisan serve --port=8099` and probe in the same session:
1. `GET http://127.0.0.1:8099/` and `GET http://127.0.0.1:8099/booking.html` -> `200`
2. `GET http://127.0.0.1:8099/api/facilities` & `GET http://127.0.0.1:8099/api/public/schedule` -> `200` with 6 seeded SIC facilities and zero PII
3. Unauthenticated `POST /api/public/bookings` -> `401`
4. Requester login (`requester.internal@sic.edu.ph` / `Requester@1234`) + `POST /api/public/bookings` + `GET /api/requester/bookings` -> `201`/`200`
5. Session-authenticated Staff `POST /api/auth/login` (`admin@sic.edu.ph` / `Admin@1234`) + `GET /api/bookings` + `GET /api/users?role=requester` -> `200`
Then stop the temporary server and re-run `C:\xampp\php\php.exe artisan test` to confirm all automated tests pass.

- [ ] **Step 3: Update `README.md`, `SYSTEM_TECHNICAL_GUIDE.md`, and `DEFENSE_STUDY_GUIDE.md` + refresh `graphify`**

Update all three markdown documents so the tech stack, 14-table MySQL ERD/schema dictionary (including `requester_profiles` & `bookings.requester_user_id`), dual-guard Laravel MVC file dictionary, XAMPP & Hostinger/SIC Laravel deployment guides, and Top 15 Panelist Q&A flashcards accurately describe the **PHP Laravel 11 + MySQL + Requester Accounts** architecture with zero outdated claims that the project uses Firebase or no-account booking. Run `graphify update .` per workspace rules.

- [ ] **Step 4: Commit**

```powershell
git add database/sic_bookingsystem_hostinger.sql .env.production.example README.md SYSTEM_TECHNICAL_GUIDE.md DEFENSE_STUDY_GUIDE.md graphify-out
git commit -m "docs: finalize XAMPP MySQL verification, Hostinger SQL export, and Laravel defense guides"
```
