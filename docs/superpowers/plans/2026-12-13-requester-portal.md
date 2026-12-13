# Dedicated Requester Portal (`/portal`), Smart Navbar Login & Express Repeat Booking — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a smart navbar `Login` / `My Portal` button across public and requester pages, build a dedicated `/portal` Requester Portal (My Reservations with KPI strip, embedded Live Calendar, and Profile & Password editor), and upgrade `/booking` with Express Repeat-Booking Mode so signed-in requesters don't re-type saved personal details.

**Architecture:** Reuses the existing tested Laravel 11 `/api/requester/*`, `/api/public/schedule`, `/api/facilities`, `/api/departments`, and `/api/settings/signatories` endpoints with zero database migrations. Adds `PageController::portal` (`GET /portal` & `/portal.html`), `resources/views/portal.blade.php`, `resources/css/portal.css`, and `resources/js/controllers/portal-controller.js`, extends `resources/js/core/navbar.js` + `api-client.js` for session-aware navbar state and `/portal` revocation handling, upgrades `booking.blade.php` + `booking-controller.js` + `address-service.js` for collapsible Express saved-profile cards and `?tab=receipt&ref=` deep links, and compiles 10 zero-Firebase production bundles via `scripts/build-prod.js`.

**Tech Stack:** PHP 8.2 / Laravel 11 Blade, Bootstrap 5 grid/utilities, Vanilla JS (MVC), FullCalendar 6, jsPDF 2.5, Node.js (`terser`, `javascript-obfuscator`, `clean-css`), PHPUnit 11.

**Spec:** `docs/superpowers/specs/2026-12-13-requester-portal-design.md`

## Global Constraints

- Zero database migrations or backend API breaking changes; all existing 50 PHPUnit tests (`1,310` assertions) must remain green.
- Complete Firebase Removal: zero `firebaseapp.com`, `firebaseio.com`, `gstatic.com/firebasejs`, `firebase.initializeApp`, `firebase.firestore`, or `firestore.rules` anywhere in `app/`, `resources/`, `routes/`, `config/`, or compiled `public/dist/`.
- XAMPP subdirectory (`/bookingsystem/`) and root (`/`) URL portability: all page links, asset tags, and API calls must use `<meta name="app-base-url">`, `url(...)`, `asset(...)`, and `ApiClient.url(...)`.
- Strict XSS escaping: every user-supplied value rendered dynamically in `/portal` cards, KPI labels, and `/booking` Express profile summaries must use `Utils.escapeHtml(...)` or `.textContent`, with `data-*` event delegation instead of inline `onclick` string interpolation.
- Dual-guard revocation hygiene: `403 account-inactive` on `/portal` or `/booking` must NEVER redirect to `admin.html` — it must dispatch `sic:requester-revoked` so the page signs out cleanly and displays the inline revocation alert.

## Review Focus

1. **FullCalendar rendering inside a hidden tab (`#portalCalendarPanel`):** Calling `CalendarView.createCalendar` while `#portalCalendarPanel` has `display: none` collapses FullCalendar's height/layout unless `calendar.render()` / `calendar.updateSize()` runs when switching to the **Live Calendar** tab; switching between **All Campus Availability** and **My Bookings Only** must never leak other requesters' PII and must keep facility colors synchronized.
2. **Express Repeat-Booking hidden validation trap:** If `#intProfileFieldsWrap` or `#extProfileFieldsWrap` is collapsed and a required profile field turns out invalid (e.g. legacy empty `position` or invalid `contactNumber` or missing PSGC `address`), clicking Submit must automatically expand the profile section before scrolling to the field error so the user never gets stuck on an invisible validation error.
3. **External saved PSGC address restoration & offline fallback:** An External requester with a saved free-text `address` (from Profile tab) or structured `addressDetails` (from a prior booking) must be able to submit an Express Repeat Booking on `/booking` even if the external `psgc.gitlab.io` API is unreachable or slow, without `AddressService` wiping their saved address on `init()` or `form.reset()`.
4. **Mid-session requester deactivation on `/portal`:** When an Admin deactivates a logged-in requester while they are browsing `/portal`, `ApiClient` must fire `sic:requester-revoked` (NOT redirect to `admin.html?reason=revoked`), hide `#portalDashboard`, reset `#navPortalBtn` back to `"Login"`, and show `#portalAuthGate` with the deactivation alert.
5. **Navbar login state synchronization & XSS safety:** Updating a requester's name in `/portal`'s Profile tab or signing out must immediately update `#navPortalBtn` (using `.textContent`, never raw HTML), and the `?next=booking` redirect parameter on `/portal` must allow only safe same-origin page keywords (`booking`) to prevent open-redirect vulnerabilities.

---

### Task 1: `/portal` Route, Smart Navbar `Login` / `My Portal` Button & Dedicated Requester Portal Page

