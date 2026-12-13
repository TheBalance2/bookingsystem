# San Isidro College Digital Reservation System — Technical & Security Defense Guide

> **Purpose:** This document is the complete technical reference for explaining how the **San Isidro College (SIC) Digital Facility & Vehicle Reservation System** (`https://sicreservations.com` / SIC Laravel domain) is architected, how each feature works across **PHP Laravel 11 + MySQL**, and every server-side security control protecting the system during testing and technical evaluation.

---

## 1. 60-Second System Summary (How to Introduce It)

> *"The San Isidro College Digital Reservation System is a full-stack web application built on **PHP Laravel 11** and a normalized **14-table 3NF MySQL (`InnoDB`) database**, ready for deployment on both local XAMPP and Hostinger / San Isidro College's Laravel hosting. The frontend uses a modular **MVC JavaScript + Vue.js 3 + Bootstrap 5** architecture compiled into obfuscated, zero-source-map bundles (`public/dist/*.min.*`) inside Blade templates. Authentication uses **Laravel Dual-Guard Sessions** (`web` for Administrator & Facility-In-Charge staff, and `requester` for Internal & External requesters) backed by database sessions and server-enforced RBAC middleware. Server-side conflict detection uses pessimistic row locks (`lockForUpdate()`), transactional sequential Reference ID allocation (`SIC-2026-001`), private non-public storage for Letters of Intent and payment receipts, and Laravel Mail SMTP notifications with PDF attachments."*

---

## 2. How the System Was Built (Architecture & Tech Stack)

### 2.1 Technology Stack

| Layer | Technology | Role in the System |
| :--- | :--- | :--- |
| **Backend Framework** | **PHP 8.2+ & Laravel 11** (`laravel/framework ^11.31`) | Blade views, RESTful JSON API routes (`routes/web.php`), middleware RBAC, FormRequest validation, CSRF protection, rate limiting, and Eloquent ORM. |
| **Relational Database** | **MySQL / MariaDB (`InnoDB`, `utf8mb4_unicode_ci`)** | Normalized **14-table 3NF** domain schema + **5 Laravel infrastructure tables** (`migrations`, `sessions`, `cache`, `cache_locks`, `password_reset_tokens`) with **16 foreign-key constraints**. |
| **Dual-Guard Auth** | **Laravel Session Guards** (`web` + `requester`) | Isolated database-backed guards (`config/auth.php`) managed by `GuardSessionAuthorizer`, `EnsureActiveStaff`, `EnsureTrueAdmin`, and `EnsureActiveRequester`. |
| **Frontend Architecture** | **Modular MVC JS + Vue.js 3.5.13 + Bootstrap 5.3.3** | Clean separation of `ApiClient`/Polling **Models**, DOM **Views**, **Services**, **Controllers**, and reactive **Vue 3 Apps** (`login-app.js`, `facilities-app.js`, `reports-app.js`). |
| **Asset Build Pipeline** | **Node.js (`scripts/build-prod.js`) — Terser, `javascript-obfuscator`, CleanCSS** | Compiles 30+ modular JS/CSS source files from `resources/` into 5 IIFE-wrapped JS bundles and 5 minified CSS bundles in `public/dist/` with **zero source maps**. |
| **File Storage & Mail** | **Private Local Disk (`storage/app/private/`)** + **Laravel Mail SMTP** | Stores LOI PDFs and payment receipts outside `public/`, streams public facility images symlink-free via `MediaController`, and sends HTML + PDF attachment emails via SMTP. |
| **Supporting Libraries** | **FullCalendar 6.1.10**, **jsPDF 2.5.1** (+ AutoTable 3.8.4), **SheetJS (XLSX 0.20.3)**, **PSGC GitLab API** | Live availability calendar, official SIC 2-copy RFUFVE PDF forms, tamper-evident PDF/Excel reports, and Philippine Region → Province → City → Barangay cascading dropdowns. |

---

### 2.2 MVC & Backend Architectural Boundaries

The codebase enforces strict separation across frontend and backend layers:

1. **Core Frontend Layer (`resources/js/core/`):**
   - `api-client.js`: Centralized `fetch()` transport with `X-CSRF-TOKEN` injection, automatic `419` CSRF refresh, subdirectory base-URL resolution (`meta[name="app-base-url"]`), context-aware `401`/`403` revocation handling, and a shared `ApiClient.poll()` / `ApiClient.invalidate()` hub.
   - `utils.js`, `session.js`, `idle-timeout.js`, `logger.js`, `navbar.js`, `protect.js`.
