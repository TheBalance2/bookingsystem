# SIC Digital Reservation System — PHP Laravel & MySQL Migration Design

**Date:** 2026-12-08 (Revised 2026-12-10: Added Panelist Requester Accounts Requirement)  
**Project:** San Isidro College (SIC) Digital Reservation System  
**Status:** Approved — Revised Post-Defense Scope (Tasks 1–3 Complete; Tasks 4–8 Include Requester Accounts)

---

## 1. Intent and the Why

Following the capstone defense of the **San Isidro College Digital Reservation System**, the defense panelists instructed that the project must:

1. Be built on the **PHP Laravel framework** (true server-side MVC) to match San Isidro College's official Laravel school domain.
2. Use a relational **MySQL** database instead of Cloud Firestore.
3. **Completely remove Firebase** (Firebase Authentication, Cloud Firestore, `firestore.rules`, Firebase SDK scripts, and any Firebase-specific UI or configuration).
4. **Require Authenticated Requester Accounts for Booking Security:** Instead of allowing anonymous/email-only submissions, Internal and External requesters must register and sign in to an authenticated Requester account before submitting a booking, uploading External payment receipts, or viewing their booking history ("My Bookings"), while keeping the Landing Page, Facilities Showcase, and Live Availability Calendar publicly browsable.

The migrated system will run and be presented **natively on XAMPP locally** (`C:\xampp\php\php.exe` PHP 8.2.12 + XAMPP MySQL + XAMPP phpMyAdmin at `http://localhost/phpmyadmin` for live table & Designer ERD inspection — **no Docker or WSL required**) and **live on Hostinger shared web hosting (`sicreservations.com`)**.

Because the existing frontend strictly isolates all database and authentication calls inside `js/core/firebase-config.js` and the 11 modules under `js/models/`, we can replace the entire backend and persistence layer with **Laravel 11 + Eloquent + MySQL + Laravel Session Auth + Laravel Storage + Laravel Mail** while preserving 100% of the existing visual design, interactive modals, conflict detection UX, Vue 3 islands, FullCalendar availability views, SheetJS Excel reports, and `jsPDF` official 2-copy/4-copy SIC reservation forms.

---

## 2. Goals, Non-Goals, and Anti-Goals

### Goals
- **Complete Firebase Removal:** Delete `js/core/firebase-config.js`, `firestore.rules`, `firebase.json`, all `gstatic.com/firebasejs/*` `<script>` tags, all Firebase domains in Content-Security-Policy headers, and all Firebase-specific UI elements/copy (such as the *"Register Existing Firebase Login"* modal/button, the *"Sync Public Schedule"* Firestore mirror tool, and error alerts mentioning `firestore.rules` or Firebase Console).
- **Idiomatic Laravel 11 MVC Backend:** Implement Laravel Migrations, Seeders, Eloquent Models with relationships, Controllers, FormRequest validation, three-role Middleware RBAC (`admin`, `facility_incharge`, and `requester`) using dual isolated session guards (`web` for Staff, `requester` for Requesters), Session Authentication + CSRF protection, Laravel `RateLimiter`, Laravel `Storage`, and Laravel `Mail`.
- **3NF Relational MySQL Schema (ERD-Ready):** Model data across **14 normalized relational tables** with explicit foreign keys and pivot tables (`requester_profiles`, `facility_images`, `booking_vehicles`, `booking_equipments`, plus foreign keys on `bookings` including `requester_user_id` and `activity_logs`) so panelists inspecting XAMPP's phpMyAdmin Designer see a clean, defensible relational ERD.
- **Authenticated Requester Portal & Account Oversight:** Keep the Landing Page and Live Availability Calendar publicly viewable without login, while gating Internal/External reservation submission and External receipt uploads behind an authenticated active Requester account (`booking.blade.php` includes Sign-In / Registration, profile auto-fill, and a `"My Bookings"` live status tracker). Allow True Administrators to view, deactivate/reactivate, or reset passwords for Requester accounts in Dashboard Manage Accounts.
- **100% Functional & Visual Parity:** Preserve all 4 user-facing pages (Landing/Calendar, Authenticated Internal/External Booking + My Bookings + Receipt Upload, Staff Login, Dual-Role Admin/FIC Dashboard), Vue 3 components, FullCalendar 6, cascading Philippine PSGC addresses, official `jsPDF` forms & Integrity PDF reports, 30-minute idle auto-logout, JSON/Excel backups, JSON backup restore, yearly archiving, 30-day denied auto-purge, and topbar live notification bell/chime/desktop alerts.
- **Native XAMPP + Hostinger Shared-Hosting Compatibility:** Run directly on local XAMPP (`http://localhost/bookingsystem/` via Apache or `http://127.0.0.1:8000` via `php artisan serve`) and deploy 1:1 to Hostinger shared hosting (`sicreservations.com`) with zero Docker/WSL overhead.
- **Updated Capstone Defense Documentation:** Update `README.md`, `SYSTEM_TECHNICAL_GUIDE.md`, and `DEFENSE_STUDY_GUIDE.md` so architecture diagrams, file dictionaries, and panelist Q&A reflect Laravel + MySQL on XAMPP & Hostinger instead of Firebase.

### Non-Goals
- Rewriting working client-side UI controllers (`js/controllers/`), DOM views (`js/views/`), Vue 3 apps (`js/vue-apps/`), or client-side `jsPDF` rendering into full-page-reload Blade forms or Livewire.
- Introducing Docker/WSL containers or WebSocket daemons (Laravel Reverb / Soketi / Pusher) that add local RAM overhead or cannot run on standard Hostinger shared hosting.