**Files:**
- Modify: `app/Http/Controllers/PageController.php`
- Modify: `routes/web.php`
- Modify: `resources/views/home.blade.php`
- Modify: `resources/views/booking.blade.php`
- Create: `resources/views/portal.blade.php`
- Modify: `resources/css/layout.css`
- Create: `resources/css/portal.css`
- Modify: `resources/js/core/api-client.js`
- Modify: `resources/js/core/navbar.js`
- Create: `resources/js/controllers/portal-controller.js`
- Test: `tests/Feature/RequesterPortalTest.php`

**Interfaces:**
- Consumes: `window.ApiClient`, `window.RequesterAuthModel` (`me`, `login`, `register`, `logout`, `updateProfile`, `getMyBookings`), `window.FacilityModel` (`getActive`), `window.DepartmentModel` (`getActive`), `window.BookingModel` (`listenApprovedAndPending`, `getApprovedPdfPayload`), `window.SettingsModel` (`listenSystemConfig`), `window.CalendarView`, `window.PdfService`, `window.Utils`.
- Produces:
  - Routes `GET /portal` and `GET /portal.html` → `PageController::portal()` rendering `resources/views/portal.blade.php`.
  - Smart navbar element `#navPortalBtn` (`class="nav-login-btn"`) present on `home.blade.php`, `booking.blade.php`, and `portal.blade.php`; `navbar.js` listens to `sic:requester-auth-changed` and `sic:requester-revoked` (and checks `RequesterAuthModel.me()` on load) to switch `#navPortalBtn` between `"Login"` and `"My Portal"` (`is-authenticated` class).
  - `ApiClient` requester-page detection includes `/portal` and `/portal.html` (fires `sic:requester-revoked` on `403 account-inactive`).
  - `portal.blade.php` + `portal-controller.js`:
    - `#portalAuthGate` (Sign In & Create Account tabs, `?next=booking` whitelist redirect only, Staff Portal link)
    - `#portalDashboard` (Account banner with `+ New Reservation` CTA & Sign Out, 5 KPI counters `#kpiTotal`, `#kpiPending`, `#kpiPendingPayment`, `#kpiApproved`, `#kpiRejected`)
    - 3 tabs (`#portalTabReservations`, `#portalTabCalendar`, `#portalTabProfile`):
      - **My Reservations (`#portalReservationsPanel`):** `#portalSearchInput`, status filter pills (`data-status`), delegated buttons for **Upload Receipt** (`booking?tab=receipt&ref=<REF>`), **Download Official PDF** (`PdfService.generateBookingPdf`), and **Book Again** (`booking?facility=<VENUE>`).
      - **Live Calendar (`#portalCalendarPanel`):** Embedded FullCalendar 6 (`#portalCalendar`, `#portalCalendarLegend`, `#portalCalScopeAll`, `#portalCalScopeMine`, `#eventModal`, `#dateAvailModal` with `window.goToBooking(date, facilityEncoded)` linking to `booking?date=...&facility=...`), invoking `calendar.updateSize()` on tab reveal.
      - **Profile & Password (`#portalProfilePanel`):** `#portalProfileForm` wired to `RequesterAuthModel.updateProfile(...)` (Internal department/school/position/employeeId/officeHead OR External agencyType/agencyName/officeName/position/address) + `#portalPasswordForm` (currentPassword, newPassword, newPasswordConfirmation).

- [ ] **Step 1: Write failing feature test `tests/Feature/RequesterPortalTest.php`**

Cover:
1. `GET /portal` and `GET /portal.html` return `200`, include `<meta name="csrf-token"`, `<meta name="app-base-url"`, `dist/portal.min.css`, `dist/portal.min.js`, `#navPortalBtn`, `#portalAuthGate`, `#portalDashboard`, `#portalTabReservations`, `#portalTabCalendar`, `#portalTabProfile`, `#portalCalendar`, `#portalProfileForm`, `#portalPasswordForm`, and zero Firebase CSP/script references.
2. `GET /` (`home`), `GET /booking` (`booking`), and `GET /portal` (`portal`) all render `#navPortalBtn` linking to `/portal` alongside `Book Now`.
3. Static security assertions on `resources/js/core/api-client.js`, `resources/js/core/navbar.js`, and `resources/js/controllers/portal-controller.js`: `/portal` is handled as a requester page on `403 account-inactive` (`sic:requester-revoked`), `?next=` redirect strictly whitelists `'booking'` (no arbitrary URL redirect), `portal-controller.js` calls `updateSize()` when activating the calendar tab, and `navbar.js` sets `#navPortalBtn` via `.textContent` (no unescaped HTML).

- [ ] **Step 2: Run test to verify it fails**