2. **Frontend Model Layer (`resources/js/models/`):**
   - `requester-auth-model.js`, `auth-model.js`, `booking-model.js`, `user-model.js`, `facility-model.js`, `classroom-model.js`, `vehicle-model.js`, `driver-model.js`, `department-model.js`, `equipment-model.js`, `settings-model.js`, `activity-log-model.js`.
   - Every frontend model delegates exclusively through `ApiClient` to Laravel endpoints.
3. **Frontend Service Layer (`resources/js/services/`):**
   - `pdf-service.js`, `email-service.js`, `rate-limit-service.js`, `address-service.js`, `notification-service.js`.
4. **Frontend View & Vue Layers (`resources/js/views/`, `resources/js/vue-apps/`):**
   - Pure UI rendering (`ui-view.js`, `booking-form-view.js`, `calendar-view.js`, `dashboard-view.js`, `admin-crud-view.js`) and Vue 3 apps (`login-app.js`, `facilities-app.js`, `reports-app.js`).
5. **Frontend Controller Layer (`resources/js/controllers/`) across 5 Blade Pages (`resources/views/`):**
   - `/` (`home.blade.php`) → `public/dist/home.min.js` + `public/dist/home.min.css`
   - `/portal` (`portal.blade.php`) → `public/dist/portal.min.js` + `public/dist/portal.min.css`
   - `/booking` (`booking.blade.php`) → `public/dist/booking.min.js` + `public/dist/booking.min.css`
   - `/admin` (`admin.blade.php`) → `public/dist/admin.min.js` + `public/dist/admin.min.css`
   - `/dashboard` (`dashboard.blade.php`) → `public/dist/dashboard.min.js` + `public/dist/dashboard.min.css`
6. **Laravel Backend Layer (`routes/web.php`, `app/Http/`, `app/Services/`, `app/Models/`):**
   - Route groups guarded by `requester.active`, `staff.active`, and `staff.admin`, backed by `StoreBookingRequest`, `UpdateBookingStatusRequest`, `ConflictDetectionService`, `HandlesBookingPayloads`, and 14 Eloquent models.

---

### 2.3 Relational MySQL Data Architecture (14 Domain Tables + 5 Infrastructure Tables)

Per panelist directive, the system migrated from NoSQL documents to a normalized **Third Normal Form (3NF)** relational MySQL schema (`InnoDB`, `utf8mb4_unicode_ci`) with **16 explicit foreign-key constraints**:

#### Domain Tables (14)

