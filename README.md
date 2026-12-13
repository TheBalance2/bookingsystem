# San Isidro College — Digital Reservation System

A full-stack **PHP Laravel 11 + MySQL** web reservation system for booking campus facilities, classrooms, equipment, and school vehicles at **San Isidro College (Malaybalay City, Bukidnon)**. It features authenticated Internal and External requester accounts, dual-guard staff/requester session isolation, real-time availability calendars, server-enforced conflict detection, official PDF reservation forms, payment receipt verification, and a role-separated administrative management portal.

---

## Technology Stack & Frameworks

| Layer | Technology / Framework | Purpose |
| :--- | :--- | :--- |
| **Backend Framework** | **PHP 8.2+ & Laravel 11** (`laravel/framework ^11.31`) | Server-side REST API, Blade view rendering, FormRequest validation, CSRF protection, rate limiting, and Eloquent ORM |
| **Relational Database** | **MySQL / MariaDB (`InnoDB`, `utf8mb4_unicode_ci`)** | Normalized **14-table 3NF** domain schema + **5 Laravel infrastructure tables** (`sessions`, `cache`, `cache_locks`, `migrations`, `password_reset_tokens`) with pessimistic `lockForUpdate()` transactions |
| **Authentication & RBAC** | **Dual-Guard Session Auth** (`web` + `requester`) | Isolated database-backed sessions (`EnsureActiveStaff`, `EnsureTrueAdmin`, `EnsureActiveRequester`, `GuardSessionAuthorizer`) separating Administrator, Facility-In-Charge, and Requester roles |
| **Frontend Architecture** | **Modular MVC JS + Vue.js 3** (`3.5.13` CDN build) | Clean separation of `ApiClient`/Polling **Models**, DOM **Views**, business **Services**, **Controllers**, and reactive **Vue 3 Apps** (`login-app.js`, `facilities-app.js`, `reports-app.js`) |
| **CSS Layout Framework** | **Bootstrap 5** (`5.3.3` Grid & Utilities) + **Custom CSS Design System** | Responsive 12-column grid paired with Navy & Gold brand tokens (`resources/css/core.css`) |
| **Asset Build Pipeline** | **Node.js (`scripts/build-prod.js`)** — Terser, `javascript-obfuscator`, CleanCSS | Compiles `resources/js/` and `resources/css/` into 5 IIFE-wrapped JS bundles and 5 CSS bundles inside `public/dist/` with zero source maps |
| **Email & Storage** | **Laravel Mail (SMTP)** + **Private Local Disk (`storage/app/private/`)** | Transactional HTML/plain-text reservation emails with PDF attachments (`ReservationNotificationMail`), private LOI/receipt storage, and symlink-free public media streaming (`MediaController`) |
| **Supporting Libraries** | **FullCalendar 6.1.10**, **jsPDF 2.5.1** (+ AutoTable 3.8.4), **SheetJS (XLSX 0.20.3)**, **PSGC GitLab API** | Public availability calendar, downloadable Internal/External RFUFVE PDFs, tamper-evident Integrity PDF/Excel reports, and Philippine cascading address dropdowns |

---

## System Architecture (Laravel 11 + Dual-Guard MVC)