Run: `C:\xampp\php\php.exe artisan test --filter=RequesterPortalTest`
Expected: FAIL (`404` on `/portal`).

- [ ] **Step 3: Implement `PageController::portal`, routes, smart navbar, `portal.blade.php`, `portal.css`, `api-client.js`, `navbar.js`, and `portal-controller.js`**

Follow existing SIC navy/gold CSS tokens in `resources/css/core.css`, `layout.css`, `components.css`, and `booking.css`. Keep CSP identical to `home.blade.php` / `booking.blade.php` (including `https://cdn.jsdelivr.net` for FullCalendar 6 and `https://cdnjs.cloudflare.com` for jsPDF 2.5). Wire `window.dispatchEvent(new CustomEvent('sic:requester-auth-changed', { detail: { user } }))` on sign-in, sign-up, profile update, and sign-out so `#navPortalBtn` updates instantaneously.

- [ ] **Step 4: Run test to verify it passes**

Run: `C:\xampp\php\php.exe artisan test --filter=RequesterPortalTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Http/Controllers/PageController.php routes/web.php resources/views/home.blade.php resources/views/booking.blade.php resources/views/portal.blade.php resources/css/layout.css resources/css/portal.css resources/js/core/api-client.js resources/js/core/navbar.js resources/js/controllers/portal-controller.js tests/Feature/RequesterPortalTest.php
git commit -m "feat: add dedicated /portal requester portal, embedded calendar, and smart navbar login"
```

---

### Task 2: Express Repeat-Booking Mode, Full Profile Prefill, Auto-Sync & `?tab=receipt&ref=` Deep-Linking on `/booking`

**Files:**
- Modify: `resources/views/booking.blade.php`
- Modify: `resources/css/booking.css`
- Modify: `resources/js/services/address-service.js`
- Modify: `resources/js/controllers/booking-controller.js`
- Test: `tests/Feature/RequesterPortalTest.php`