| # | Table | Purpose & Key Columns | Relationships / Access |
| :-: | :--- | :--- | :--- |
| 1 | **`users`** | Staff (`admin`, `facility_incharge`) and Requester (`requester`) accounts (`email` unique, `password` bcrypt, split name fields, `contact_number`, `position`, `role`, `status`, `created_by_user_id`, `last_login_at`). | Self-referencing FK `created_by_user_id -> users(id)`. Staff manage via `/api/users`; requesters self-register via `/api/requester/register`. |
| 2 | **`requester_profiles`** | 1:1 requester profile defaults (`user_id` unique, `requester_type`, `department_id`, Internal department/office/employee ID, External agency/office/organization, `address`, `short_address`, `address_details` JSON). | `user_id -> users(id)` (`CASCADE`), `department_id -> departments(id)` (`SET NULL`). Prevents forcing profile columns onto Staff accounts (3NF). |
| 3 | **`facilities`** | Campus venues (`name`, `description`, `capacity`, `status`, `visibility` `both\|internal\|external`, `amenities` JSON, `thumbnail_path`, `sort_order`). | Public read (`GET /api/facilities`); **True Admin** write. |
| 4 | **`facility_images`** | Normalized gallery photos (`facility_id`, `image_path`, `sort_order`). | `facility_id -> facilities(id)` (`CASCADE`). Lazy-loaded via `GET /api/facilities/{id}/images`. |
| 5 | **`classrooms`** | Individual rooms (`name`, `capacity`, `status`, `sort_order`). | Public read; **True Admin** write. |
| 6 | **`vehicles`** | Campus vehicles (`name`, `description`, `capacity`, `status`, `sort_order`). | Public read; **True Admin** write. |
| 7 | **`drivers`** | Driver roster (`name`, `phone`, `status`, `sort_order`). | **Staff only** read/assign; **True Admin** write. |
| 8 | **`departments`** | Categories, offices/schools, and CAPITAL-LETTER `head_name`. | Public read; **True Admin** write. |
| 9 | **`equipments`** | Reservable equipment (`name`, `visibility`, `max_qty`, `status`, `sort_order`). | Public read; **True Admin** write. |
| 10 | **`bookings`** | Core reservation ledger (`reference_id` unique, `user_type`, FKs `facility_id`, `classroom_id`, `department_id`, `assigned_driver_id`, `requester_user_id`, `created_by_user_id`, requester snapshot fields, dates/times, `status` enum, `denial_reason`, `denied_at`, `archived`, `archived_at`, `archived_by`, `archive_year`, `has_letter_of_intent`, `letter_of_intent_path`, `has_receipt`, `receipt_path`, `is_special_booking`). | 6 foreign keys (`facilities`, `classrooms`, `departments`, `drivers`, `users` requester, `users` creator). Full PII visible only to Staff or owning `requester_user_id`. Public calendar reads only stripped schedule fields via `/api/public/schedule`. |
| 11 | **`booking_vehicles`** | Normalized M:N bridge between `bookings` and `vehicles` (`booking_id`, `vehicle_id`, `vehicle_name`). | `booking_id -> bookings(id)` (`CASCADE`), `vehicle_id -> vehicles(id)` (`SET NULL`). Eliminates repeating array attributes (1NF/3NF). |
| 12 | **`booking_equipments`** | Normalized M:N bridge between `bookings` and `equipments` (`booking_id`, `equipment_id`, `item_name`, `quantity`). | `booking_id -> bookings(id)` (`CASCADE`), `equipment_id -> equipments(id)` (`SET NULL`). |
| 13 | **`activity_logs`** | Append-only audit trail (`actor_user_id`, `actor_uid`, `actor_email`, `actor_name`, `actor_role`, `action`, `category`, `target_id`, `target_label`, `details` JSON, `month_key`, `created_at`). | `actor_user_id -> users(id)` (`SET NULL`). No `UPDATE` route exists; **True Admin** read & monthly purge only. |
| 14 | **`settings`** | Key-value JSON configs (`key` PK: `bookingId`, `signatories`, `system`; `value` JSON; `updated_by_user_id`; `updated_at`). | `updated_by_user_id -> users(id)` (`SET NULL`). Public read; `signatories` Staff update; `bookingId` & `system` True Admin only. |

#### Laravel Infrastructure Tables (5) & Private File Storage
- **`migrations`**, **`sessions`** (database session store supporting dual guards), **`cache`**, **`cache_locks`** (supports atomic rate-limiter locks & 60s email replay guard), and **`password_reset_tokens`**.
- **Private Storage (`storage/app/private/`):** `letters_of_intent/{booking_id}.pdf` and `receipts/{booking_id}.{ext}` are stored outside `public/` and served only through authenticated Staff endpoints (`/api/bookings/{booking}/letter-of-intent` and `/api/bookings/{booking}/receipt`).
- **Symlink-Free Facility Media (`storage/app/public/facilities/`):** Streamed through `GET /media/facilities/{filename}` (`MediaController`) with strict path-traversal and MIME validation so shared hosting never depends on `storage:link`.

---

## 3. How Every Major Feature Was Designed & Added

### 3.1 Public Landing Page & Synchronized Availability Calendar (`/`)
- **Facilities Showcase (`facilities-app.js`):** Vue 3 fetches active facilities from `GET /api/facilities` and lazy-loads gallery images from `GET /api/facilities/{id}/images` when a facility detail modal opens.
- **Availability Calendar (`calendar-view.js`, `calendar-controller.js`):** FullCalendar 6 polls `GET /api/public/schedule` (`PublicBookingController::schedule()`), which returns ONLY non-archived, non-rejected schedule slots (`facility`, `classroom`, `vehicle`, `userType`, `status`, `startDate`, `endDate`, `startTime`, `endTime`) with **zero personal information**.
- **Single-Source Color Map & Deep-Links:** `CalendarView.buildFacilityColorMap()` synchronizes legend swatches and calendar event pills (including `Conference Room` / `SDMC Conference Room` normalization and `#db2777` for Vehicles). Clicking any date opens a slot-availability modal with deep-links to `/booking?date=...&facility=...`.