### Anti-Goals (Failure Conditions Even If Technically Functional)
- Leaving **any** leftover Firebase SDK script, config key, `firestore.rules` file, or UI text referencing "Firebase" or "Firestore".
- Storing entire booking records, vehicle arrays, or equipment lists as a single unstructured NoSQL-style JSON blob table in MySQL without relational foreign keys and pivot tables.
- Storing multi-megabyte Base64 PDFs or receipt images inside MySQL `LONGTEXT` columns instead of filesystem storage (`storage/app/...`).
- Breaking existing frontend data shapes (`referenceId`, `uid`, `vehicle` string arrays, `equipment` `[{ item, qty }]` arrays, ISO-8601 timestamps, or `BookingNotifier.processSnapshot` diff events).
- Allowing unauthenticated guests to submit bookings (`POST /api/public/bookings`), allowing a logged-in Requester to access any Staff `/api/bookings` or Admin endpoint, or allowing one Requester to read bookings or upload receipts belonging to a different Requester account.

---

## 3. Constraints

- **Local Runtime (XAMPP on Windows):**
  - Uses existing `C:\xampp\php\php.exe` (PHP 8.2.12) and XAMPP MySQL (`127.0.0.1:3306`).
  - Ensure `extension=zip` and `extension=gd` are enabled in `C:\xampp\php\php.ini` (the DLLs already exist in `C:\xampp\php\ext\`) and bootstrap Composer (`composer.phar` / global Composer) for Laravel dependency management.
- **Production Runtime (Hostinger Shared Hosting):**
  - PHP 8.2+ and MySQL/MariaDB over standard HTTP/HTTPS + local filesystem `storage/` without supervisor daemons, Redis, or SSH-only symlinks.
- **Git Safety:**
  - Before restructuring the repository root into a Laravel application, preserve the current working Firebase snapshot in a dedicated git branch (`backup/firebase-pre-laravel`).

---

## 4. Approaches Considered

### Approach 1: Hybrid Laravel Backend + Blade Page Shells + Existing JS/Vue Frontend via `fetch()` Models *(Chosen)*
- **How it works:** Convert the 4 HTML entry pages into Laravel Blade templates (`resources/views/*.blade.php`) with CSRF meta tags; build a full Laravel + MySQL backend; replace `firebase-config.js` with `api-client.js`; and rewrite the 11 `js/models/*.js` modules to call Laravel JSON endpoints over `fetch()` with lightweight HTTP polling replacing `onSnapshot`.
- **Trade-offs:** Fastest, safest migration with zero UI regression; retains smooth modal/tab interactions and client-side `jsPDF` generation; delivers a genuine Laravel MVC + normalized MySQL backend. Requires a serializer layer (`BookingResource` / model formatters) to map snake_case relational MySQL models + pivot rows to the camelCase JSON contract expected by existing controllers/views.

### Approach 2: Full Server-Rendered Blade / Livewire Rewrite *(Rejected)*
- **How it works:** Replace `js/controllers/`, `js/views/`, and `js/vue-apps/` with server-rendered Blade `<form>` submissions or Livewire components, keeping JS only for FullCalendar and `jsPDF`.
- **Why rejected:** Throws away thousands of lines of tested UI/UX logic, introduces full-page reloads on filters/modals, and carries high regression risk for a post-defense revision.

### Approach 3: Separate Static Frontend Repo + Headless Laravel Sanctum SPA API *(Rejected)*
- **How it works:** Host the HTML/JS app separately from a pure API-only Laravel project using cross-origin token auth.
- **Why rejected:** Unnecessarily complicates XAMPP and Hostinger deployment (two document roots, CORS, cookie domain setup) compared to a single unified Laravel app serving Blade pages and same-origin session-authenticated endpoints.

**Decision:** User selected **Approach 1**, running **natively on XAMPP locally + Hostinger in production (no Docker/WSL)**, starting MySQL with **seeded SIC default data** while keeping Dashboard JSON Backup Restore compatible with any exported Firebase JSON backup.

---

## 5. Detailed Architecture & Technical Design

### 5.1 Repository & Directory Layout

Restructure `c:\xampp\htdocs\bookingsystem` into a standard **Laravel 11** application:

```text
bookingsystem/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── PageController.php
│   │   │   ├── AuthController.php
│   │   │   ├── RequesterAuthController.php
│   │   │   ├── UserController.php
│   │   │   ├── BookingController.php
│   │   │   ├── PublicBookingController.php
│   │   │   ├── FacilityController.php
│   │   │   ├── ClassroomController.php
│   │   │   ├── VehicleController.php
│   │   │   ├── DriverController.php
│   │   │   ├── DepartmentController.php
│   │   │   ├── EquipmentController.php
│   │   │   ├── SettingController.php
│   │   │   ├── ActivityLogController.php
│   │   │   ├── EmailController.php
│   │   │   ├── RateLimitController.php
│   │   │   └── MediaController.php
│   │   ├── Middleware/
│   │   │   ├── EnsureActiveStaff.php
│   │   │   ├── EnsureTrueAdmin.php
│   │   │   └── EnsureActiveRequester.php
│   │   ├── Requests/
│   │   │   ├── StoreBookingRequest.php
│   │   │   └── UpdateBookingStatusRequest.php
│   │   └── Resources/
│   │       ├── BookingResource.php
│   │       ├── RequesterResource.php
│   │       └── UserResource.php
│   ├── Mail/
│   │   └── ReservationNotificationMail.php
│   ├── Models/
│   │   ├── User.php
│   │   ├── RequesterProfile.php
│   │   ├── Facility.php
│   │   ├── FacilityImage.php
│   │   ├── Classroom.php
│   │   ├── Vehicle.php
│   │   ├── Driver.php
│   │   ├── Department.php
│   │   ├── Equipment.php
│   │   ├── Booking.php
│   │   ├── BookingVehicle.php
│   │   ├── BookingEquipment.php
│   │   ├── ActivityLog.php
│   │   └── Setting.php
│   └── Services/
│       └── ConflictDetectionService.php
├── database/
│   ├── migrations/
│   └── seeders/
│       ├── DatabaseSeeder.php
│       └── SicDefaultDataSeeder.php
├── public/
│   ├── index.php
│   ├── .htaccess
│   ├── images/               # Moved from root images/
│   └── dist/                 # Compiled JS & CSS bundles from `npm run build`
├── resources/
│   ├── css/                  # Modular CSS sources (core, layout, components, landing, booking, admin, responsive)
│   ├── js/                   # Modular JS sources (core, models, services, views, controllers, vue-apps)
│   └── views/
│       ├── home.blade.php
│       ├── booking.blade.php
│       ├── admin.blade.php
│       ├── dashboard.blade.php
│       └── emails/
│           └── reservation-notification.blade.php
├── routes/
│   └── web.php               # Page routes + same-origin `/api/*` JSON routes using `web` session + CSRF middleware
├── scripts/
│   └── build-prod.js         # Updated paths: reads `resources/js` & `resources/css`, writes `public/dist`
├── storage/
│   └── app/
│       ├── private/
│       │   ├── letters_of_intent/
│       │   └── receipts/
│       └── public/
│           └── facilities/
└── .htaccess                 # Root Apache rewrite into `public/` for XAMPP `http://localhost/bookingsystem/` & Hostinger `public_html/`
```

**XAMPP Subdirectory & Hostinger Root Compatibility (Architect Call):**
- Include a root `.htaccess` (and root fallback `index.php` guard blocking direct access to `.env`, `storage/`, `database/`, etc.) that transparently routes Apache requests into `public/`. This allows opening **`http://localhost/bookingsystem/`** directly in XAMPP without needing `/public/` in the URL, while also working identically with **`php artisan serve` (`http://127.0.0.1:8000/`)** and **Hostinger `public_html/` (`https://sicreservations.com/`)**.
- Inject `<meta name="app-base-url" content="{{ rtrim(url('/'), '/') }}">` and `<meta name="csrf-token" content="{{ csrf_token() }}">` in every Blade layout `<head>` so all asset paths, page redirects, PDF links, and `ApiClient` requests resolve accurately under both root (`/`) and subdirectory (`/bookingsystem`) URLs.

---

### 5.2 Relational MySQL Database Schema (14 Domain Tables + Laravel Infrastructure Tables)

All tables use `InnoDB` and `utf8mb4_unicode_ci` with explicit foreign key constraints so XAMPP's **phpMyAdmin → Designer** displays a complete, normalized relational ERD.

#### 1. `users` (Unified Accounts: True Admin, Facility-In-Charge & Registered Requesters)
| Column | Type | Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED PK AI` | Serialized as string `uid` in `UserResource` / `RequesterResource` |
| `email` | `VARCHAR(191) UNIQUE` | Lowercase trimmed |
| `password` | `VARCHAR(255)` | Bcrypt hashed via Laravel `Hash::make` |
| `last_name` | `VARCHAR(100)` | |
| `first_name` | `VARCHAR(100)` | |
| `middle_initial` | `VARCHAR(20)` | Default `'N/A'` |
| `full_name` | `VARCHAR(255)` | Formatted `"LastName, FirstName M.I."` |
| `contact_number` | `VARCHAR(30)` | 11-digit PH mobile (`09\d{9}`) |
| `position` | `VARCHAR(150)` | Staff title/position (or `'Internal Requester'` / `'External Requester'` / requester position) |
| `role` | `ENUM('admin','facility_incharge','requester')` | Default `'facility_incharge'` (`'requester'` on self-registration) |
| `status` | `ENUM('Active','Inactive')` | Default `'Active'` |
| `created_by_user_id` | `BIGINT UNSIGNED NULL` | FK → `users.id` `ON DELETE SET NULL` (`NULL` for self-registered requesters) |
| `last_login_at` | `TIMESTAMP NULL` | |
| `remember_token` | `VARCHAR(100) NULL` | |
| `created_at`, `updated_at` | `TIMESTAMP NULL` | |

#### 2. `requester_profiles` (1:1 Normalized Profile for Internal & External Requesters)
| Column | Type | Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED PK AI` | |
| `user_id` | `BIGINT UNSIGNED UNIQUE` | FK → `users.id` `ON DELETE CASCADE` |
| `requester_type` | `ENUM('Internal','External')` | Default `'Internal'` |
| `department_id` | `BIGINT UNSIGNED NULL` | FK → `departments.id` `ON DELETE SET NULL` |
| `department` | `VARCHAR(200) NULL` | Internal department/category |
| `parent_department` | `VARCHAR(150) NULL` | Internal parent category (`College`, `IBED`, etc.) |
| `college_school` | `VARCHAR(200) NULL` | Specific College school name |
| `office_head` | `VARCHAR(200) NULL` | Department/Office head name |
| `employee_id` | `VARCHAR(100) NULL` | Optional SIC employee/ID number |
| `agency_type` | `VARCHAR(150) NULL` | External agency classification |
| `agency_name` | `VARCHAR(200) NULL` | External agency/institution name |
| `office_name` | `VARCHAR(200) NULL` | External office/unit name |
| `organization` | `VARCHAR(255) NULL` | External organization label |
| `address` | `TEXT NULL` | Saved formatted PSGC address |
| `short_address` | `VARCHAR(500) NULL` | Compact address for PDF auto-fill |
| `address_details` | `JSON NULL` | Structured PSGC codes/names |
| `created_at`, `updated_at` | `TIMESTAMP NULL` | |

#### 3. `facilities`
| Column | Type | Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED PK AI` | |
| `name` | `VARCHAR(150)` | e.g., `Gymnasium`, `Chapel`, `Classroom` |
| `description` | `TEXT NULL` | |
| `capacity` | `VARCHAR(100) NULL` | |
| `status` | `ENUM('Active','Inactive')` | Default `'Active'` |
| `visibility` | `ENUM('both','internal','external')` | Default `'both'` |
| `amenities` | `JSON NULL` | Array of amenity strings |
| `thumbnail_path` | `VARCHAR(500) NULL` | Relative storage path for first image |
| `sort_order` | `INT DEFAULT 0` | Maps to frontend `order` |
| `created_at`, `updated_at` | `TIMESTAMP NULL` | |

#### 4. `facility_images`
| Column | Type | Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED PK AI` | |
| `facility_id` | `BIGINT UNSIGNED` | FK → `facilities.id` `ON DELETE CASCADE` |
| `image_path` | `VARCHAR(500)` | Stored in `storage/app/public/facilities/` |
| `sort_order` | `INT DEFAULT 0` | |
| `created_at`, `updated_at` | `TIMESTAMP NULL` | |

#### 5. `classrooms`
- `id` (PK), `name` (`VARCHAR(150)`), `capacity` (`VARCHAR(100) NULL`), `status` (`ENUM('Active','Inactive')`), `sort_order` (`INT DEFAULT 0`), `timestamps`.

#### 6. `vehicles`
- `id` (PK), `name` (`VARCHAR(150)`), `description` (`TEXT NULL`), `capacity` (`VARCHAR(100) NULL`), `status` (`ENUM('Active','Inactive')`), `sort_order` (`INT DEFAULT 0`), `timestamps`.

#### 7. `drivers`
- `id` (PK), `name` (`VARCHAR(150)`), `phone` (`VARCHAR(30)`), `status` (`ENUM('Active','Inactive')`), `sort_order` (`INT DEFAULT 0`), `timestamps`.

#### 8. `departments`
- `id` (PK), `category` (`VARCHAR(100)` — `'College'`, `'IBED'`, `'Non-teaching Personnel'`, `'Administration'`), `name` (`VARCHAR(200)`), `head_name` (`VARCHAR(200) NULL`, stored uppercase), `status` (`ENUM('Active','Inactive')`), `sort_order` (`INT DEFAULT 0`), `timestamps`.

#### 9. `equipments`
- `id` (PK), `name` (`VARCHAR(150)`), `visibility` (`ENUM('both','internal','external')`), `max_qty` (`INT UNSIGNED NULL`), `status` (`ENUM('Active','Inactive')`), `sort_order` (`INT DEFAULT 0`), `timestamps`.

#### 10. `bookings`
| Column | Type | Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED PK AI` | Serialized as string `id` in `BookingResource` |
| `legacy_doc_id` | `VARCHAR(100) NULL UNIQUE` | Preserves original Firestore doc ID during JSON backup restore |
| `reference_id` | `VARCHAR(60) UNIQUE` | Atomic sequential ID (e.g., `SIC-2026-001`) |
| `user_type` | `ENUM('Internal','External')` | |
| `facility_id` | `BIGINT UNSIGNED NULL` | FK → `facilities.id` `ON DELETE SET NULL` |
| `classroom_id` | `BIGINT UNSIGNED NULL` | FK → `classrooms.id` `ON DELETE SET NULL` |
| `department_id` | `BIGINT UNSIGNED NULL` | FK → `departments.id` `ON DELETE SET NULL` |
| `assigned_driver_id` | `BIGINT UNSIGNED NULL` | FK → `drivers.id` `ON DELETE SET NULL` |
| `requester_user_id` | `BIGINT UNSIGNED NULL` | FK → `users.id` `ON DELETE SET NULL` (authenticated requester who submitted the booking; indexed) |
| `created_by_user_id` | `BIGINT UNSIGNED NULL` | FK → `users.id` `ON DELETE SET NULL` (for Staff Special Bookings) |
| `first_name`, `last_name`, `middle_initial` | `VARCHAR(100)` / `VARCHAR(20)` | |
| `name`, `contact_person` | `VARCHAR(255) NULL` | Combined display name |
| `department`, `parent_department`, `college_school`, `office_head`, `position`, `employee_id` | `VARCHAR NULL` | Internal requester metadata |
| `agency_type`, `agency_name`, `office_name`, `organization` | `VARCHAR NULL` | External requester metadata |
| `contact_number` | `VARCHAR(30)` | |
| `email` | `VARCHAR(191)` | Indexed alongside `reference_id` for receipt lookup |
| `address` | `TEXT NULL` | Full formatted address |
| `short_address` | `VARCHAR(500) NULL` | Compact address for PDF forms |
| `address_details` | `JSON NULL` | Structured PSGC address codes/names |
| `facility_name` | `VARCHAR(150) NULL` | Snapshot name (`facility` in JSON; `'Vehicle'` for vehicle requests) |
| `classroom_name` | `VARCHAR(150) NULL` | Snapshot name (`classroom` in JSON) |
| `destination` | `TEXT NULL` | Vehicle trip destination |
| `assigned_driver_name`, `assigned_driver_phone` | `VARCHAR NULL` | Snapshot driver info for historical PDFs |
| `start_date`, `end_date` | `DATE` | Indexed |
| `start_time`, `end_time` | `VARCHAR(10)` | 24h `HH:MM` |
| `num_persons` | `INT UNSIGNED DEFAULT 1` | |
| `purpose` | `TEXT` | |
| `other_equipment`, `considerations` | `TEXT NULL` | |
| `date_submitted` | `VARCHAR(50) NULL` | Human-formatted filing date |
| `status` | `ENUM('Pending','Pending Payment','Payment Under Review','Approved','Rejected')` | Indexed |
| `denial_reason` | `TEXT NULL` | |
| `denied_at` | `TIMESTAMP NULL` | Indexed for 30-day auto-purge |
| `archived` | `BOOLEAN DEFAULT FALSE` | Indexed |
| `archived_at` | `TIMESTAMP NULL` | |
| `archived_by` | `VARCHAR(200) NULL` | |
| `archive_year` | `SMALLINT UNSIGNED NULL` | |
| `has_letter_of_intent` | `BOOLEAN DEFAULT FALSE` | |
| `letter_of_intent_file_name` | `VARCHAR(255) NULL` | |
| `letter_of_intent_path` | `VARCHAR(500) NULL` | Private storage path (`storage/app/private/letters_of_intent/...`) |
| `has_receipt` | `BOOLEAN DEFAULT FALSE` | |
| `receipt_path` | `VARCHAR(500) NULL` | Private storage path (`storage/app/private/receipts/...`) |
| `receipt_uploaded_at` | `TIMESTAMP NULL` | |
| `is_special_booking` | `BOOLEAN DEFAULT FALSE` | |
| `created_by_admin` | `VARCHAR(200) NULL` | |
| `pdf_form_token` | `LONGTEXT NULL` | Signed/encoded approved PDF payload token |
| `created_at`, `updated_at` | `TIMESTAMP NULL` | |

#### 11. `booking_vehicles` (Pivot Table)
- `id` (PK), `booking_id` (FK → `bookings.id` `ON DELETE CASCADE`), `vehicle_id` (nullable FK → `vehicles.id` `ON DELETE SET NULL`), `vehicle_name` (`VARCHAR(150)`).
- Serialized by `BookingResource` back into `vehicle: ["Toyota Grandia Van", ...]` so all existing views, conflict engines, and `jsPDF` generators work unchanged.

#### 12. `booking_equipments` (Pivot Table)
- `id` (PK), `booking_id` (FK → `bookings.id` `ON DELETE CASCADE`), `equipment_id` (nullable FK → `equipments.id` `ON DELETE SET NULL`), `item_name` (`VARCHAR(150)`), `quantity` (`INT UNSIGNED DEFAULT 1`).
- Serialized by `BookingResource` back into `equipment: [{ item: "Tables", qty: 10 }, ...]`.

#### 13. `activity_logs` (Immutable Audit Trail)
- `id` (PK), `actor_user_id` (nullable FK → `users.id` `ON DELETE SET NULL`), `actor_uid` (`VARCHAR(64)`), `actor_email` (`VARCHAR(191)`), `actor_name` (`VARCHAR(191)`), `actor_role` (`VARCHAR(50)`), `action` (`VARCHAR(100)`), `category` (`VARCHAR(100)`), `target_id` (`VARCHAR(100) NULL`), `target_label` (`VARCHAR(255) NULL`), `details` (`JSON NULL`), `month_key` (`CHAR(7)`, indexed), `created_at` (`TIMESTAMP`, indexed).
- No update endpoint exists (append-only, plus True Admin monthly purge `DELETE /api/activity-logs/{monthKey}`).

#### 14. `settings`
- `key` (`VARCHAR(64) PK` — `'bookingId'`, `'signatories'`, `'system'`), `value` (`JSON`), `updated_by_user_id` (nullable FK → `users.id` `ON DELETE SET NULL`), `updated_at` (`TIMESTAMP NULL`).

*(Standard Laravel `sessions`, `cache`, `cache_locks`, and `password_reset_tokens` migrations are also included so database-backed sessions and rate limiting require zero Redis/Memcached setup.)*

#### Firestore Workaround Collections Retired Cleanly
- **`public_schedule` retired:** Replaced by `GET /api/public/schedule`, which queries active non-archived rows from `bookings` (with `booking_vehicles`) and projects **only** the 10 sanitized `PUBLIC_FIELDS`. PII never leaves PHP.
- **`booking_lookup` retired:** Replaced by authenticated requester ownership (`GET /api/requester/bookings` and `requester.active`-protected `POST /api/public/bookings/lookup-receipt`), matching `requester_user_id`, `UPPER(reference_id)`, and `LOWER(email)` server-side in MySQL.
- **`letters_of_intent` & `receipts` retired:** Replaced by private disk files under `storage/app/private/` linked on `bookings` and accessible only through `EnsureActiveStaff`-protected endpoints (which delete the files from disk automatically when a Denied booking is permanently deleted or 30-day auto-purged).

---

### 5.3 Backend Endpoints, Auth, Validation & Security

All JSON endpoints live under `/api/...` inside `routes/web.php` (sharing Laravel's encrypted `web` session cookie and `VerifyCsrfToken` protection automatically on same-origin `fetch()` calls).

#### Dual Isolated Laravel Session Guards (`web` vs `requester`)
Configure a dedicated `requester` session guard alongside `web` in `config/auth.php`, both backed by the same `users` provider. Because Laravel keys each guard's session independently (`login_web_*` vs `login_requester_*`), an Administrator or panelist can stay signed in to `dashboard.html` in Tab 1 while simultaneously testing a Requester account on `booking.html` in Tab 2 without cross-clobbering sessions. Guard logouts only invalidate the whole HTTP session when no other guard remains authenticated (otherwise they log out only the active guard and regenerate the session ID/CSRF token).

#### Authentication & Staff Account Lifecycle (`web` guard)
- `POST /api/auth/login` — Throttled (`5` attempts / minute per email+IP). Verifies credentials, rejects non-staff roles (`role === 'requester'` → `403 { code: 'staff-role-required' }`), checks `status === 'Active'`, logs into `web` guard, updates `last_login_at`, and returns `UserResource`.
- `POST /api/auth/logout` — Logs out `web` guard safely (preserving any active `requester` guard in another tab).
- `GET /api/auth/me` — Returns current authenticated active Staff `UserResource` (or `{ user: null }` when signed out; forces `web` guard logout with `{ user: null, revoked: true }` if account became `Inactive` or was deleted).
- `POST /api/auth/reauthenticate` — (`EnsureActiveStaff`) Confirms current staff user's password via `Hash::check` before destructive actions.
- `EnsureActiveStaff` (`staff.active`) — Enforces `Auth::guard('web')` authentication, `in_array($user->role, ['admin', 'facility_incharge'], true)` (`403 { code: 'staff-role-required' }` otherwise), and `status === 'Active'` (`403 { code: 'account-inactive' }` with immediate revocation).
- `GET /api/users` (`staff.admin`) — Supports optional `?role=staff|requester|all` (defaults to `staff`, i.e., `admin` and `facility_incharge`, keeping the Staff Accounts table unchanged while powering a dedicated `"Requester Accounts"` tab in Manage Accounts).
- `POST /api/users`, `PATCH /api/users/{user}`, `DELETE /api/users/{user}` — (`EnsureTrueAdmin`) Full single-step staff creation (hashes password directly in MySQL; eliminates the old secondary-Firebase-app workaround and the *"Register Existing Firebase Login"* modal). Server-side guards block self-deactivation, self-deletion, and deactivating/deleting the last active Administrator. For `role === 'requester'` records, True Admin may toggle `status` (`Active`/`Inactive`), update profile details, reset password, or delete the account (without promoting a requester via an accidental role change).
- **Direct Admin Password Reset (Architect Call):**
  - `POST /api/users/{user}/reset-password` (`EnsureTrueAdmin`, requires Admin password re-authentication + new password meeting the 8-char letter+digit policy; hashes & updates `users.password` in MySQL and logs `ACCOUNT_PASSWORD_RESET` in `activity_logs`, working for both Staff and Requester accounts).
  - Replaces the old Firebase-only *"Send Password Reset Email"* button. Works 100% offline during local XAMPP defense without needing a 5th `/reset-password` page.

#### Requester Account Lifecycle (`requester` guard)
- `EnsureActiveRequester` (`requester.active`) — Enforces `Auth::guard('requester')` authentication (`401` if unauthenticated), `$user->role === 'requester'` (`403 { code: 'requester-role-required' }`), and `$user->status === 'Active'` (`403 { code: 'account-inactive' }` with immediate `requester` guard logout).
- `POST /api/requester/register` (`throttle:10,1`) — Self-registration for Internal (`@sic.edu.ph`/`@gmail.com` enforced when `settings/system.testingMode === false`) and External requesters. Validates unique email, password policy (`min:8`, letter + digit, confirmation), PH mobile (`^09\d{9}$`), `requesterType` (`'Internal'|'External'`), name fields, and optional department/agency/address profile defaults. Creates `users` (`role = 'requester'`, `status = 'Active'`) + `requester_profiles` atomically inside `DB::transaction()`, logs into `requester` guard, writes `REQUESTER_REGISTERED` to `activity_logs`, and returns `201 { user: RequesterResource }`.
- `POST /api/requester/login` — Throttled (`5` attempts / minute per email+IP, `429 auth/too-many-requests`). Verifies credentials, rejects non-requester roles (`403 { code: 'requester-role-required' }`), checks `status === 'Active'` (`403 { code: 'account-inactive' }`), logs into `requester` guard, updates `last_login_at`, and returns `{ user: RequesterResource }`.
- `POST /api/requester/logout` — Logs out `requester` guard safely (preserving any active `web` staff guard in another tab).
- `GET /api/requester/me` — Returns current active Requester `RequesterResource` (or `{ user: null }` / `{ user: null, revoked: true }` if deactivated mid-session).
- `PATCH /api/requester/profile` (`requester.active`) — Updates requester's contact number, department/agency/address profile defaults, or password (requiring `currentPassword` when changing password).
- `GET /api/requester/bookings` (`requester.active`) — Returns `{ bookings: BookingResource[] }` strictly scoped to `requester_user_id === $requester->id` and `archived === false`, newest first, powering the `"My Bookings"` tab on `booking.blade.php`.

#### Public, Authenticated Requester & Staff Booking Endpoints
- `GET /api/public/schedule` — Public sanitized calendar & conflict-check feed (`Approved`, `Pending`, `Pending Payment`, `Payment Under Review` non-archived bookings, stripped to `PUBLIC_FIELDS`, zero PII). Remains accessible without signing in.
- `POST /api/public/bookings` (also aliased at `POST /api/requester/bookings`) — **`requester.active` required (`401` if unauthenticated, `403` if deactivated):**
  - Stamps `requester_user_id = $requester->id` and binds `email` to `$requester->email` server-side so requesters cannot impersonate another email address.
  - Enforces server-side `StoreBookingRequest` rules (including `testingMode === false` guards in `Asia/Manila` timezone: `08:00–17:00` working hours, 3-day advance notice, no past dates, Internal `@sic.edu.ph`/`@gmail.com` domain check, PH mobile regex, valid `%PDF-` magic bytes on External Letter of Intent up to **5 MB** — **Architect Call:** raised from Firestore's old 700 KB Base64 limit now that files live on disk).
  - Runs inside `DB::transaction()`: locks `settings` (`key = 'bookingId'`) with `lockForUpdate()`, checks `ConflictDetectionService` to block overlapping `Approved` bookings on the same facility/classroom/vehicle, allocates `SIC-YYYY-NNN`, increments `nextSequence`, resolves foreign keys (`facility_id`, `classroom_id`, `department_id`), writes `bookings` + `booking_vehicles` + `booking_equipments`, and saves any Letter of Intent PDF to `storage/app/private/letters_of_intent/`.
- `POST /api/public/bookings/lookup-receipt` (`requester.active`, `throttle:15,1`) — Matches `UPPER(reference_id)` + `LOWER(email)` AND enforces `requester_user_id === $requester->id` server-side in MySQL, returning `{ booking: { id, referenceId, status } | null }`.
- `POST /api/public/bookings/{booking}/receipt` (`requester.active`, `throttle:10,1`) — Enforces `$booking->requester_user_id === $requester->id`, matching `referenceId` + `email`, and `status === 'Pending Payment'`, validates image data/file (`jpeg`/`png`/`webp`, max 5 MB), writes to `storage/app/private/receipts/`, and transitions status to `Payment Under Review`.
- `GET /api/public/bookings/{booking}/approved-pdf` — Returns approved booking PDF payload only when `status === 'Approved'`, supporting email PDF download links (`booking.html?form=...` and `booking.html?pdf=...`).
- `GET /api/bookings` — (`EnsureActiveStaff`) Lists all bookings ordered by `created_at DESC` via `BookingResource` (eager-loading `vehicles` and `equipments` pivots).
- `POST /api/bookings/special` — (`EnsureActiveStaff`) Creates auto-approved Special Booking inside `DB::transaction()` after live `ConflictDetectionService` check.
- `PATCH /api/bookings/{booking}/status` — (`EnsureActiveStaff`) Approves or rejects a booking; when setting `Approved`, runs `ConflictDetectionService` server-side (checking facility, classroom, vehicle, and assigned driver overlaps) inside a transaction; when setting `Rejected`, stamps `denied_at = now()`.
- `POST /api/bookings/{booking}/archive`, `POST /api/bookings/archive-year`, `POST /api/bookings/restore-archived` — (`EnsureTrueAdmin`) Individual Denied archiving, past-year bulk archiving, and archive restoration.
- `POST /api/bookings/purge-expired-denied` — (`EnsureActiveStaff`) Server-side 30-day Denied auto-purge (stamps missing `denied_at` with `now()`, deletes expired Denied rows >= 30 days old along with their private receipt/LOI files).
- `DELETE /api/bookings/{booking}` & `POST /api/bookings/bulk-delete` — (`EnsureTrueAdmin`) Enforces `status === 'Rejected' && archived === true` for single permanent delete (and password re-authenticated bulk cleanup), removing associated private files from `storage/app/private/`.
- `POST /api/bookings/restore-backup` — (`EnsureTrueAdmin`) Imports JSON backup array (`ALLOWED_RESTORE_FIELDS` whitelist), skipping existing `legacy_doc_id` or `reference_id`, populating `bookings` + pivot rows without altering the `bookingId` sequence counter.
- `GET /api/bookings/{booking}/receipt` & `GET /api/bookings/{booking}/letter-of-intent` — (`EnsureActiveStaff`) Reads private file from `storage/app/private/` and returns `{ dataUrl, fileName, uploadedAt }` so existing modal viewers work unchanged.

#### Catalogs, Settings, Audit Logs, Media, Rate Limit & Mail
- `GET /api/facilities` (public), `GET /api/facilities/{facility}/images` (public), `POST|PATCH|DELETE /api/facilities...` (`EnsureTrueAdmin`) — Decodes incoming `data:image/...;base64,...` uploads from the facility photo modal into `storage/app/public/facilities/` and serves them through `GET /media/facilities/{filename}` (`MediaController`) (**Architect Call:** avoids relying on `public/storage` symlinks that often break on Windows/Hostinger ZIP uploads).
- Same public `GET` + `EnsureTrueAdmin` `POST|PATCH|DELETE` pattern for `/api/classrooms`, `/api/vehicles`, `/api/drivers` (staff `GET` for driver assignment, Admin write), `/api/departments`, and `/api/equipments`.
- `GET /api/settings/{key}` (public read for `bookingId`, `signatories`, `system` testingMode flag; `EnsureActiveStaff` write for `signatories`; `EnsureTrueAdmin` write for `bookingId` and `system`).
- `GET /api/activity-logs?month=YYYY-MM` (`EnsureTrueAdmin`), `POST /api/activity-logs` (`EnsureActiveStaff`), `DELETE /api/activity-logs/{monthKey}` (`EnsureTrueAdmin`).
- `POST /api/rate-limit` (with `/api/rate-limit.php` alias) — Laravel `RateLimiter` implementation of NFR-02 (3/5m per email, 5/5m per IP) minting a 10-minute single-use `emailToken` in Laravel `Cache`.
- `POST /api/send-email` (with `/api/send-email.php` alias) — Laravel `Mail` (`ReservationNotificationMail`) with HTML + plain-text body, PDF attachment (`pdf_base64`), anti-replay cache dedup, and authorization check (valid single-use `emailToken` for submission confirmation OR active staff session for approval/denial notifications).

---

### 5.4 Frontend Bridge (`api-client.js`, Polling & Notification Diff Adapter)

1. **`resources/js/core/api-client.js` (replaces `js/core/firebase-config.js`):**
   - Reads `<meta name="csrf-token">` and `<meta name="app-base-url">` from the Blade `<head>`.
   - Provides `ApiClient.get/post/patch/delete(path, body)` with `credentials: 'same-origin'`, `Accept: application/json`, and `X-CSRF-TOKEN`. Automatically handles `419` CSRF refresh and redirects to `admin.html?reason=revoked` on `403 account-inactive`.
   - Provides `ApiClient.poll(fetcher, onUpdate, onError, intervalMs, channelName)` which:
     - Executes immediately on subscribe, then polls every `intervalMs` while preventing overlapping in-flight requests.
     - Supports `ApiClient.invalidate(channelName)` so any write operation (`create`, `save`, `updateStatus`, `remove`, etc.) triggers an immediate refresh across active listeners on the same page with zero perceived delay.
     - Returns an `unsubscribe()` function matching Firestore's `onSnapshot` return contract.
2. **Polling Intervals (Architect Calls):**
   - `BookingModel.listenAll` (Dashboard): `5000 ms` (5s) + synthesized `{ docs, docChanges: () => diffs }` snapshot object comparing previous vs. current booking `id` and `status` so `BookingNotifier.processSnapshot(snapshot)` in `notification-service.js` continues triggering Web Audio chimes, unread badges, and desktop notifications identically.
   - `BookingModel.listenApprovedAndPending` (Public Calendar): `15000 ms` (15s).
   - `AuthModel.onChange` / `UserModel.listenProfile` (Active session & revocation check): `15000 ms` (15s).
   - Catalogs & settings (`facilities`, `classrooms`, `vehicles`, `drivers`, `departments`, `equipments`, `settings`, `users` list): `30000 ms` (30s) + instant invalidation on local save/delete.
3. **Page Routes & Legacy `.html` Compatibility:**
   - Register both clean routes (`/`, `/booking`, `/admin`, `/dashboard`) and `.html` aliases (`/index.html`, `/booking.html`, `/admin.html`, `/dashboard.html`) in `routes/web.php` so existing navigation links, controller redirects, and emailed PDF links (`booking.html?form=...`) never 404.
4. **Requester Portal & UI Cleanup of Firebase References:**
   - Add `resources/js/models/requester-auth-model.js` (`window.RequesterAuthModel`) managing requester registration, sign-in, sign-out, session polling (`GET /api/requester/me`), profile updates, and `getMyBookings()` (`GET /api/requester/bookings`).
   - On `home.blade.php`: remove *"— no account required"* from the hero copy and clarify that visitors can check real-time schedules publicly and sign in / register a requester account to submit requests.
   - On `booking.blade.php`: display a clean **Requester Sign-In / Register gate** when signed out (while keeping emailed `?form=...` / `?pdf=...` approved PDF downloads working directly). Once signed in, show a requester account bar (name, email, type badge, Sign Out), auto-fill & lock the requester's account email + prefill name/contact/department/agency fields, and add a **"My Bookings"** tab listing all of their reservations with live statuses, direct receipt upload links for `Pending Payment` items, and PDF download buttons for `Approved` items.
   - On `dashboard.blade.php` & `account-controller.js`: add a **"Requester Accounts"** sub-tab inside Manage Accounts (`GET /api/users?role=requester`) so True Administrators can inspect registered requesters, deactivate/reactivate accounts, or reset requester passwords.
   - Remove the `#registerExistingLoginBtn` button and `#registerExistingModal` from `dashboard.blade.php` and `account-controller.js` (`UserController@store` creates the user login and profile together in one MySQL transaction).
   - Replace the key-icon Firebase reset-email action in `account-controller.js` with the direct Admin *"Reset Password"* modal/action backed by `POST /api/users/{user}/reset-password`.
   - Remove the `#syncPublicScheduleBtn` card from `dashboard.blade.php` and `data-management-controller.js` (`public_schedule` no longer exists).
   - Replace all user-facing messages mentioning `Firebase`, `Firestore`, or `firestore.rules` with accurate Laravel/MySQL messages, and update the External LOI PDF client limit from `700 KB` to `5 MB`.

---

### 5.5 Local XAMPP & Production Hostinger Setup

#### Local XAMPP Setup (`c:\xampp\htdocs\bookingsystem`)
- **PHP & Extensions:** Uses `C:\xampp\php\php.exe` (PHP 8.2.12) with `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip`, and `gd` enabled in `C:\xampp\php\php.ini`.
- **Database:** XAMPP MySQL (`127.0.0.1:3306`, database `sic_bookingsystem`, user `root`), viewable directly in XAMPP **phpMyAdmin** (`http://localhost/phpmyadmin` → **Designer** tab for live ERD demonstration).
- **Serving Locally:** Works both via XAMPP Apache (`http://localhost/bookingsystem/`) and via `php artisan serve` (`http://127.0.0.1:8000`).
- **Mail Locally (Architect Call):** Defaults to `MAIL_MAILER=log` in local `.env` (writes complete rendered HTML emails and attachment metadata to `storage/logs/laravel.log` so offline campus defenses never error out if SMTP ports are blocked; switching `.env` to `MAIL_MAILER=smtp` sends live emails immediately).

#### Database Seeding (`SicDefaultDataSeeder`)
Idempotently seeds (using `firstOrCreate` / non-destructive checks):
- **Default Staff & Demo Requester Accounts (Architect Call):**
  - True Admin: `admin@sic.edu.ph` / `Admin@1234` (configurable via `.env`)
  - Facility-In-Charge: `fic@sic.edu.ph` / `Fic@1234` (configurable via `.env`)
  - Demo Internal Requester: `requester.internal@sic.edu.ph` / `Requester@1234` (`role = 'requester'`, `requester_type = 'Internal'`)
  - Demo External Requester: `requester.external@example.com` / `Requester@1234` (`role = 'requester'`, `requester_type = 'External'`)
- **Default SIC Catalogs:** The 6 campus facilities (`Gymnasium`, `Chapel`, `Guest House/College H.E`, `Field/Oval`, `Conference Room`, `Classroom`), 3 classrooms (`Room 101`, `Room 102`, `Room 201`), 2 vehicles (`Toyota Grandia Van`, `KIA Utility Van`), 2 sample drivers, 9 College schools/departments, 8 equipments (`Tables`, `Chairs`, `Tools`, `Computer/Laptop`, `Projector`, `Sound System`, `Microphone`, `Whiteboard`), and the 3 `settings` keys (`bookingId`, `signatories`, `system`).

#### Hostinger Shared Hosting (`sicreservations.com`)
- Deploy repository files (with pre-built `public/dist/` and `composer install --no-dev --optimize-autoloader`), configure `.env` (`APP_ENV=production`, `APP_DEBUG=false`, Hostinger MySQL credentials, and Hostinger `MAIL_*` SMTP), and run `php artisan migrate --seed --force` (plus an exported `database/sic_bookingsystem_hostinger.sql` schema+seed dump ready for direct Hostinger phpMyAdmin import if SSH is unavailable).

---

## 6. What Is Left to the Builder

- Exact Eloquent relationship method names and internal helper classes inside `app/Services/`.
- Organizing `scripts/build-prod.js` so `npm run build` produces minified/obfuscated production bundles in `public/dist/` (plus a fast `npm run build:dev` script for un-obfuscated verification).
- Comprehensive Laravel PHPUnit Feature tests verifying auth, RBAC guards, direct Admin password reset, sequential booking ID locking, conflict detection, file uploads, archiving, 30-day purge, JSON backup restore, rate limiting, and email dispatch.