**Interfaces:**
- Consumes: `window.RequesterAuthModel` (`me`, `updateProfile`), `window.BookingFormView`, `window.AddressService`, `window.Utils`, `sic:requester-auth-changed` event from Task 1.
- Produces:
  - `#reqPortalLinkBtn` (`My Portal`) inside `#requesterAccountBar` on `booking.blade.php`.
  - Express Repeat-Booking UI on `booking.blade.php`:
    - Internal: `#intSavedProfileCard` (`#intSavedProfileSummary`, `#intToggleProfileEditBtn`) + `#intProfileFieldsWrap` wrapping identity/department/position/contact/email/address fields.
    - External: `#extSavedProfileCard` (`#extSavedProfileSummary`, `#extToggleProfileEditBtn`) + `#extProfileFieldsWrap` wrapping identity/agency/position/contact/email/address fields.
  - `AddressService.applySavedAddress(addressDetails, fallbackAddress)`: restores saved PSGC dropdowns when valid codes load, or populates `#extAddress` manual fallback cleanly when offline/non-PSGC without losing the saved value on `init()` or `form.reset()`.
  - `booking-controller.js`:
    - Prefills all saved profile fields (`firstName`, `lastName`, `middleInitial`, `contactNumber`, locked `email`, `position`, `department`, `collegeSchool`, `agencyType`, `agencyName`, `officeName`, and `address`/`addressDetails`).
    - Auto-collapses `#intProfileFieldsWrap` / `#extProfileFieldsWrap` into the compact `#intSavedProfileCard` / `#extSavedProfileCard` summary whenever all required identity/affiliation fields for that form are complete; automatically expands the section if validation fails on any hidden profile field (**Review Focus #2**).
    - Silently syncs newly completed profile defaults back via `RequesterAuthModel.updateProfile(...)` on successful booking submission when previously blank fields were filled, so the requester's next booking uses Express Mode automatically.
    - Handles `?tab=receipt&ref=<REF_ID>` (and `?tab=myBookings`) query parameters after authentication initializes, switching to the Upload Receipt tab and pre-filling `#receiptRefId`.
    - Dispatches `sic:requester-auth-changed` on login/register/logout so `#navPortalBtn` stays synchronized.

- [ ] **Step 1: Add failing assertions to `tests/Feature/RequesterPortalTest.php` for Express Repeat-Booking markup and deep-link/fallback wiring**

Assert:
1. `GET /booking` renders `#reqPortalLinkBtn` (linking to `/portal`), `#intSavedProfileCard`, `#intToggleProfileEditBtn`, `#intProfileFieldsWrap`, `#extSavedProfileCard`, `#extToggleProfileEditBtn`, and `#extProfileFieldsWrap`.
2. `resources/js/services/address-service.js` exposes `applySavedAddress`, and `resources/js/controllers/booking-controller.js` handles `?tab=receipt&ref=`, expands collapsed profile wraps on validation errors, and dispatches `sic:requester-auth-changed`.

- [ ] **Step 2: Run test to verify new assertions fail**

Run: `C:\xampp\php\php.exe artisan test --filter=RequesterPortalTest`
Expected: FAIL.

- [ ] **Step 3: Implement Express Repeat-Booking Mode, `AddressService.applySavedAddress`, profile auto-sync, and `?tab=receipt&ref=` deep-linking**

Update `booking.blade.php`, `booking.css`, `address-service.js`, and `booking-controller.js`. Ensure `form.reset()` re-applies `prefillRequesterFields(currentRequester, true)` and re-evaluates Express collapse state cleanly so submitting a booking resets schedule/facility/purpose while keeping the saved profile ready for the next booking!

- [ ] **Step 4: Run tests to verify they pass**

Run: `C:\xampp\php\php.exe artisan test --filter=RequesterPortalTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add resources/views/booking.blade.php resources/css/booking.css resources/js/services/address-service.js resources/js/controllers/booking-controller.js tests/Feature/RequesterPortalTest.php
git commit -m "feat: add express repeat-booking saved profile mode and receipt deep-links on /booking"
```

---

### Task 3: Production Bundle Pipeline (`portal` + Updated `home`/`booking`), Full Verification, Docs & Graphify

**Files:**
- Modify: `scripts/build-prod.js`
- Create/Update: `public/dist/portal.min.js`, `public/dist/portal.min.css`, `public/dist/home.min.js`, `public/dist/home.min.css`, `public/dist/booking.min.js`, `public/dist/booking.min.css`
- Modify: `tests/Feature/BladePagesAndZeroFirebaseTest.php`
- Modify: `README.md`, `SYSTEM_TECHNICAL_GUIDE.md`, `DEFENSE_STUDY_GUIDE.md`, `CAPSTONE_PAPER_REVISION_GUIDE.md`
- Update: `graphify-out/*`

**Interfaces:**
- Consumes: All files from Tasks 1–2.
- Produces:
  - Updated `scripts/build-prod.js` compiling 5 JS + 5 CSS bundles (`home`, `booking`, `portal`, `admin`, `dashboard`) into `public/dist/` (`home` now includes `resources/js/models/requester-auth-model.js` for live `#navPortalBtn` state).
  - Updated `BladePagesAndZeroFirebaseTest.php` verifying `/portal`, `/portal.html`, `public/dist/portal.min.{js,css}`, and zero Firebase strings across all 10 compiled bundles.
  - Updated technical, defense, and capstone paper revision guides documenting `/portal`, the navbar Login button, embedded portal calendar, and Express Repeat Booking.

- [ ] **Step 1: Update `tests/Feature/BladePagesAndZeroFirebaseTest.php` to include `/portal`, `/portal.html`, and `public/dist/portal.min.{js,css}`**

Run: `C:\xampp\php\php.exe artisan test --filter=BladePagesAndZeroFirebaseTest`
Expected: FAIL (`public/dist/portal.min.js` missing).

- [ ] **Step 2: Update `scripts/build-prod.js` and compile production bundles (`npm run build`)**

Add `resources/js/models/requester-auth-model.js` to `JS_BUNDLES.home` and add `JS_BUNDLES.portal` + `CSS_BUNDLES.portal`. Run `npm run build` and verify all 10 bundles in `public/dist/` compile cleanly with zero warnings.

- [ ] **Step 3: Update documentation (`README.md`, `SYSTEM_TECHNICAL_GUIDE.md`, `DEFENSE_STUDY_GUIDE.md`, `CAPSTONE_PAPER_REVISION_GUIDE.md`) and refresh `graphify`**

Document the new `/portal` page (5 Blade pages, 10 `public/dist/` bundles), navbar `Login` / `My Portal` button, embedded Live Calendar, Profile & Password editor, and Express Repeat-Booking Mode. Run `graphify update .`.

- [ ] **Step 4: Run full PHPUnit suite and live HTTP smoke verification on `php artisan serve --port=8099`**

Run `C:\xampp\php\php.exe artisan test` (confirm ALL tests green with pristine output), and probe `GET /`, `GET /portal`, `GET /portal.html`, `GET /booking`, and `GET /dist/portal.min.js` against a short-lived `php artisan serve --port=8099` process in a single PowerShell command (`200 OK` on all).

- [ ] **Step 5: Commit**

```powershell
git add scripts/build-prod.js public/dist tests/Feature/BladePagesAndZeroFirebaseTest.php README.md SYSTEM_TECHNICAL_GUIDE.md DEFENSE_STUDY_GUIDE.md CAPSTONE_PAPER_REVISION_GUIDE.md graphify-out
git commit -m "feat: bundle /portal assets, expand zero-Firebase tests, and update docs"
```