### 3.2 Dedicated Requester Portal (`/portal`), Smart Navbar & Express Repeat-Booking (`/booking`)
- **Smart Navbar Login Button (`navbar.js` + `#navPortalBtn`):** Present across `/`, `/portal`, and `/booking`; checks `RequesterAuthModel.me()` on page load and listens for `sic:requester-auth-changed` / `sic:requester-revoked` events to switch cleanly between **`Login`** and **`My Portal`** (with an active status dot) using `.textContent` for XSS safety.
- **Dedicated Requester Portal (`/portal`, `portal.blade.php`, `portal-controller.js`):**
  - **Auth Gate, Registration Success Modal & Email Verification (`#portalAuthGate`, `#regSuccessModal`):** New requesters register with `email_verified_at = null`, receive a branded 60-minute HMAC-signed verification email (`RequesterVerificationMail`), and see a **Registration Successful** pop-up modal with a rate-limited **Resend Verification Email** button (60s cooldown, anti-enumeration safe). Unverified accounts cannot sign in (`403 email-unverified`) or access protected routes (`EnsureActiveRequester`) until clicking the inbox link (`GET /requester/verify-email/{id}/{hash}` → `/portal?verified=1`). Strict `?next=booking` same-origin whitelisting and inline `sic:requester-revoked` handling keep requesters isolated from `admin.html`.
  - **KPI Strip & My Reservations (`#portalReservationsPanel`):** Shows 5 live status counters (`Total`, `Pending`, `Pending Payment`, `Approved`, `Rejected`), search/status filter pills, **Upload Receipt** deep-links (`/booking?tab=receipt&ref=<REF>`), **Download Official PDF** (`PdfService.downloadBookingPdf`), and **Book Again** shortcuts (`/booking?facility=<VENUE>`).
  - **Embedded Live Calendar (`#portalCalendarPanel`):** FullCalendar 6 inside the portal with a toggle between **All Campus Availability** (PII-free `/api/public/schedule`) and **My Bookings Only** (personal bookings with status badges), calling `calendar.updateSize()` on tab reveal and jumping straight to `/booking?date=...&facility=...` when clicking an available slot.
  - **Profile & Password Editor (`#portalProfilePanel`):** Updates saved Internal/External profile defaults and password via `PATCH /api/requester/profile` and immediately refreshes `#navPortalBtn`.
- **Mandatory Auth Gate & Express Repeat-Booking Mode (`/booking`):**
  - Unauthenticated visitors see `#requesterAuthGate` (`401 Unauthenticated` enforced server-side on `POST /api/public/bookings` and `POST /api/requester/bookings`).
  - **Express Repeat-Booking Mode (`#intSavedProfileCard`, `#extSavedProfileCard`):** Signed-in requesters with complete saved profile details see a compact collapsed *"Using Your Saved Profile"* summary card (`[Edit Details]` toggle) and jump straight to selecting Facility/Vehicle, Date & Time, Purpose, and Equipment without re-typing personal info. Hidden profile fields automatically expand if validation flags an error, `AddressService.applySavedAddress()` preserves External addresses even when `psgc.gitlab.io` is offline, and newly filled profile fields silently auto-sync back via `PATCH /api/requester/profile` on booking submission.
  - **Quick Account Bar & Deep-Links (`#requesterAccountBar`):** Links directly back to **`My Portal`** (`#reqPortalLinkBtn`), supports inline `My Bookings` (`GET /api/requester/bookings`), and auto-opens & pre-fills `#receiptRefId` on `?tab=receipt&ref=<REF>`.
- **Dual Workflows:**
  - **Internal Reservations:** Enforces `@sic.edu.ph` or `@gmail.com` (when `testingMode = false`), 11-digit Philippine mobile (`09XXXXXXXXX`), Department → Office/School cascade (auto-filling Dean/Office Head), and starts in `Pending`.
  - **External Reservations:** Live PSGC Philippine address selector (with automatic manual-input fallback if PSGC is offline), required **Letter of Intent PDF** verified both client-side (`hasPdfMagicBytes()`) and server-side (`HandlesBookingPayloads::decodePdfDataUrl()` checks MIME, `<= 5 MB`, and `%PDF-` header bytes), starts in `Pending Payment`, and enables **Upload Receipt** (`POST /api/public/bookings/lookup-receipt` + `POST /api/public/bookings/{booking}/receipt`) strictly on bookings owned by that authenticated requester (`requester_user_id === $requester->id`).