```text
┌────────────────────────────────────────────────────────────────────────────┐
│             5 Blade Pages + Bootstrap 5 Grid (resources/views/)            │
│   (home.blade.php, portal.blade.php, booking.blade.php, admin, dashboard)  │
└───────────────┬────────────────────────────────────────────┬───────────────┘
                │                                            │
                ▼                                            ▼
┌───────────────────────────────────┐        ┌───────────────────────────────┐
│        Vue.js 3 Apps              │        │   MVC Views (resources/js/)   │
│   (resources/js/vue-apps/*.js)    │        │  DOM rendering & UI templates │
│  • login-app.js (admin)           │        └───────────────▲───────────────┘
│  • facilities-app.js (home)       │                        │
│  • reports-app.js (dashboard)     │        ┌───────────────┴───────────────┐
└───────────────┬───────────────────┘        │        MVC Controllers        │
                │                            │ (resources/js/controllers/)   │
                │                            └───────┬───────────────┬───────┘
                │                                    │               │
                │                            ┌───────▼───────┐       │
                │                            │ MVC Services  │       │
                │                            │ PDF, Email,   │       │
                │                            │ PSGC, Notifs  │       │
                │                            └───────────────┘       │
                └──────────────────────┬─────────────────────────────┘
                                       ▼
                     ┌───────────────────────────────────┐
                     │ MVC Models (resources/js/models/) │
                     │  + Core ApiClient / Polling Hub   │
                     └─────────────────┬─────────────────┘
                                       │ HTTPS / CSRF-Protected JSON REST API
                                       ▼
┌────────────────────────────────────────────────────────────────────────────┐
│            Laravel 11 Backend (routes/web.php, app/Http/, app/Services/)   │
│  • Dual Guards: `web` (Admin / FIC) & `requester` (Internal / External)    │
│  • Middleware: staff.active, staff.admin, requester.active                 │
│  • ConflictDetectionService + DB::transaction() + lockForUpdate()          │
└─────────────────┬──────────────────────────────────┬───────────────────────┘
                  │                                  │
                  ▼                                  ▼
┌───────────────────────────────────┐  ┌─────────────────────────────────────┐
│   MySQL / MariaDB (`InnoDB` 3NF)  │  │ Private Storage & Laravel Mail SMTP │
│  14 Domain + 5 Infra Tables       │  │ storage/app/private/ + SMTP Mailer  │
└───────────────────────────────────┘  └─────────────────────────────────────┘
```

### Architectural Rules
1. **Frontend Models (`resources/js/models/`)** communicate with the backend **only** via `ApiClient` (`resources/js/core/api-client.js`), keeping CSRF tokens (`X-CSRF-TOKEN` + automatic `419` refresh) and polling centralized.
2. **Frontend Views (`resources/js/views/`)** and **Vue Apps (`resources/js/vue-apps/`)** handle UI rendering only and never issue direct `fetch()` mutations.
3. **Backend Authorization & Integrity** live strictly in **Laravel Middleware, FormRequests, and Controllers** (`EnsureActiveStaff`, `EnsureTrueAdmin`, `EnsureActiveRequester`, `StoreBookingRequest`, `ConflictDetectionService`, `HandlesBookingPayloads`) — never trusting client-side checks alone.
4. **Build Artifact Rule:** Never edit `public/dist/*.min.*` directly; modify `resources/js/` or `resources/css/` and rebuild via `npm run build`.

---

## Project Folder Structure

