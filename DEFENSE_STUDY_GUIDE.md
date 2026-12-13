---
title: SIC Booking System — Complete Defense Study Guide
tags:
  - defense
  - study-guide
  - sic-booking-system
  - capstone
  - laravel
  - mysql
created: 2026-12-06
updated: 2026-12-13
---

# SIC Digital Reservation System — Complete Defense Study Guide

> [!tip] How to Use This Note on Your Phone (Obsidian)
> - **Don't memorize line-by-line code.** Focus on the **big picture**, the **5 flows**, and the **clickable Q&A flashcards** at the bottom.
> - Tap any folded **`> [!question]-`** box to reveal the answer like a flashcard.
> - Before defense day, read the **30-Second Intro** out loud 5 times until it feels natural.

---

## Quick Jump (Table of Contents)
- [[#30-Second System Intro (Memorize This First)]]
- [[#Block 1: The 6 Code Patterns Used Everywhere]]
- [[#Block 2: The 5 Blade Pages & Folder Map (Laravel + MVC)]]
- [[#Block 3: The 5 Core System Flows]]
- [[#Block 4: "Show Me the Code" Pinpoint Map]]
- [[#Extra 1: Database Design (14 Domain Tables + 5 Laravel Infrastructure Tables)]]
- [[#Extra 2: Booking Status Lifecycle (Start to Finish)]]
- [[#Extra 3: Role Permissions (Admin vs Facility-In-Charge vs Requester)]]
- [[#Extra 4: Special Features Panelists Notice Live]]
- [[#Extra 5: Complete File-by-File Dictionary (Every File in 1 Line)]]
- [[#Extra 6: Top 17 Panelist Q&A Flashcards]]
- [[#Extra 7: Defense Day Checklist, Live Demo Edit & Rescue Plan]]

---

## 30-Second System Intro (Memorize This First)

> [!quote] Say This When Asked "Explain Your System"
> "Our system is the **San Isidro College Digital Facility & Vehicle Reservation System** (`sicreservations.com` / SIC Laravel domain). It uses a **PHP Laravel 11 + 3NF MySQL** full-stack architecture:
> 1. **Frontend:** Five **Blade pages** (`/`, `/portal`, `/booking`, `/admin`, `/dashboard`) using **Bootstrap 5** and strict **MVC JavaScript** paired with **Vue.js 3** (for Login, Facilities Showcase, and Reports), communicating through a centralized CSRF-protected **`ApiClient`** and polling hub.
> 2. **Database:** A normalized **14-table 3NF MySQL (`InnoDB`)** schema (plus 5 Laravel infrastructure tables for sessions, cache, and migrations) with **16 foreign-key constraints** and row-level locking (`lockForUpdate()`).
> 3. **Dual-Guard Security & Requester Accounts:** Separate **`web`** (Administrator & Facility-In-Charge) and **`requester`** (Internal & External requesters) session guards enforce RBAC middleware, mandatory requester sign-in, private receipt/LOI storage, and **Laravel Mail SMTP** notifications.
> 4. **Production Build:** `npm run build` bundles and obfuscates `resources/js/` and `resources/css/` into `public/dist/` with zero source maps, while root `.htaccess` blocks direct browser access to internal Laravel directories and `.env`."

---

## Block 1: The 6 Code Patterns Used Everywhere

Almost every frontend and backend file repeats these exact **6 patterns**. Recognize these and 90% of the code stops looking scary.

### 1. The "Private Bubble" Wrapper — IIFE (`resources/js/`)
```js
(function () {
  'use strict';

  const LAYER = 'AuthModel';        // private — only THIS file sees it
  const AuthModel = { ... };        // private at first

  window.AuthModel = AuthModel;     // share ONLY AuthModel with other files
})();
```
- **Plain English:** Wraps each JS file so variables don't collide across files. Only the finished module (`window.AuthModel`) is exposed.
- **Technical Name:** **IIFE** (*Immediately Invoked Function Expression*).

### 2. Async API Requests — `async / await` + `try / catch`
```js
async login(email, password) {
  try {
    const res = await ApiClient.post('/api/auth/login', {
      email: String(email || '').trim().toLowerCase(),
      password: String(password || '')
    }, { skipStaffRedirect: true });
    return { user: res && res.user ? res.user : null };
  } catch (err) {
    Logger.error(LAYER, 'Login failed:', err);
    throw err;
  }
}
```
- `async` / `await` waits for Laravel's JSON response without freezing the browser UI.
- `ApiClient` (`resources/js/core/api-client.js`) automatically injects `X-CSRF-TOKEN`, resolves subdirectory paths (`/bookingsystem/...`), and retries once if a `419` CSRF token expires.

### 3. Grabbing HTML & Listening for Clicks — DOM Events
```js
const eventModalEl = document.getElementById('eventModal');
if (eventModalEl) {
  eventModalEl.addEventListener('click', (e) => {
    if (e.target === e.currentTarget) closeEventModal();
  });
}
```
- `document.getElementById(...)` finds the HTML element rendered by Blade.
- `.addEventListener('click', ...)` triggers controller workflows when the user interacts with buttons or forms.

### 4. Live Sync Without WebSockets — `ApiClient.poll()` & `ApiClient.invalidate()`
```js
return ApiClient.poll(
  'public-schedule',
  async () => {
    const res = await ApiClient.get('/api/public/schedule', { skipStaffRedirect: true });
    return Array.isArray(res && res.bookings) ? res.bookings : [];
  },
  (bookings) => onUpdate(bookings),
  (err) => Logger.warn(LAYER, 'Calendar listener error:', err),
  15000
);
```
- Models subscribe to Laravel REST endpoints on short intervals (`5s` for staff bookings, `15s` for public schedule & auth guards) so shared hosting (XAMPP / Hostinger) gets live updates without requiring a paid Node/WebSocket server.
- After any write (`POST`/`PUT`/`PATCH`/`DELETE`), models call `ApiClient.invalidate([...])` to trigger an immediate refresh!

### 5. Laravel Atomic Database Transactions — `DB::transaction()` + `lockForUpdate()`
```php
return DB::transaction(function () use ($setting, $conflictService, $conflictTarget): array {
    $setting = $this->lockBookingIdSetting($now);          // SELECT ... FOR UPDATE on settings['bookingId']
    $conflicts = $conflictService->findConflicts(
        $conflictTarget, null, ['Approved'], lockForUpdate: true
    );
    // Allocate SIC-2026-001, increment nextSequence, insert booking + pivots + private LOI
});
```
- **Plain English:** All-or-nothing MySQL transaction! Locks the `bookingId` counter row and overlapping bookings inside InnoDB so two people clicking Submit or Approve at the exact same millisecond **never** get the same Reference ID or double-book a facility.

### 6. Vue.js 3 (Used in ONLY 3 Files!)
Used ONLY in `login-app.js`, `facilities-app.js`, and `reports-app.js`:
- `data()` = Reactive state (`this.email`, `v-model`).
- `mounted()` = Runs once when the Blade page loads.
- `computed` = Auto-recalculated properties (e.g., filtered bookings in Reports).
- `methods` = Button handlers (`login()`, `exportToExcel()`).
- `.mount('#loginApp')` = Attaches Vue to `<div id="loginApp">` (using `@{{ ... }}` in Blade so Laravel Blade ignores Vue's double braces).

---

## Block 2: The 5 Blade Pages & Folder Map (Laravel + MVC)

### System Architecture Diagram
```mermaid
flowchart TD
    UI["5 Blade Pages + Bootstrap 5 + CSS\n(home, portal, booking, admin, dashboard)"]
    VUE["Vue 3 Apps (resources/js/vue-apps/)\nlogin, facilities, reports"]
    VIEW["MVC Views (resources/js/views/)\nPure DOM rendering"]
    CTRL["MVC Controllers (resources/js/controllers/)\nClicks, form validation, orchestration"]
    SVC["Frontend Services (resources/js/services/)\nPDF, Email, RateLimit, PSGC Address, Notifs"]
    MDL["Frontend Models + ApiClient\n(resources/js/models/ + core/api-client.js)"]
    API["Laravel 11 Backend (routes/web.php)\nDual Guards: web & requester\nMiddleware, FormRequests, Controllers, Services"]
    DB[("MySQL / MariaDB InnoDB (3NF)\n14 Domain Tables + 5 Laravel Infra Tables")]
    MAIL["Private Disk (storage/app/private/)\n+ Laravel Mail SMTP"]

    UI --> VUE
    UI --> CTRL
    CTRL --> VIEW
    CTRL --> SVC
    CTRL --> MDL
    VUE --> MDL
    MDL -->|"CSRF JSON REST API"| API
    API --> DB
    API --> MAIL
```

### The Restaurant Analogy (How Laravel + MVC Folders Work)
| Folder / File | Restaurant Role | Exact Job |
| :--- | :--- | :--- |
| **`resources/views/*.blade.php` + `css/`** | Dining Room | 5 HTML screens, forms, modals, Navy & Gold styling |
| **`resources/js/views/` & `vue-apps/`** | Waiters | Render tables, popups, cards — never talk directly to MySQL |
| **`resources/js/controllers/`** | Dining Manager | Handles clicks/forms, runs client UX checks, calls Models & Services |
| **`resources/js/models/` + `api-client.js`** | Order Window | Sends CSRF-protected `fetch()` calls and polls Laravel APIs |
| **`routes/web.php` + `app/Http/Middleware/`** | Security Checkpoint | Enforces `requester.active`, `staff.active`, `staff.admin`, and throttling |
| **`app/Http/Controllers/` + `Services/`** | Head Chef | Validates requests (`FormRequest`), checks conflicts, runs transactions |
| **`app/Models/` + `database/migrations/`** | Pantry & Inventory | 14 Eloquent models mapped cleanly to 3NF MySQL InnoDB tables |
| **`storage/app/private/` + `app/Mail/`** | Locked Vault & Mailroom | Stores private LOIs & receipts outside `public/` + sends SMTP emails |
| **`scripts/build-prod.js` → `public/dist/`** | Packaging Machine | `npm run build` packs JS/CSS into 5 obfuscated JS + 5 minified CSS bundles |

### The 5 Blade Pages (The Whole App!)
| Route / URL | Who Uses It | Production Bundle | Main JS Modules |
| :--- | :--- | :--- | :--- |
| **`/`** (`home.blade.php`) | Public Visitors | `public/dist/home.min.js` | `navbar.js`, `requester-auth-model.js`, `facilities-app.js`, `calendar-controller.js`, `calendar-view.js` |
| **`/portal`** (`portal.blade.php`) | Authenticated Requesters | `public/dist/portal.min.js` | `portal-controller.js`, `requester-auth-model.js`, `calendar-view.js`, `pdf-service.js`, `navbar.js` |
| **`/booking`** (`booking.blade.php`) | Authenticated Requesters | `public/dist/booking.min.js` | `requester-auth-model.js`, `booking-controller.js`, `booking-form-view.js`, `booking-model.js`, `address-service.js`, 3 services |
| **`/admin`** (`admin.blade.php`) | Staff Login | `public/dist/admin.min.js` | `login-app.js`, `auth-model.js`, `user-model.js` |
| **`/dashboard`** (`dashboard.blade.php`) | Admin & FIC | `public/dist/dashboard.min.js` | `dashboard-controller.js`, `reports-app.js`, `special-booking-controller.js`, catalog/account CRUD controllers |

---

## Block 3: The 5 Core System Flows

### Flow 1: Public Homepage & Availability Calendar (`/`)
1. `facilities-app.js` loads active facilities via `GET /api/facilities` and **lazy-loads** gallery photos via `GET /api/facilities/{id}/images` (streamed symlink-free via `GET /media/facilities/{filename}`).
2. `calendar-controller.js` polls `GET /api/public/schedule` (`PublicBookingController::schedule()`).
3. `/api/public/schedule` exposes **zero personal info** (only facility, classroom, vehicle, userType, status, dates, times).
4. `CalendarView.buildFacilityColorMap()` assigns synchronized colors to facilities (plus rose-pink `#db2777` for Vehicles).
5. Clicking any date opens a modal of booked slots with deep-links (`/booking?date=...&facility=...`) that auto-fill the form after sign-in.

### Flow 2: Smart Navbar Login, Dedicated Requester Portal (`/portal`) & Express Repeat-Booking (`/booking`)
1. **Smart Navbar `Login` / `My Portal` & Dedicated Requester Portal (`/portal`):**
   - Public navbar (`navbar.js`) shows a **`Login`** button on `/`, `/portal`, and `/booking` that automatically switches to **`My Portal`** (with an active indicator dot) once signed in on the `requester` guard.
   - Inside **`/portal`** (`portal-controller.js`), newly registered requesters see a **Registration Successful** pop-up modal (`#regSuccessModal`) and receive a 60-minute HMAC-signed verification email (`RequesterVerificationMail`) via SMTP before signing in (`403 email-unverified` if unverified; rate-limited Resend button). Once verified and signed in, they view **5 live KPI status counters**, filter **My Reservations** (Upload Receipt deep-link, Download Official PDF via `PdfService.downloadBookingPdf()`, Book Again), browse an **embedded Live Calendar** (`All Campus Availability` vs `My Bookings Only`), and edit their **Profile & Password** (`PATCH /api/requester/profile`).
2. **Express Repeat-Booking Mode & Auth Gate (`/booking`):**
   - Unauthenticated visitors see `#requesterAuthGate`; anonymous `POST /api/public/bookings` requests are rejected server-side (`401`).
   - Once signed in, `#requesterAccountBar` links directly to **`My Portal`**, auto-selects the requester's `Internal` or `External` tab, and activates **Express Repeat-Booking Mode**: complete saved profile details collapse into a compact **"Using Your Saved Profile"** summary card (`[Edit Details]` toggle) so requesters jump straight to Facility/Vehicle, Date & Time, Purpose, and Equipment. Any newly filled profile fields silently auto-sync back via `PATCH /api/requester/profile`, and `AddressService.applySavedAddress()` keeps External addresses intact even if `psgc.gitlab.io` is offline.
3. **Validation (`booking-controller.js` + `StoreBookingRequest`):**
   - **Internal:** `@sic.edu.ph` or `@gmail.com` (when `testingMode = false`), 11-digit PH mobile (`09XXXXXXXXX`), Department → Office/School cascade (auto-fills Office Head), starts as `Pending`.
   - **External:** Live PH Address dropdowns (PSGC API + manual fallback), required **Letter of Intent PDF** checked both client-side (`hasPdfMagicBytes()`) and server-side (`HandlesBookingPayloads::decodePdfDataUrl()` checking MIME, size, and `%PDF-` signature), starts as `Pending Payment`.
   - Blank optional fields normalize to `N/A` via `Utils.orNA()`.
3. **Live Form Conflict Check + Server Rate Limiting:**
   - Queries `/api/public/schedule`: overlaps with `Approved` show a **red blocking alert + disable Submit**; overlaps with `Pending` show an **amber warning**.
   - Calls `POST /api/rate-limit` (**3 / 5 min per email**, **5 / 5 min per IP** via `Cache::lock()`), which mints a single-use 64-hex-char `emailToken` (`10`-min TTL).
4. **Transactional MySQL Write (`HandlesBookingPayloads::createBookingTransactionally()`):**
   - Locks `settings['bookingId']` (`lockForUpdate()`), re-verifies no `Approved` conflict (`HTTP 409` if found), allocates `SIC-2026-001`, saves `bookings` (with `requester_user_id = $requester->id`), `booking_vehicles`, `booking_equipments`, and writes private LOI PDF to `storage/app/private/letters_of_intent/{id}.pdf`.
5. **Email Confirmation (`EmailController::send()`):**
   - Consumes the `emailToken` atomically via `Cache::pull()`, enforces 60s SHA-256 replay suppression (`Cache::add()`), and dispatches `ReservationNotificationMail` via Laravel Mail SMTP (with PDF attached for External bookings).
6. **External Receipt Upload (`lookupReceipt` + `uploadReceipt`):**
   - Queries only active `Pending Payment` bookings owned by that signed-in requester (`requester_user_id === $requester->id`), validates receipt image bytes via `getimagesizefromstring()`, stores privately under `storage/app/private/receipts/{id}.{ext}`, and updates status to `Payment Under Review`.

### Flow 3: Staff Dual-Guard Login, Role Separation & Live Revocation (`/admin` → `/dashboard`)
1. `login-app.js` calls `POST /api/auth/login` (`AuthController::login()`). Wrong email and wrong password return the **exact same `401` message** (anti-enumeration), throttled at **5 attempts / 60s** (`HTTP 429`).
2. `AuthController` rejects requester accounts (`403 staff-role-required`) and inactive accounts (`403 account-inactive`), logs in on the **`web`** guard (separate from the `requester` guard!), and regenerates the session.
3. On `/dashboard`, `AuthModel.onChange()` polls `GET /api/auth/me` every 15 seconds. If an Admin deactivates or removes a logged-in staff account, `GuardSessionAuthorizer` immediately revokes only the `web` guard session and redirects to `admin.html?reason=revoked`.
4. `idle-timeout.js` tracks activity across browser tabs via `localStorage`, shows a 2-minute countdown at **minute 28**, logs `AUTH_LOGOUT (idle_timeout)`, and signs out automatically at **minute 30**.

### Flow 4: Approving, Denying & Managing Accounts (`/dashboard`)
- **Approve (`window.approveBooking()` → `PATCH /api/bookings/{id}/status`):**
  1. If a Vehicle booking has no driver assigned yet → requires picking an active driver first.
  2. Server opens `DB::transaction()` and runs `ConflictDetectionService::findConflicts(..., ['Approved'], lockForUpdate: true)` across facilities (with alias normalization), exact classrooms, vehicles, and assigned drivers.
  3. **If conflict exists:** Server returns `HTTP 409 Conflict` and `#approveConflictModal` displays the conflicting Reference ID + a 1-click **"Deny This Request"** button.
  4. **If clear:** Updates `bookings` to `Approved`, generates official 2-copy RFUFVE PDF, dispatches approval email with PDF attached via `/api/send-email`, and appends an audit log entry.
- **Deny (`#denyBookingModal`):**
  1. Requires a written reason (with 4 quick-fill chips).
  2. Stamps `status = 'Rejected'` and `denied_at = now('Asia/Manila')` (starts the **30-day auto-purge** timer).
  3. Emails requester with denial reason + FIC `Reply-To` contact.
- **Accounts Management (`account-controller.js` → `UserController`):**
  - True Admin views both **`Staff Accounts`** (`GET /api/users?role=staff`) and **`Requester Accounts`** (`GET /api/users?role=requester`), can toggle Active/Inactive, edit profiles, and perform **Direct Password Resets** (`POST /api/users/{user}/reset-password`, verified with the Admin's own password and logged as `ACCOUNT_PASSWORD_RESET`).

### Flow 5: The Security Wall (Server-Side Defense-in-Depth)
Even if someone modifies frontend JS in DevTools, **Laravel + MySQL + Apache enforce every boundary**:
- **Middleware & Guards (`routes/web.php`, `GuardSessionAuthorizer`):**
  - `requester.active` (`EnsureActiveRequester`): checks `requester` guard, active status, and `role === 'requester'`.
  - `staff.active` (`EnsureActiveStaff`): checks `web` guard, active status, and `admin` or `facility_incharge` role.
  - `staff.admin` (`EnsureTrueAdmin`): restricts catalog CRUD, user accounts, activity logs, yearly archiving, deletions, backups, and `testingMode` strictly to `admin`.
- **Server-Side Business Rules (`StoreBookingRequest`, `BookingController`, `HandlesBookingPayloads`):**
  - **8:00 AM – 5:00 PM Asia/Manila** working hours + **3-day advance notice** + no past dates when `settings['system']['testingMode'] === false`.
  - Binary `%PDF-` magic-byte validation for LOIs & `getimagesizefromstring()` validation for receipt images; saved outside `public/` in `storage/app/private/`.
  - Append-only `activity_logs` stamped server-side from the authenticated session (`actor_user_id`, `actor_email`, `actor_role`, `month_key`, `created_at`).
  - Two-step deletion (`Rejected` + `archived = true` required in `BookingController::destroy()`), `ALLOWED_RESTORE_FIELDS` whitelist on backup restore.
- **Rate Limiting & Mail Hardening (`RateLimitController`, `EmailController`):**
  - `Cache::lock()` rate limits (**3 / 5m per email**, **5 / 5m per IP**), single-use `emailToken` (`Cache::pull()`), 60s replay suppression (`Cache::add()`), `\r\n\0` header stripping, and route throttles (`register`, `lookup-receipt`, `uploadReceipt`).
- **Apache `.htaccess` + CSP Headers:**
  - Returns `403 Forbidden` for `/app/`, `/bootstrap/`, `/config/`, `/database/`, `/resources/`, `/routes/`, `/storage/`, `/tests/`, `/vendor/`, `/scripts/`, `/node_modules/`, `/.git/`, `.env`, `composer.json`, `.md`, `.sqlite`.
  - Sets `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, `unset X-Powered-By`, plus CSP `<meta>` tags on all 5 Blade views.

---

## Block 4: "Show Me the Code" Pinpoint Map

When a panelist says *"Open the file that handles X"*, jump straight here:

| Topic | Exact File | Line / Function to Show |
| :--- | :--- | :--- |
| **Role Security Middleware & Routes** | `routes/web.php` | L44 (`requester.active`), L76 (`staff.active`), L94 (`['staff.active', 'staff.admin']`) |
| **Dual-Guard Session & Revocation** | `app/Support/GuardSessionAuthorizer.php` | L18 (`authorizeActiveUser`), L84 (`resolveMeUser`), L132 (`revokeSession`) |
| **Admin Last-Admin & Self-Guard** | `app/Http/Controllers/UserController.php` | L123–168 (`update()` DB lock, self-deactivate & last-active-Admin checks) |
| **Zero-PII Public Schedule & Receipt Ownership** | `app/Http/Controllers/PublicBookingController.php` | L24 (`schedule()`), L62 (`store()`), L111 (`lookupReceipt()`), L159 (`uploadReceipt()`) |
| **Working Hours & 3-Day Advance Rule** | `app/Http/Requests/StoreBookingRequest.php` | L309–343 (`testingMode === false` server clock & notice checks) |
| **Atomic Sequential ID (`lockForUpdate`)** | `app/Http/Controllers/Concerns/HandlesBookingPayloads.php` | L150 (`createBookingTransactionally()`), L342–366 (`lockBookingIdSetting` + `nextSequence`) |
| **Server Double-Booking Conflict Engine** | `app/Services/ConflictDetectionService.php` | L14 (`normalizeFacility()`), L43 (`findConflicts()` across facility/room/vehicle/driver) |
| **Denied-Only Deletion / Yearly Archive / 30d Purge** | `app/Http/Controllers/BookingController.php` | L279 (`archive()`), L333 (`archiveYear()`), L401 (`purgeExpiredDenied()`), L457 (`destroy()`) |
| **Backup Restore Field Whitelist** | `app/Http/Controllers/BookingController.php` | L31 (`ALLOWED_RESTORE_FIELDS`) |
| **Fake PDF & Receipt Binary Verification** | `app/Http/Controllers/Concerns/HandlesBookingPayloads.php` & `resources/js/controllers/booking-controller.js` | L30 (`decodePdfDataUrl`), L79 (`decodeReceiptImageDataUrl`) & L650 (`hasPdfMagicBytes`) |
| **Server-Side Rate Limiting & `emailToken`** | `app/Http/Controllers/RateLimitController.php` | L32 (`check()`, `Cache::lock()`, `emailToken` minting) |
| **Email Anti-Replay & Header Stripping** | `app/Http/Controllers/EmailController.php` | L27 (`send()`, `Cache::pull()`, 60s `Cache::add()`), L211 (`cleanHeaderString()`) |
| **XSS & URL Sanitization** | `resources/js/core/utils.js` | L16–37 (`escapeHtml()`, `sanitizeUrl()`) |
| **30-Min Idle Auto-Logout** | `resources/js/core/idle-timeout.js` | L14–16 (Constants), L76 (`triggerIdleLogout()`) |
| **Dashboard Approval Conflict Modal** | `resources/js/controllers/dashboard-controller.js` & `resources/js/models/booking-model.js` | L809 (`window.approveBooking()`) & L337 (`getApprovedConflictsLive()`) |
| **Official PDFs & Integrity Report Hash** | `resources/js/services/pdf-service.js` | L162 (`buildStandardBookingPdf()`), L1082 (`computeReportVerificationCode()`), L1108 (`buildReportPdf()`) |
| **Excel Report Export (Admin)** | `resources/js/vue-apps/reports-app.js` | L624 (`exportToExcel()` SheetJS XLSX) |
| **Requester Portal, Embedded Calendar & Smart Navbar** | `resources/js/controllers/portal-controller.js` & `resources/js/core/navbar.js` | `activateTab()` (`updateSize()` on Calendar), `initPortalCalendar()`, `syncPortalNavButton()` |
| **Express Repeat-Booking & Offline PSGC Address** | `resources/js/controllers/booking-controller.js` & `resources/js/services/address-service.js` | `updateExpressSavedProfileState()`, `syncMissingRequesterProfile()`, `applySavedAddress()` |
| **Production Build & Obfuscation** | `scripts/build-prod.js` | L21–156 (`JS_BUNDLES`, `CSS_BUNDLES` — 10 bundles), `buildJsBundle()` |

---

## Extra 1: Database Design (14 Domain Tables + 5 Laravel Infrastructure Tables)

> [!important] Why 14 Domain Tables (3NF) Instead of 1 Flat `bookings` Table?
> Two reasons panelists love:
> 1. **Third Normal Form (3NF) & Referential Integrity:** Repeating vehicle/equipment lists live in normalized pivot tables (`booking_vehicles`, `booking_equipments`), facility photos live in `facility_images`, and requester-only profile attributes live in `requester_profiles` (1:1) instead of leaving dozens of NULL columns on Staff rows in `users`. All **16 foreign keys** enforce clean cascades/null-on-delete in InnoDB.
> 2. **PII Isolation & Private Binary Storage:** Full confidential records live in `bookings` (protected by Staff/owner endpoints), public calendars read a stripped JSON projection (`/api/public/schedule`), and heavy PDFs/receipts sit outside `public/` in `storage/app/private/`.

| # | Table | Stores | Foreign Keys / Relationships | Who Can Access |
| :-: | :--- | :--- | :--- | :--- |
| 1 | `users` | Staff (`admin`, `facility_incharge`) & Requester (`requester`) accounts | `created_by_user_id -> users(id)` | Own `/me` profile; **Admin** full CRUD |
| 2 | `requester_profiles` | Internal dept/employee ID & External agency/address defaults | `user_id -> users(id)` (`CASCADE`), `department_id -> departments(id)` | Owning **Requester** or **Admin** |
| 3 | `facilities` | Campus facilities (name, description, capacity, visibility, amenities JSON, status) | Parent of `facility_images` & `bookings` | **Public** read; **Admin** write |
| 4 | `facility_images` | High-res gallery image paths (lazy-loaded) | `facility_id -> facilities(id)` (`CASCADE`) | **Public** read; **Admin** write |
| 5 | `classrooms` | Individual classrooms (`Room 101`, `Room 102`, `Room 201`) | Referenced by `bookings.classroom_id` | **Public** read; **Admin** write |
| 6 | `vehicles` | Campus vehicles (`Toyota Grandia Van`, `KIA Utility Van`) | Referenced by `booking_vehicles.vehicle_id` | **Public** read; **Admin** write |
| 7 | `drivers` | Driver roster (name, phone, status) | Referenced by `bookings.assigned_driver_id` | **Staff** read; **Admin** write |
| 8 | `departments` | Departments, offices/schools, & CAPITAL-LETTER `head_name` | Referenced by `bookings` & `requester_profiles` | **Public** read; **Admin** write |
| 9 | `equipments` | Reservable equipment (`visibility`, `max_qty`, `status`) | Referenced by `booking_equipments.equipment_id` | **Public** read; **Admin** write |
| 10 | `bookings` | Full reservations (`reference_id`, `user_type`, status, dates/times, denial/archive metadata, LOI/receipt paths) | 6 FKs (`facilities`, `classrooms`, `departments`, `drivers`, `users` requester, `users` creator) | **Staff** full; **Requester** own rows only; **Public** stripped schedule only |
| 11 | `booking_vehicles` | M:N selected vehicles per booking | `booking_id -> bookings(id)` (`CASCADE`), `vehicle_id -> vehicles(id)` | Same as parent `bookings` |
| 12 | `booking_equipments` | M:N selected equipment + quantity per booking | `booking_id -> bookings(id)` (`CASCADE`), `equipment_id -> equipments(id)` | Same as parent `bookings` |
| 13 | `activity_logs` | Append-only audit log (server-stamped actor, action, category, target, `month_key`) | `actor_user_id -> users(id)` | **Admin** read & monthly purge; **Staff** append |
| 14 | `settings` | 3 JSON keys: `bookingId` (`prefix`, `year`, `nextSequence`), `signatories`, `system` (`testingMode`) | `updated_by_user_id -> users(id)` | **Public** read; `signatories`: **Staff**; `bookingId`/`system`: **Admin** |
| — | *Laravel Infra (5)* | `migrations`, `sessions`, `cache`, `cache_locks`, `password_reset_tokens` | Managed internally by Laravel framework | Framework internal |

---

## Extra 2: Booking Status Lifecycle (Start to Finish)

```mermaid
flowchart LR
    AUTH["Requester Sign In / Register\n(#requesterAuthGate)"] --> INT["Internal Form\n(Pre-filled Profile)"]
    AUTH --> EXT["External Form\n(+ Letter of Intent PDF)"]

    INT --> P["Pending"]
    EXT --> PP["Pending Payment"]
    PP -->|"Uploads Receipt (Owner-Bound)\nvia Storage::disk('local')"| PUR["Payment Under Review"]

    P -->|"Staff Approve\n(DB::transaction Conflict Check Clear)"| APP["Approved\n(Emails Official PDF +\nUpdates Public Calendar)"]
    PUR -->|"Staff Approve\n(DB::transaction Conflict Check Clear)"| APP

    SB["Staff + Special Booking\n(Walk-in / VIP,\nStill Conflict-Checked)"] --> APP

    P -->|"Staff Deny\n(Reason Required)"| REJ["Rejected / Denied\n(Emails Reason +\nStarts 30-Day Clock)"]
    PUR -->|"Staff Deny\n(Reason Required)"| REJ

    APP -->|"Past Year:\nAdmin Yearly Archive"| ARC["Archived\n(Non-destructive,\nRestorable Anytime)"]
    REJ -->|"Archived + Admin Delete\nOR 30-Day Auto-Purge"| DEL["Permanently Deleted\n(+ Private Files Purged)"]
```

> [!important] Key Business Rules to Remember
> - **Requester Auth Required:** Only signed-in Requesters (`requester` guard) can submit Internal/External forms or upload receipts, and every booking is linked via `bookings.requester_user_id` so they can track it live in **My Bookings**.
> - **Special Booking** (created by Admin/FIC in Dashboard) bypasses the 3-day notice & working-hours rule and **auto-approves**, BUT it is **still hard-blocked (`HTTP 409`)** if it overlaps an existing Approved booking!
> - **Approved/Pending bookings can NEVER be permanently deleted** — past years move safely to **Archived** (restorable anytime). Only **`Rejected` (Denied)** bookings can be permanently deleted (after moving to Archived, or automatically **30 days after `denied_at`**).

---

## Extra 3: Role Permissions (Admin vs Facility-In-Charge vs Requester)

| Feature / Module | True Admin (`admin`) | Facility-In-Charge (`facility_incharge`) | Requester (`requester`) |
| :--- | :---: | :---: | :---: |
| Submit Internal / External Bookings & Upload Own Receipts | Via `+ Special Booking` | Via `+ Special Booking` | Yes (`/booking` Express Mode) |
| Track Own Reservations, Embedded Calendar & Profile (`/portal`) | All Bookings | All Bookings | Own Bookings & Profile (`/portal`) |
| View, Approve, Deny Reservations & Assign Drivers | Yes | Yes | **No (`401`/`403`)** |
| View `Conflicts` Tab & `Archived` Tab (view-only for FIC) | Yes | Yes (View Archived only) | **No** |
| Edit **PDF Signatories** & FIC Reply-To Email | Yes | Yes | **No** |
| Export **Print-Only Integrity PDF Reports** | Yes | Yes | **No** |
| Export **Excel (`.xlsx`) Reports** | Yes | **No (UI-restricted)** | **No** |
| Manage Facilities, Classrooms, Vehicles, Drivers, Departments, Equipment | Yes | **No (`403`)** | **No** |
| Configure / Reset Booking ID Counter (`SIC-2026-XXX`) | Yes | **No (`403`)** | **No** |
| Manage **Staff & Requester Accounts** + Direct Password Reset | Yes | **No (`403`)** | Own Profile Only |
| View & Purge Immutable **Activity Logs** | Yes | **No (`403`)** | **No** |
| Backup (Excel/JSON), Restore JSON, Yearly Archive, Delete Denied | Yes (with Password Re-Auth) | **No (`403`)** | **No** |
| Toggle **Testing / Backdate Mode** (`settings/system`) | Yes | **No (`403`)** | **No** |

---

## Extra 4: Special Features Panelists Notice Live

1. **Dedicated Requester Portal (`/portal`) & Express Repeat-Booking Mode (`/booking`):**
   - Smart navbar **`Login` → `My Portal`** button across all public pages powered by the isolated `requester` session guard (coexists live with an Admin/FIC `web` session in another tab!).
   - `/portal` includes **5 live KPI counters**, **My Reservations** (Upload Receipt deep-link, Download Official PDF, Book Again), an **embedded FullCalendar 6 Live Calendar** (`All Campus Availability` vs `My Bookings Only`), and **Profile & Password** editor.
   - Repeat requesters on `/booking` see a collapsed **"Using Your Saved Profile"** Express card so they skip re-typing personal info and jump straight to Facility, Date & Time, Purpose, and Equipment.
2. **Side-by-Side `Conflicts` Tab (First-Come, First-Served) + Pessimistic DB Locks:**
   - Dashboard groups `Pending ↔ Pending` and `Pending ↔ Approved` overlaps side-by-side (`#1 First Submitted` vs `#2 Later Request`).
   - Backend `ConflictDetectionService` uses `lockForUpdate()` inside `DB::transaction()` so concurrent approvals can never double-book a facility, classroom, vehicle, or driver.
3. **Tamper-Evident Integrity PDF Reports (`reports-app.js` + `pdf-service.js`):**
   - Print-only locked PDF (`userPermissions: ['print']`) with random owner password, generator metadata, and a **12-character SHA-256 verification code** logged in `activity_logs` (`REPORT_EXPORT`).
4. **Philippine Cascading Address (`address-service.js`):**
   - Live Region → Province → City/Municipality → Barangay from PSGC GitLab API, with automatic `enableManualAddress()` fallback if offline.
5. **Testing / Backdate Mode (`settings/system.testingMode`):**
   - Controlled ONLY by True Admin in Data Management. When **OFF**, `StoreBookingRequest` enforces **3-day advance notice**, **no past dates**, and **8:00 AM – 5:00 PM `Asia/Manila`** working hours directly on the server. When **ON**, panelists can test bookings at any hour.
6. **Production Build Pipeline (`npm run build` / `scripts/build-prod.js`):**
   - Compiles `resources/js/` and `resources/css/` into 5 obfuscated JS + 5 minified CSS bundles inside `public/dist/` with **zero `.map` files**. Whenever you edit `resources/js/` or `resources/css/`, run `npm run build`!

---

## Extra 5: Complete File-by-File Dictionary (Every File in 1 Line)

If a panelist points at ANY file in VS Code, check here:

### Root, Config & Database Files
- `.htaccess` — Apache root rewrite into `public/`, security headers, and `403` blocking of internal directories & sensitive files.
- `.env` / `.env.example` / `.env.production.example` — Environment configs (local XAMPP MySQL & Hostinger production template).
- `routes/web.php` — All 5 Blade page routes (`/`, `/portal`, `/booking`, `/admin`, `/dashboard`) + public, `requester.active`, `staff.active`, and `staff.admin` API endpoints.
- `config/auth.php` — Configures dual session guards (`web` for staff, `requester` for requesters).
- `bootstrap/app.php` — Registers `staff.active`, `staff.admin`, and `requester.active` middleware aliases.
- `database/migrations/*` — 6 migrations building all 19 InnoDB tables (`14` domain + `5` Laravel infra) & 16 foreign keys.
- `database/seeders/SicDefaultDataSeeder.php` — Idempotently seeds default Admin, FIC, Internal/External Requesters, catalogs & settings.
- `database/sic_bookingsystem_hostinger.sql` — Ready-to-import Hostinger phpMyAdmin SQL schema + seeded dataset.
- `scripts/build-prod.js` & `package.json` — Node.js Terser + `javascript-obfuscator` + CleanCSS pipeline compiling into `public/dist/`.
- `phpunit.xml` & `tests/Feature/*` — Automated PHPUnit verification suite running against SQLite `:memory:`.

### Laravel Backend (`app/`)
- `app/Support/GuardSessionAuthorizer.php` — Dual-guard session resolution, active-role check, and isolated guard revocation.
- `app/Support/SubdirectoryRequestNormalizer.php` — Fixes `SCRIPT_NAME` / `PHP_SELF` when served under `/bookingsystem` in Apache.
- `app/Http/Middleware/EnsureActiveRequester.php` / `EnsureActiveStaff.php` / `EnsureTrueAdmin.php` — Server-side RBAC route guards.
- `app/Http/Requests/StoreBookingRequest.php` & `UpdateBookingStatusRequest.php` — FormRequest validation, `testingMode` rules, & `%PDF-` LOI decoding.
- `app/Http/Controllers/Concerns/HandlesBookingPayloads.php` & `HandlesAccountInputs.php` — Transactional ID allocation, conflict re-check, LOI/receipt validation, backup whitelisting, name/password normalization.
- `app/Http/Controllers/AuthController.php` & `RequesterAuthController.php` — Staff (`web`) and Requester (`requester`) login, registration, logout, profile updates, and password re-auth.
- `app/Http/Controllers/PublicBookingController.php` — PII-free `/api/public/schedule`, requester booking creation, `My Bookings`, and owner-bound receipt lookup/upload.
- `app/Http/Controllers/BookingController.php` — Staff bookings list, approve/deny, `+ Special Booking`, archive/yearly archive/restore, 30-day denied purge, JSON backup restore, and private LOI/receipt streaming.
- `app/Http/Controllers/UserController.php` — Admin CRUD for Staff & Requester accounts + direct password resets.
- `app/Http/Controllers/FacilityController.php` / `ClassroomController.php` / `VehicleController.php` / `DriverController.php` / `DepartmentController.php` / `EquipmentController.php` — Dynamic campus catalog CRUD controllers.
- `app/Http/Controllers/MediaController.php` — Symlink-free `/media/facilities/{filename}` image streamer.
- `app/Http/Controllers/RateLimitController.php` & `EmailController.php` — Per-email/IP rate limiter (`Cache::lock()`), `emailToken` mint/consume, 60s replay lock, and `ReservationNotificationMail` SMTP dispatch.
- `app/Http/Controllers/SettingController.php` & `ActivityLogController.php` — Settings (`bookingId`, `signatories`, `system`) and append-only monthly audit logs.
- `app/Services/ConflictDetectionService.php` — Overlap engine across normalized facility aliases, exact classrooms, vehicles, and drivers.
- `app/Models/*` — 14 Eloquent models (`User`, `RequesterProfile`, `Booking`, `BookingVehicle`, `BookingEquipment`, `Facility`, `FacilityImage`, `Classroom`, `Vehicle`, `Driver`, `Department`, `Equipment`, `ActivityLog`, `Setting`).

### Blade Templates & Compiled Assets (`resources/views/`, `resources/css/`, `public/dist/`)
- `resources/views/home.blade.php`, `portal.blade.php`, `booking.blade.php`, `admin.blade.php`, `dashboard.blade.php` — The 5 Blade pages with CSRF meta tags, `app-base-url`, CSP policies, and `public/dist/` includes.
- `resources/views/emails/reservation-notification.blade.php` — Responsive HTML email template rendered by `ReservationNotificationMail`.
- `resources/css/*.css` — Modular stylesheets (`core`, `layout`, `components`, `landing`, `booking`, `portal`, `admin`, `responsive`).
- `public/dist/*.min.{js,css}` — Obfuscated JS & minified CSS production bundles (`home`, `portal`, `booking`, `admin`, `dashboard`).

### Frontend Core, Models, Services, Views & Controllers (`resources/js/`)
- `core/api-client.js` — CSRF-protected `fetch()`, automatic `419` refresh, subdirectory URL builder, and `ApiClient.poll()` / `invalidate()` hub.
- `core/utils.js` — `escapeHtml()`, `sanitizeUrl()`, `compressImage()`, date/time formatters, `orNA()`.
- `core/session.js`, `idle-timeout.js`, `logger.js`, `navbar.js`, `protect.js` — Staff memory role helper, 30-min idle auto-logout, localhost-only logger, mobile nav + smart `#navPortalBtn` (`Login` / `My Portal`), and live-domain client deterrent.
- `models/requester-auth-model.js` — Requester auth (`login`, `register`, `logout`, `me`, `getMyBookings`, `listenSession`).
- `models/booking-model.js`, `auth-model.js`, `user-model.js`, `activity-log-model.js`, `facility-model.js`, `classroom-model.js`, `vehicle-model.js`, `driver-model.js`, `department-model.js`, `equipment-model.js`, `settings-model.js` — API-backed MVC models.
- `services/pdf-service.js`, `email-service.js`, `rate-limit-service.js`, `address-service.js`, `notification-service.js` — PDF generator, email trigger, rate limit coordinator, PSGC address cascade, and dashboard notification bell.
- `views/*` & `vue-apps/*` — Pure DOM renderers (`ui-view`, `calendar-view`, `booking-form-view`, `dashboard-view`, `admin-crud-view`) and Vue 3 apps (`login-app`, `facilities-app`, `reports-app`).
- `controllers/*` — Event coordinators (`calendar-controller`, `portal-controller`, `booking-controller`, `dashboard-controller`, `special-booking-controller`, `facility-controller`, `vehicle-controller`, `department-controller`, `equipment-controller`, `settings-controller`, `account-controller`, `activity-log-controller`, `data-management-controller`).

---

## Extra 6: Top 17 Panelist Q&A Flashcards

*(Tap each question in Obsidian to reveal the answer!)*

> [!question]- Q1: Why PHP Laravel 11 + MySQL instead of Firebase?
> San Isidro College's domain runs PHP and MySQL, and panelists recommended a traditional relational stack so the school owns its database directly with zero third-party BaaS lock-in. Migrating to **Laravel 11 + 14-table 3NF MySQL (`InnoDB`)** gives us strict foreign-key integrity, dual-guard database sessions, pessimistic row locking (`lockForUpdate()`), private local file storage, and native SMTP mail—all deployable on standard XAMPP or Hostinger shared hosting.

> [!question]- Q2: How did you migrate cleanly without rewriting the whole UI?
> Because our frontend already followed **strict MVC**: **only `resources/js/models/`** handled data transport! We kept our Views, Controllers, PDF generator, FullCalendar, and Vue 3 apps intact, replaced the model transport with a centralized `ApiClient` (`resources/js/core/api-client.js`), and built the Laravel 11 REST API + 3NF MySQL schema underneath it.

> [!question]- Q3: What stops a hacker from using DevTools to bypass JS validation or become Admin?
> Frontend checks are only for UX. Every security boundary is enforced server-side in Laravel:
> 1. `EnsureActiveStaff`, `EnsureTrueAdmin`, and `EnsureActiveRequester` middleware verify the user's fresh MySQL role & `Active` status on every API call.
> 2. `StoreBookingRequest` enforces field rules, `%PDF-` bytes, working hours, and 3-day advance notice when `testingMode = false`.
> 3. CSRF tokens protect every write request, and `UserController` prevents role escalation, self-deactivation, and removing the last active Admin.

> [!question]- Q4: How do you protect personal data (Data Privacy Act) if the calendar is public?
> Public pages only call `GET /api/public/schedule`, which returns non-archived, non-rejected schedule slots (`facility`, `classroom`, `vehicle`, `userType`, `status`, dates, times) with **zero PII**. Full booking records and `My Bookings` require authenticated Staff or the matching `requester_user_id`, and uploaded PDFs/receipts sit in `storage/app/private/` outside `public/`.

> [!question]- Q5: What if two users book or two staff approve the exact same room at the exact same second?
> Inside `DB::transaction()`, Laravel acquires a pessimistic MySQL row lock (`lockForUpdate()`) on `settings['bookingId']` before incrementing `SIC-2026-001`, and `ConflictDetectionService::findConflicts(..., ['Approved'], lockForUpdate: true)` re-checks overlapping facilities, exact classrooms, vehicles, and drivers—returning `HTTP 409 Conflict` if another request committed first.

> [!question]- Q6: How do you stop someone from spamming 50 fake bookings or replaying emails in Burp Suite?
> `POST /api/rate-limit` uses `Cache::lock()` to enforce **3 submissions / 5 min per email** and **5 / 5 min per IP** (`HTTP 429`), minting a single-use 64-hex-char `emailToken`. `POST /api/send-email` burns that token via `Cache::pull()`, enforces a 60-second SHA-256 replay lock (`Cache::add()`), strips `\r\n\0` headers, and registration/receipt endpoints also apply Laravel `throttle` middleware.

> [!question]- Q7: What if someone renames a malicious `.exe` or `.html` to `letter.pdf` and uploads it?
> Both client and server check raw binary signatures: `hasPdfMagicBytes()` in `booking-controller.js` and `HandlesBookingPayloads::decodePdfDataUrl()` verify the `data:application/pdf;base64,` prefix, enforce size caps (`<= 5 MB` in both client UI and server validation), and check the binary `%PDF-` header bytes. Receipt images must also pass PHP's `getimagesizefromstring()` MIME-to-binary check, and files are stored outside `public/`.

> [!question]- Q8: How do you prevent XSS (`<script>` injection) and SQL Injection?
> Eloquent ORM and Laravel Query Builder use parameterized prepared statements everywhere to prevent SQL injection. On the frontend, Blade templates auto-escape output and every dynamic string passes through `Utils.escapeHtml()` / `Utils.sanitizeUrl()` (blocking `javascript:` URIs), backed by CSP `<meta>` tags and `.htaccess` security headers (`nosniff`, `SAMEORIGIN`).

> [!question]- Q9: Why have Admin, Facility-In-Charge, AND Requester accounts?
> **Principle of Least Privilege.** Requesters sign in on the isolated `requester` guard to submit forms, track `My Bookings`, and upload receipts only for their own bookings. The **Facility-In-Charge** runs daily operations (approve/deny, assign drivers, `+ Special Booking`, PDF signatories, print-only Integrity PDF reports). Only the **True Administrator** manages catalogs, Booking IDs, Staff & Requester accounts, audit logs, backups, yearly archiving, Denied deletions, and `testingMode`.

> [!question]- Q10: Why can't staff permanently delete Approved bookings?
> To protect institutional audit trails. Past years move out of active queues via non-destructive **Yearly Archiving** (`archive_year < currentYear`, restorable anytime). `BookingController::destroy()` strictly restricts permanent deletion to **`Rejected` (Denied)** bookings already moved to `archived = true` (plus automatic **30-day post-denial purge** via `purgeExpiredDenied()`).

> [!question]- Q11: How can a Requester and a Staff member both log in during live testing without logging each other out?
> Thanks to **Laravel Dual-Guard Authentication** (`config/auth.php`): Staff authenticate on the `web` guard while Requesters authenticate on the `requester` guard. `GuardSessionAuthorizer` keeps their session keys independent and calls `session()->migrate(true)` when only one guard logs out or is revoked—so both can coexist live in the same browser!

> [!question]- Q12: What happens if the PSGC address API goes down?
> `address-service.js` gracefully runs `enableManualAddress()` so External requesters can type Region, Province, City, and Barangay manually without ever being blocked from submitting a reservation.

> [!question]- Q13: How do you ensure `public/storage` symlinks or subdirectory URLs don't break on Hostinger/XAMPP?
> Two deliberate fixes: (1) `MediaController` streams facility photos directly via `GET /media/facilities/{filename}` from `storage/app/public/facilities/`, so shared hosts that block `php artisan storage:link` work out of the box; (2) `SubdirectoryRequestNormalizer` + `<meta name="app-base-url">` + root `.htaccess` keep all routes and API calls working seamlessly under both root domains (`https://sicreservations.com/`) and subdirectories (`http://localhost/bookingsystem/`).

> [!question]- Q14: What are your system's current limitations & future recommendations?
> 1. **Online Payment Gateway:** External requesters currently pay at the SIC Business Office and upload a receipt photo; future releases can integrate GCash/PayMaya webhooks (e.g., PayMongo) for automated payment reconciliation.
> 2. **SMS / Push Alerts:** Notifications currently use SMTP email + dashboard chime/desktop alerts; adding an SMS gateway (e.g., Semaphore PH) would assist external requesters without constant email access.
> 3. **Real-Time WebSockets:** Current live sync uses lightweight `ApiClient.poll()` (`5s`–`15s`) for shared-hosting compatibility; on a VPS, Laravel Reverb can replace polling with WebSockets without changing any UI logic.

> [!question]- Q15: If I ask you to edit a feature right now, what do you edit and what must you run?
> We never edit `public/dist/*.min.js` directly! For backend logic or Blade layouts, edit `app/`, `routes/web.php`, or `resources/views/*.blade.php` (instant on PHP/XAMPP; re-cache on prod). For frontend JS/CSS in `resources/js/` or `resources/css/`, edit the source module, run **`npm run build`** (`scripts/build-prod.js`) to regenerate `public/dist/`, and hard-refresh (`Ctrl + Shift + R`).

> [!question]- Q16: How do you deploy this directly into Hostinger or San Isidro College's Laravel domain?
> 1. Upload the project (with pre-compiled `public/dist/`) and run `composer install --no-dev --optimize-autoloader`.
> 2. Import **`database/sic_bookingsystem_hostinger.sql`** via Hostinger phpMyAdmin (creates all 19 InnoDB tables, 16 FKs, and seeded SIC defaults with zero `DEFINER` errors).
> 3. Copy `.env.production.example` → `.env`, fill Hostinger `DB_*` & `MAIL_*` (`smtp.hostinger.com`) credentials, run `php artisan key:generate --force` and `php artisan config:cache`.

> [!question]- Bonus — Q17: Did you use AI tools to build this?
> *"Yes, we used AI coding assistance as a development productivity copilot alongside our own design, testing, and iteration. We defined SIC's actual reservation policies, normalized the 14-table 3NF MySQL schema, verified dual-guard session isolation and signed email verification, ran PHPUnit feature suites (`59+` tests) and live XAMPP MySQL smoke tests, and reviewed every security control ourselves."*

---

## Extra 7: Defense Day Checklist, Live Demo Edit & Rescue Plan

### Quick Live Demo Trick: Changing the Idle Timeout to 30 Seconds
If a panelist asks to see the 30-minute auto-logout happen live in **30 seconds**:
1. Open **`resources/js/core/idle-timeout.js`** (lines **14–16**):
   ```js
   const IDLE_LIMIT_MS      = 30 * 1000; // 30 seconds (for demo)
   const WARNING_BEFORE_MS  = 10 * 1000; // Warn with 10s left (at 20s)
   const CHECK_INTERVAL_MS  = 1000;      // Check every 1 second
   ```
2. Run **`npm run build`** in the terminal (so `public/dist/dashboard.min.js` updates!).
3. Hard-refresh the browser (**`Ctrl + Shift + R`**) and don't move the mouse for 20s → warning modal pops up counting down `0:10` → auto-logs out at `0:00` to `admin.html?reason=idle`.
4. **After the demo:** Change those 3 lines back to `30 * 60 * 1000`, `2 * 60 * 1000`, and `5000`, then run `npm run build` again!

### 5-Minute Pre-Defense Setup
- [ ] **Start XAMPP Apache & MySQL** and confirm `sic_bookingsystem` is cleanly seeded (`C:\xampp\php\php.exe artisan migrate:fresh --seed` if resetting demo data).
- [ ] **Check Testing / Backdate Mode** (Log in as True Admin → Data Management):
  - Turn **ON** if your defense is outside 8 AM–5 PM PHT or you want to demo booking a date < 3 days from today.
  - Turn **OFF** if panelists specifically ask to test the 3-day advance lock & 8 AM–5 PM PHT server guard!
- [ ] **Have Seeded Test Accounts Ready:**
  - **True Admin:** `admin@sic.edu.ph` / `Admin@1234` (`/admin`)
  - **Facility-In-Charge:** `fic@sic.edu.ph` / `Fic@1234` (`/admin`, open in Incognito or second browser profile to demo live role separation & mid-session revocation!)
  - **Internal / External Requesters:** `requester.internal@sic.edu.ph` / `Requester@1234` & `requester.external@example.com` / `Requester@1234` (`/portal` & `/booking`)
- [ ] **Hard Refresh (`Ctrl + Shift + R`)** so the browser loads the latest `public/dist/*.min.*` bundles.
- [ ] **Open VS Code ready** with `routes/web.php`, `app/Services/ConflictDetectionService.php`, `app/Http/Controllers/Concerns/HandlesBookingPayloads.php`, `app/Http/Controllers/BookingController.php`, and `resources/js/controllers/dashboard-controller.js` pinned in tabs.

### The 3-Step Blank-Out Rescue Plan
> [!warning] Never Say "I Don't Know, AI Made It." Do This Instead:
> 1. **Buy 3 seconds calmly:** *"Let me open the exact module so I give you the accurate implementation."*
> 2. **Pick the right folder using Laravel + MVC:** Auth guards/RBAC? `routes/web.php` or `app/Http/Middleware/`. Validation? `app/Http/Requests/`. Transactions/conflicts? `app/Services/` or `app/Http/Controllers/`. Frontend UI? `resources/js/controllers/` or `models/`.
> 3. **Press `Ctrl + F` in VS Code** for the keyword (`conflict`, `lockForUpdate`, `archive`, `requester`, `magic`, `rate`) and walk through the function cleanly. Panelists respect calm code navigation way more than memorized trivia!