- **Transactional Sequential IDs & Conflict Pre-Check:** Inside `DB::transaction()` (`HandlesBookingPayloads::createBookingTransactionally()`), Laravel acquires `lockForUpdate()` on `settings['bookingId']` and calls `ConflictDetectionService::findConflicts(..., ['Approved'], lockForUpdate: true)`. If clear, it formats and increments `SIC-2026-001` atomically and creates the `bookings`, `booking_vehicles`, `booking_equipments`, and private LOI file together.

### 3.3 Official PDF Form Generator (`pdf-service.js`)
- Dynamically builds print-ready **Request for the Use of Facilities/Vehicles/Equipment (RFUFVE)** PDFs in the browser via `jsPDF`, loading official signatory names and FIC contact email from `/api/settings/signatories`.
- Supports Internal (2-copy layout) and External (VP for Administration & Finance block) PDFs, attached directly to approval/submission emails and accessible via `/booking?form={id}` (`GET /api/public/bookings/{booking}/approved-pdf` for Approved bookings only).

### 3.4 Laravel Mail SMTP & Guarded Notification System (`EmailController`, `RateLimitController`)
- Replaced legacy standalone scripts with Laravel's `ReservationNotificationMail` (`resources/views/emails/reservation-notification.blade.php`) sent via SMTP (`MAIL_MAILER=smtp`, `smtp.hostinger.com` in production, `log` in local dev).
- **Single-Use `emailToken` + Replay Suppression:** Public submissions first call `POST /api/rate-limit` (`RateLimitController::check()`, max **3 / 5 min per email** and **5 / 5 min per IP**), which mints a single-use 64-hex-char `emailToken` (`10`-minute TTL) bound to the recipient email. `EmailController::send()` atomically consumes the token via `Cache::pull()`, enforces `Cache::add()` 60-second replay suppression, verifies `base64` PDF payloads (`<= 2.5 MB` + `%PDF-` header), strips `\r\n\0` header characters, and injects the FIC `Reply-To` contact email.

### 3.5 Dual-Role Management Portal (`/admin` → `/dashboard`)
- **Three Distinct System Roles Across Two Guards:**
  - **True Administrator (`admin` on `web` guard):** Full oversight—Reservations (View, Approve, Deny, Assign Drivers, `+ Special Booking`), Catalogs (Facilities & Photos, Classrooms, Vehicles, Drivers, Departments, Equipment), Booking ID Settings, PDF Signatories, Reports (**Integrity PDF + Excel `.xlsx`**), **Accounts (`Staff Accounts` + `Requester Accounts` tabs, including direct password resets with Admin password verification)**, Audit Logs (view & monthly purge), Backups/JSON Restore, **Yearly Archiving**, deleting **Denied** bookings, and toggling **Testing / Backdate Mode**.
  - **Facility-In-Charge (`facility_incharge` on `web` guard):** Daily operations only—Reservations (View, Approve, Deny, Assign Drivers, `+ Special Booking`, view-only Archived tab), **Print-Only Integrity PDF Reports**, and **PDF Signatories**. All Admin-only modules are hidden in UI and blocked server-side by `EnsureTrueAdmin` (`staff.admin` middleware returning HTTP `403`).
  - **Requester (`requester` on `requester` guard):** Authenticated access solely to `/portal` (My Reservations, Live Calendar, Profile & Password) and `/booking` (Express Repeat-Booking forms, owned receipt uploads, inline `My Bookings`)—completely blocked from all staff endpoints (`401`/`403`).
- **Two-Step Archive-Before-Delete, Yearly Archiving & 30-Day Denied Purge:**
  - `BookingController::destroy()` rejects any permanent delete unless `status === 'Rejected'` AND `archived === true`.
  - Past-year Approved/Pending records move out of active queues non-destructively via `POST /api/bookings/archive-year` (`year < currentYear`, restorable anytime via `POST /api/bookings/restore-archived`).
  - `POST /api/bookings/purge-expired-denied` removes `Rejected` bookings whose `denied_at <= now()->subDays(30)` along with their private LOI/receipt files.
- **Pessimistic Conflict Hard-Block & `Conflicts` Tab:**
  - `Conflicts` tab ranks overlapping `Pending ↔ Pending` and `Pending ↔ Approved` bookings side-by-side (`#1 First Submitted` vs `#2 Later Request`).
  - `BookingController::updateStatus()` (`Approved`) and `storeSpecial()` wrap `ConflictDetectionService::findConflicts(..., ['Approved'], lockForUpdate: true)` inside `DB::transaction()` and return HTTP `409 Conflict` if any facility (alias-normalized), exact classroom, vehicle, or assigned driver overlaps.