```text
bookingsystem/
├── .htaccess                               # Apache root rewrite into public/ + 403 block on internal dirs/files + security headers
├── .env.example                            # Local XAMPP / dev environment template
├── .env.production.example                 # Hostinger / SIC production Laravel environment template
├── artisan                                 # Laravel CLI entry point
├── composer.json                           # PHP 8.2+ & Laravel 11 dependencies
├── package.json                            # Node.js bundle scripts (`npm run build`, `npm run build:dev`)
├── phpunit.xml                             # Isolated SQLite `:memory:` test suite configuration
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Concerns/
│   │   │   │   ├── HandlesAccountInputs.php        # Shared name/password/profile input normalization
│   │   │   │   └── HandlesBookingPayloads.php      # Transactional ID allocation, LOI/receipt validation, backup sanitize
│   │   │   ├── ActivityLogController.php           # Monthly audit log fetch, append, and admin monthly purge
│   │   │   ├── AuthController.php                  # Staff (`web` guard) login, logout, me, password re-auth
│   │   │   ├── BookingController.php               # Staff bookings list, approve/deny, special booking, archive/purge/restore
│   │   │   ├── ClassroomController.php             # Classrooms CRUD
│   │   │   ├── DepartmentController.php            # Departments & Office Heads CRUD
│   │   │   ├── DriverController.php                # Drivers roster CRUD
│   │   │   ├── EmailController.php                 # Guarded `/api/send-email` with token verification, PDF decode, replay lock
│   │   │   ├── EquipmentController.php             # Reservable equipment CRUD
│   │   │   ├── FacilityController.php              # Facilities & gallery photo upload/delete CRUD
│   │   │   ├── MediaController.php                 # Symlink-free `/media/facilities/{filename}` streamer
│   │   │   ├── PageController.php                  # Renders `home`, `portal`, `booking`, `admin`, `dashboard` Blade views
│   │   │   ├── PublicBookingController.php         # PII-free `/api/public/schedule`, requester create, My Bookings, receipt upload
│   │   │   ├── RateLimitController.php             # Per-email (3/5m) & per-IP (5/5m) limiter + single-use `emailToken`
│   │   │   ├── RequesterAuthController.php         # Requester (`requester` guard) register, email verify, resend, login, logout, me, profile
│   │   │   ├── SettingController.php               # `bookingId`, `signatories`, and `system` (`testingMode`) endpoints
│   │   │   ├── UserController.php                  # Admin management of Staff & Requester accounts + password resets
│   │   │   └── VehicleController.php               # Vehicles CRUD
│   │   ├── Middleware/
│   │   │   ├── EnsureActiveRequester.php           # Enforces active `requester` guard & live revocation
│   │   │   ├── EnsureActiveStaff.php               # Enforces active `web` staff guard (`admin` or `facility_incharge`)
│   │   │   └── EnsureTrueAdmin.php                 # Enforces `admin` role strictly on privileged endpoints
│   │   ├── Requests/
│   │   │   ├── StoreBookingRequest.php             # Public + Special booking validation, testingMode checks, %PDF- LOI check
│   │   │   └── UpdateBookingStatusRequest.php      # Approval/Denial/Driver assignment validation
│   │   └── Resources/                              # JSON API transformers (`BookingResource`, `RequesterResource`, `UserResource`)
│   ├── Mail/                                       # Laravel Mailables (`ReservationNotificationMail`, `RequesterVerificationMail`)
│   ├── Models/                                     # 14 Eloquent models (`User`, `RequesterProfile`, `Booking`, catalogs, etc.)
│   ├── Services/ConflictDetectionService.php       # Overlap engine across facility aliases, exact classroom, vehicles, drivers
│   └── Support/
│       ├── GuardSessionAuthorizer.php              # Dual-guard session resolution & isolated guard logout/revocation
│       └── SubdirectoryRequestNormalizer.php       # Normalizes SCRIPT_NAME/PHP_SELF when hosted in `/bookingsystem`
├── config/                                         # Laravel configuration (`auth.php` dual guards, `sic.php` seeder defaults)
├── database/
│   ├── migrations/                                 # 6 migrations creating all 19 InnoDB tables + 16 foreign keys
│   ├── seeders/SicDefaultDataSeeder.php            # Idempotent default Staff, Requester accounts, Catalogs & Settings
│   └── sic_bookingsystem_hostinger.sql             # Clean Hostinger phpMyAdmin-ready SQL schema + seeded data dump
├── public/
│   ├── .htaccess                                   # Laravel front-controller rewrite
│   ├── index.php                                   # Bootstraps `SubdirectoryRequestNormalizer` + Laravel kernel
│   ├── dist/                                       # Compiled production bundles (`home|portal|booking|admin|dashboard.min.{js,css}`)
│   └── images/                                     # Brand seal & campus hero photography
├── resources/
│   ├── views/                                      # Blade templates (`home`, `portal`, `booking`, `admin`, `dashboard`, `emails/*`)
│   ├── css/                                        # Modular CSS (`core`, `layout`, `components`, `landing`, `booking`, `portal`, `admin`, `responsive`)
│   └── js/                                         # Modular frontend MVC (`core/`, `models/`, `services/`, `views/`, `controllers/`, `vue-apps/`)
├── routes/web.php                                  # All Blade page routes + API endpoints grouped by middleware
├── scripts/build-prod.js                           # Node.js Terser + `javascript-obfuscator` + CleanCSS bundler
└── tests/Feature/                                  # PHPUnit automated verification suite
```

---

## Local Development Setup (XAMPP + MySQL)

1. **Start XAMPP Services:** Start **Apache** and **MySQL** in the XAMPP Control Panel (`127.0.0.1:3306`).
2. **Create Database:** Create database `sic_bookingsystem` with collation `utf8mb4_unicode_ci` (via phpMyAdmin or MySQL CLI).
3. **Configure `.env`:** Copy `.env.example` to `.env`, ensure `DB_CONNECTION=mysql`, `DB_DATABASE=sic_bookingsystem`, `DB_USERNAME=root`, `DB_PASSWORD=`, `SESSION_DRIVER=database`, `CACHE_STORE=database`, `APP_TIMEZONE=Asia/Manila`, and generate an app key:
   ```powershell
   C:\xampp\php\php.exe artisan key:generate
   ```
4. **Install Dependencies & Build Bundles (if modifying JS/CSS):**
   ```powershell
   composer install
   npm install
   npm run build
   ```
5. **Migrate & Seed:**
   ```powershell
   C:\xampp\php\php.exe artisan migrate:fresh --seed
   ```
6. **Access Locally:**
   - Via XAMPP Apache subdirectory: `http://localhost/bookingsystem/`
   - Or via Artisan server: `C:\xampp\php\php.exe artisan serve` → `http://127.0.0.1:8000/`

---

## Hostinger / SIC Laravel Domain Deployment

1. **Upload Project & Install PHP Dependencies:** Deploy the repository (including `public/dist/`) to Hostinger or SIC's Laravel server and run `composer install --no-dev --optimize-autoloader`.
2. **Configure Production `.env`:** Copy `.env.production.example` to `.env`, set `APP_URL`, database credentials (`DB_*`), optional `SIC_DEFAULT_*` initial account overrides, and Hostinger SMTP credentials (`MAIL_MAILER=smtp`, `MAIL_HOST=smtp.hostinger.com`, `MAIL_PORT=465`, `MAIL_USERNAME`, `MAIL_PASSWORD`), then run `php artisan key:generate --force`.
3. **Import or Seed Database BEFORE Caching Config:**
   - Open Hostinger **hPanel → Databases → phpMyAdmin**, select the provisioned database, and import `database/sic_bookingsystem_hostinger.sql` (contains all 19 `InnoDB` tables, 16 foreign keys, and seeded SIC defaults with zero `DEFINER` clauses).
   - *Alternative via SSH:* Run `php artisan migrate --force && php artisan db:seed --force` **before** running `php artisan config:cache` (or ensure `config/sic.php` is updated/cached with your `.env` values first, since `SicDefaultDataSeeder` reads `config('sic.*')`).
4. **Cache Config & Verify Writable Directories:** Ensure `storage/` and `bootstrap/cache/` are writable by PHP, then run `php artisan config:cache && php artisan view:cache` (note: `route:cache` requires moving closure routes in `routes/web.php`, such as `GET /api/csrf-token`, to a controller method before enabling route caching). Facility photos stream via `/media/facilities/{filename}` (`MediaController`), so `storage:link` is optional even on restricted shared hosts.
5. **Post-Deploy Production Hardening (Mandatory):**
   - **Rotate Seeded Passwords:** Sign in as Admin (`/admin` → `/dashboard`) and immediately rotate default passwords for `admin@sic.edu.ph`, `fic@sic.edu.ph`, and any seeded requester accounts.
   - **Disable Testing / Backdate Mode (`testingMode: false`):** Open **Dashboard → Data Management → System Security Controls** and switch **Testing / Backdate Mode OFF** (`Production Mode: ON`). Because `database/sic_bookingsystem_hostinger.sql` and `SicDefaultDataSeeder` initialize `testingMode: true` for initial setup/testing, toggling it OFF is required for live production so Laravel strictly enforces **8:00 AM–5:00 PM PHT** submission hours, **3-day advance notice**, **past-date rejection**, and **`@sic.edu.ph` / `@gmail.com` Internal email domain validation**.

---

## Default Seeded Accounts (`SicDefaultDataSeeder`)

| Role | Email | Default Password | Portal |
| :--- | :--- | :--- | :--- |
| **True Administrator (`admin`)** | `admin@sic.edu.ph` | `Admin@1234` | `/admin` → `/dashboard` |
| **Facility-In-Charge (`facility_incharge`)** | `fic@sic.edu.ph` | `Fic@1234` | `/admin` → `/dashboard` |
| **Internal Requester (`requester`)** | `requester.internal@sic.edu.ph` | `Requester@1234` | `/portal` & `/booking` |
| **External Requester (`requester`)** | `requester.external@example.com` | `Requester@1234` | `/portal` & `/booking` |

---

## Automated Tests & Verification

`phpunit.xml` runs against an isolated SQLite `:memory:` database so tests never alter your local XAMPP `sic_bookingsystem` data:

```powershell
C:\xampp\php\php.exe artisan test
```

---

## Debugging Guide (Symptom → File)

| Symptom / Area | Layer | Exact File(s) to Inspect |
| :--- | :--- | :--- |
| Requester sign-up, login, `/portal` dashboard/calendar/profile, or smart navbar button | **Backend Auth / Frontend** | `app/Http/Controllers/RequesterAuthController.php`, `resources/js/models/requester-auth-model.js`, `resources/js/controllers/portal-controller.js`, `resources/js/core/navbar.js` |
| Express Repeat-Booking Mode, saved PSGC address fallback, or `?tab=receipt&ref=` deep-links | **Frontend Controller / Service** | `resources/js/controllers/booking-controller.js`, `resources/js/services/address-service.js` |
| Booking submission validation, 3-day notice, working hours, or LOI `%PDF-` check | **Request / Controller** | `app/Http/Requests/StoreBookingRequest.php`, `resources/js/controllers/booking-controller.js` |
| Sequential ID (`SIC-2026-001`) allocation or transactional save | **Backend Concern / Model** | `app/Http/Controllers/Concerns/HandlesBookingPayloads.php`, `resources/js/models/booking-model.js` |
| Double-booking detection across facilities, rooms, vehicles, drivers | **Backend Service / Frontend** | `app/Services/ConflictDetectionService.php`, `resources/js/controllers/dashboard-controller.js` |
| Staff login, dual-guard coexistence, or mid-session revocation | **Middleware / Auth Support** | `app/Support/GuardSessionAuthorizer.php`, `app/Http/Controllers/AuthController.php`, `resources/js/models/auth-model.js` |
| Staff or Requester account management & direct password reset | **Backend / Frontend Controller** | `app/Http/Controllers/UserController.php`, `resources/js/controllers/account-controller.js` |
| Archive-before-delete, Yearly Archiving, 30-day Denied purge, JSON backup restore | **Backend / Frontend Controller** | `app/Http/Controllers/BookingController.php`, `resources/js/controllers/data-management-controller.js` |
| Downloaded RFUFVE PDF or Integrity Report verification hash | **Frontend Service / Vue** | `resources/js/services/pdf-service.js`, `resources/js/vue-apps/reports-app.js` |
| Email dispatch, single-use `emailToken`, or replay suppression | **Backend / Frontend Service** | `app/Http/Controllers/EmailController.php`, `app/Http/Controllers/RateLimitController.php`, `resources/js/services/email-service.js` |
| Subdirectory routing (`/bookingsystem/`) or Apache security blocks | **Support / Apache** | `.htaccess`, `app/Support/SubdirectoryRequestNormalizer.php`, `resources/js/core/api-client.js` |