- **Tamper-Evident Integrity PDF Reports (`reports-app.js`, `pdf-service.js`):** Print-only locked PDF (`userPermissions: ['print']`) stamped with generator metadata and a 12-character SHA-256 verification code recorded in `activity_logs` (`REPORT_EXPORT`).

---

## 4. Complete Security Architecture (10 Defense-in-Depth Layers)

1. **Server-Side RBAC Middleware (`routes/web.php`, `EnsureActiveStaff`, `EnsureTrueAdmin`, `EnsureActiveRequester`):**
   - Every API endpoint checks fresh database role and `status === 'Active'` on every request—bypassing frontend JS in DevTools cannot unlock Admin/FIC actions or read other users' data.
   - `UserController::update()` prevents self-deactivation, self-downgrade, cross-promotion between `requester` and staff roles, and deactivating/downgrading the last active Administrator.
2. **Dual-Guard Session Isolation & Live Revocation (`GuardSessionAuthorizer`):**
   - `web` and `requester` guards use independent session keys in the `sessions` table. Signing out of one guard (`logout` or revocation) migrates the session when the sibling guard is active (`session()->migrate(true)`) instead of destroying the sibling session.
   - Polled `/api/auth/me` and `/api/requester/me` detect deactivated or deleted users immediately and revoke the invalid guard session mid-session (`?reason=revoked`).
3. **Zero-PII Public Data Isolation & Private File Storage:**
   - `GET /api/public/schedule` strips all requester PII (no names, emails, phones, addresses, or purposes).
   - `storage/app/private/letters_of_intent/` and `storage/app/private/receipts/` are unreachable via direct HTTP URLs; only authenticated Staff download them through `BookingController::letterOfIntent()` / `receipt()`, and requester receipt uploads enforce `requester_user_id === Auth::guard('requester')->id()`.
4. **Authentication Hardening, Throttling & Idle Timeout:**
   - Bcrypt password hashing (`BCRYPT_ROUNDS=12`), per-email+IP login throttling (`5 attempts / 60s` → HTTP `429`), anti-enumeration login errors (`"Invalid email or password. Please try again."`), password re-authentication (`POST /api/auth/reauthenticate` / `UserController::resetPassword()`), and 30-minute cross-tab idle auto-logout (`idle-timeout.js`).
5. **Anti-Spam Rate Limiting & Email Anti-Replay (`RateLimitController`, `EmailController`):**
   - Atomic `Cache::lock()` rate limiting (**3 / 5 min per email**, **5 / 5 min per IP** → HTTP `429` + `Retry-After`), single-use 64-hex-char `emailToken` burned on first use via `Cache::pull()`, 60-second SHA-256 replay lock (`Cache::add()`), and route throttling on `/api/requester/register`, `lookup-receipt`, and `uploadReceipt`.
6. **Input Validation, XSS Sanitization & Restore Whitelisting:**
   - Blade auto-escaping + `Utils.escapeHtml()` + `Utils.sanitizeUrl()` (blocking `javascript:` / `data:text/html`), `EmailController::cleanHeaderString()` (stripping `\r`, `\n`, `\0`), strict Laravel `FormRequest` / `Validator` rules, and `BookingController::ALLOWED_RESTORE_FIELDS` whitelisting on JSON backup restores.
7. **Strict Binary File Upload Verification:**
   - Letter of Intent PDFs require `data:application/pdf;base64,`, `<= 5 MB` file/decoded binary size (enforced consistently in both the client UI and server validation), and `%PDF-` 5-byte magic-byte check both client-side and server-side.
   - Receipt images require `<= 5 MB`, `getimagesizefromstring()` validation, and exact binary-to-MIME matching (`png`/`jpg`/`webp`).
8. **HTTP Security Headers, CSRF & Apache `.htaccess` Hardening:**
   - CSRF tokens verified on all state-changing `POST`/`PUT`/`PATCH`/`DELETE` routes (`ApiClient` handles automatic `419` token refresh).
   - CSP `<meta>` policies on all 5 Blade views + root `.htaccess` (`Options -Indexes`, `ServerSignature Off`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, `unset X-Powered-By`, and `403` blocks on `/app/`, `/config/`, `/database/`, `/resources/`, `/routes/`, `/storage/`, `/vendor/`, `.env`, `.md`, `.sqlite`).
9. **Immutable Server-Stamped Audit Trail (`activity_logs`):**
   - `ActivityLogController::store()` derives `actor_user_id`, `actor_email`, `actor_name`, `actor_role`, `month_key`, and `created_at` strictly from the authenticated server session—actors cannot forge another staff member's identity, and no `PUT`/`PATCH` update endpoint exists.
10. **Source Obfuscation & Credential Hygiene:**
    - `scripts/build-prod.js` wraps every page's JS in an IIFE, strips comments/`debugger` with Terser, obfuscates with `javascript-obfuscator`, and emits zero `.map` files into `public/dist/`.
    - Database and SMTP secrets live exclusively in gitignored `.env` (`.env.production.example` holds placeholders only).

---

## 5. IT Panelist / Technical Defense Q&A Cheat Sheet

### Q1: *"Why did you build this on PHP Laravel 11 + MySQL?"*
> *"San Isidro College's production hosting stack runs PHP and MySQL, and panelists specifically recommended an institutional relational backend. Migrating to **Laravel 11 + 14-table 3NF MySQL (`InnoDB`)** gives us full server-side RBAC middleware, normalized foreign-key integrity (e.g., `requester_profiles`, `booking_vehicles`, `booking_equipments`), atomic row-level locking (`lockForUpdate()`), database-backed sessions, and native Laravel Mail SMTP—without external BaaS vendor lock-in."*

### Q2: *"How does dual-guard authentication keep Requesters and Staff completely separate?"*
> *"We configured two isolated session guards in `config/auth.php`: `web` for Staff (`admin`, `facility_incharge`) and `requester` for registered Requesters (`requester`). `GuardSessionAuthorizer` verifies both role and `Active` status directly from MySQL on every request, enforces strict cross-portal separation (`401`/`403` if a requester calls `/api/bookings`), and lets an evaluator even test a requester tab and a staff tab in the same browser session without overwriting each other."*

### Q3: *"How do you protect personal information (Data Privacy Act) when the homepage calendar is public?"*
> *"Public calendar and conflict-check widgets query `GET /api/public/schedule`, which selects only non-archived, non-rejected schedule metadata (`facility`, `classroom`, `vehicle`, `userType`, `status`, dates, and times) with zero names, emails, contact numbers, or purposes. Full booking records and `My Bookings` are scoped by `requester_user_id` or Staff middleware, and uploaded LOIs/receipts live in private storage (`storage/app/private/`) served only to authenticated Staff."*

### Q4: *"What stops two users or two admins from generating duplicate Reference IDs or double-booking a room at the exact same second?"*
> *"Inside `DB::transaction()`, `HandlesBookingPayloads::createBookingTransactionally()` acquires a pessimistic MySQL row lock (`lockForUpdate()`) on `settings['bookingId']` before allocating and incrementing `SIC-2026-001`, and both `store()` and `BookingController::updateStatus()` / `storeSpecial()` run `ConflictDetectionService::findConflicts(..., ['Approved'], lockForUpdate: true)` inside the transaction. Overlapping an Approved facility, exact classroom, vehicle, or driver returns HTTP `409 Conflict`."*

### Q5: *"What stops someone from bypassing frontend validation or calling API endpoints from Postman / DevTools?"*
> *"Every validation and security rule is duplicated server-side in Laravel: CSRF tokens on all writes, `EnsureActiveRequester` / `EnsureActiveStaff` / `EnsureTrueAdmin` middleware, `StoreBookingRequest` (`3-day notice`, `8 AM–5 PM` working hours via `now('Asia/Manila')` when `testingMode = false`, `%PDF-` magic bytes), `RateLimitController` (`3/5m` email, `5/5m` IP), and `EmailController` single-use token verification."*

### Q6: *"How do you prevent someone from uploading a malicious `.exe` or `.html` disguised as `letter.pdf` or a receipt image?"*
> *"Both frontend and backend inspect binary signatures, not just file extensions. `HandlesBookingPayloads::decodePdfDataUrl()` verifies `data:application/pdf;base64,`, caps size at `5 MB`, and checks that the decoded bytes begin with `%PDF-`. `decodeReceiptImageDataUrl()` runs PHP's `getimagesizefromstring()` and confirms the detected binary image type (`png`/`jpg`/`webp`) matches the declared MIME subtype. Files are saved outside `public/` and never executed."*

### Q7: *"How do you stop someone from spamming bookings or replaying emails?"*
> *"`POST /api/rate-limit` uses `Cache::lock()` to enforce max **3 requests per 5 minutes per email** and **5 per 5 minutes per IP** (`HTTP 429` + `Retry-After`), minting a 64-hex-char single-use `emailToken`. `POST /api/send-email` consumes that token atomically via `Cache::pull()`, enforces a 60-second SHA-256 replay lock (`Cache::add()`), strips `\r\n\0` header characters, and routes `/api/requester/register`, `lookup-receipt`, and `uploadReceipt` also apply Laravel's `throttle` middleware."*

### Q8: *"Why have Administrator, Facility-In-Charge, and Requester roles?"*
> *"Principle of Least Privilege. Requesters can only submit and track their own reservations and upload receipts for their own `Pending Payment` bookings. The **Facility-In-Charge** handles daily operations (approving/denying, assigning drivers, `+ Special Booking`, PDF signatories, print-only Integrity PDF reports). Only the **True Administrator** manages campus catalogs, Booking ID counters, Staff & Requester accounts (including password resets), audit logs, backups, yearly archiving, Denied deletions, and `testingMode`."*

### Q9: *"Why can't staff permanently delete Approved bookings?"*
> *"To preserve institutional accountability and auditability. Past years' records are safely moved out of active views via non-destructive **Yearly Archiving** (`archive_year < currentYear`, restorable anytime). `BookingController::destroy()` enforces that only `Rejected` (Denied) bookings already moved to `archived = true` can be permanently deleted, alongside automatic 30-day cleanup (`purgeExpiredDenied()`)."*

### Q10: *"What if someone tries to open `/app/`, `/.env`, `/resources/js/`, or `/database/` directly in a browser?"*
> *"The root `.htaccess` rewrites web traffic into `public/` while returning **HTTP `403 Forbidden`** for internal directories (`app`, `bootstrap`, `config`, `database`, `resources`, `routes`, `storage`, `tests`, `vendor`, `scripts`, `node_modules`, `.git`) and sensitive dotfiles (`.env`, `composer.json`, `.md`, `.sqlite`). Frontend pages load only compiled, obfuscated bundles in `public/dist/*.min.js`."*

### Q11: *"Wait—did you use AI coding tools while building or migrating this?"*
> *"Yes, we used AI coding assistance as an engineering productivity copilot alongside our own system design, testing, and verification—just like modern software teams. We defined SIC's reservation rules, normalized the 14-table 3NF MySQL schema, verified dual-guard session isolation and signed email verification, ran PHPUnit feature suites (`59+` automated tests) and live MySQL HTTP smoke tests, and reviewed every security boundary ourselves."*

---

## 6. Quick 5-Minute Pre-Testing Checklist (XAMPP / Hostinger)

1. **Verify Compiled Bundles:** Confirm `npm run build` has been run so `public/dist/*.min.js` and `public/dist/*.min.css` reflect the latest `resources/js/` and `resources/css/` changes.
2. **Verify Database State:**
   - **Local XAMPP:** MySQL running (`127.0.0.1:3306`), `.env` configured (`DB_DATABASE=sic_bookingsystem`), freshly seeded via `php artisan migrate:fresh --seed`.
   - **Hostinger / Production:** `database/sic_bookingsystem_hostinger.sql` imported via phpMyAdmin, `.env` created from `.env.production.example` with `APP_KEY`, `DB_*`, and Hostinger `MAIL_*` SMTP credentials, plus `php artisan config:cache`.
3. **Check `Testing / Backdate Mode`:** Sign in as Admin → Data Management → check whether `testingMode` should be **ON** (testing at night or < 3 days out) or **OFF** (demonstrating the strict 3-day advance notice & 8 AM–5 PM PHT guard).
4. **Hard Refresh Browser (`Ctrl + Shift + R`):** Ensure the browser pulls the latest `public/dist/*.min.*` bundles.
5. **Have Test Accounts Ready:** Keep one **True Admin** (`admin@sic.edu.ph`), one **Facility-In-Charge** (`fic@sic.edu.ph`), and one **Requester** (`requester.internal@sic.edu.ph` / `requester.external@example.com` on `/portal` & `/booking`) ready to demonstrate end-to-end dual-guard workflows.
