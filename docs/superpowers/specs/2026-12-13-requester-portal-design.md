# SIC Digital Reservation System — Dedicated Requester Portal (`/portal`) & Navbar Login Design

**Date:** 2026-12-13  
**Project:** San Isidro College (SIC) Digital Reservation System  
**Size:** Small Feature (Frontend + Page Route; reuses existing tested `/api/requester/*` backend)  
**Status:** Approved by User (2026-12-13) — Ready for Implementation Plan

---

## 1. Intent and the Why

Visitors currently land on the home page (`/`) and see only `Home | Facilities | Calendar | Book Now` in the navbar — there is no visible **Login** button until they click **Book Now**, and all requester workflows (Sign In, Create Account, Internal/External booking forms, Receipt Upload, and My Bookings) are stacked inside `/booking`. Meanwhile, the backend already provides full requester account endpoints including `PATCH /api/requester/profile` (editing profile defaults and changing passwords), which currently has no UI.

Adding a **dedicated Requester Portal (`/portal`)** and a **smart navbar `Login` / `My Portal` button** gives Internal and External requesters a clear home base to sign in, manage their profile/password, track reservation statuses with KPI summaries, jump into receipt uploads, and download approved official PDFs — while keeping `/booking` focused on submitting reservations and creating a clear defense-ready distinction between the **Requester Portal (`/portal`)** and the **Staff Portal (`/admin` → `/dashboard`)**.

---

## 2. Goals, Non-Goals, and Anti-Goals

### Goals
- **Smart Navbar Login Button across Public & Requester Pages (`home`, `booking`, `portal`):**
  - Signed out: shows an outlined **`Login`** button beside **`Book Now`** linking to `/portal`.
  - Signed in (`GET /api/requester/me`): automatically switches to **`My Portal`** (with the requester's first name / subtle active indicator) linking to `/portal`.
- **Dedicated `/portal` Page (`portal.blade.php` + `/portal.html` alias):**
  - Matches the existing SIC navy/gold theme (`core.css`, `layout.css`, `components.css`, `portal.css`, `responsive.css`).
  - **Signed-Out State:** Clean Sign-In & Create Account card (Internal & External registration, password visibility toggle, PH mobile validation, Staff Portal link underneath). Supports optional `?next=booking` redirect after login.
  - **Signed-In Dashboard State:**
    - Account header banner (Full Name, Email, `Internal`/`External` badge, **+ New Reservation** CTA to `/booking`, **Sign Out** button).
    - **KPI Summary Strip:** Live counts for `Total`, `Pending`, `Pending Payment`, `Approved`, and `Rejected`.
    - **Tab 1 — My Reservations:** Search by reference ID/facility/purpose, status filter pills (`All`, `Pending`, `Pending Payment`, `Payment Under Review`, `Approved`, `Rejected`), refresh button, and booking cards showing reference ID, schedule, venue/vehicles, assigned driver (when approved), denial reason (when rejected), **Upload Receipt** action for `Pending Payment` (links directly to `/booking?tab=receipt&ref=<referenceId>`), **Download Official PDF** action for `Approved` (using `PdfService.generateBookingPdf` / signed `?form=<id>&sig=<sig>`), and a **Book Again** quick button (`/booking?facility=<venue>`).
    - **Tab 2 — Live Calendar:** Embedded **FullCalendar 6** right inside `/portal` (reusing `CalendarView` + `FacilityModel` + `BookingModel` live availability feed) with a quick filter toggle (**All Campus Availability** vs **My Bookings Only**). Clicking any date opens the Facility Availability modal, and choosing an open facility jumps straight to `/booking?date=YYYY-MM-DD&facility=<name>` already signed in with date and venue pre-selected.
    - **Tab 3 — Profile & Password:** Wired directly to existing `PATCH /api/requester/profile`:
      - Update First/Last/Middle Name, Contact Number (`09XXXXXXXXX`), and Internal defaults (Department dropdown from `DepartmentModel`, Position, Employee ID, Office Head) OR External defaults (Agency Type, Agency Name, Office Name, cascading PSGC Address via `AddressService`). Email and Account Type display read-only.
      - Change Password card (`currentPassword`, `newPassword`, `newPasswordConfirmation` meeting the 8-char letter+digit policy).
- **Express Repeat Booking on `/booking` (No Re-Typing Personal Details):**
  - Extend `prefillRequesterFields` on `/booking` to auto-fill **all** saved profile fields (Name, Locked Email, Contact Number, Position, Department, College/School, Office Head, Employee ID for Internal; Agency Type, Agency Name, Office Name, and cascading PSGC Address for External).
  - When the signed-in requester's required identity & affiliation fields are already populated from their saved profile, automatically collapse the personal-details inputs into a compact **"Using Your Saved Profile"** summary banner (displaying Name, Email, Contact, Department/Agency, and an **"Edit Details"** toggle button in case they need to override for a specific booking). That way repeat bookers only pick **Facility / Vehicle, Date & Time, Attendees, Purpose, and Equipment** (plus LOI PDF if External) and submit!
  - If any required profile detail is missing (e.g., a brand-new account's first booking), keep the identity section expanded so they can fill it in once (and offer a quick checkbox / automatic profile save via `PATCH /api/requester/profile` so all future bookings use Express Mode automatically).
  - Keep `/booking`'s existing `#requesterAuthGate`, `#requesterAccountBar` (add a **`My Portal`** quick link inside the bar), and `#toggleMyBookings` working cleanly so existing flows and tests remain 100% compatible.
  - Support `?tab=receipt&ref=<REF_ID>` query params on `/booking` so clicking **Upload Receipt** from `/portal` opens the Receipt Upload tab pre-filled with that booking's `referenceId` and locked email.
- **Zero Firebase & Full Build/Test Parity:** Add `portal` JS/CSS bundles to `scripts/build-prod.js`, rebuild `public/dist/` via `npm run build`, and extend `BladePagesAndZeroFirebaseTest` to verify `/portal`, `/portal.html`, the navbar Login button, and zero Firebase remnants.

### Non-Goals
- Modifying MySQL schema, authentication guards, or backend `/api/requester/*` contracts (everything needed is already implemented and tested).
- Duplicating the GCash QR & receipt file upload form inside `/portal` (reuses `/booking?tab=receipt&ref=...`).
- Adding Staff login controls to the public navbar (Staff Portal remains cleanly accessible from the footer and the link inside `/portal`'s sign-in card).

### Anti-Goals
- Breaking existing `/booking`, `/admin`, `/dashboard`, or `BladePagesAndZeroFirebaseTest` / `RequesterAuthTest` / `BookingLifecycleTest` assertions.
- Introducing unescaped user-supplied HTML (XSS) in portal booking cards, KPI counts, or profile notices — all dynamic values must use `Utils.escapeHtml(...)` or `.textContent`.
- Letting `/portal` redirect a revoked/inactive requester to `admin.html` (must stay on `/portal`, clear requester state, and display the deactivation banner in `#portalAuthAlert`).

---

## 3. Constraints

- Must preserve XAMPP subdirectory (`/bookingsystem/`) and root (`/`) URL portability using `<meta name="app-base-url">` + `url(...)` / `asset(...)` + `ApiClient`.
- Must maintain the strict Content-Security-Policy (zero Firebase/EmailJS domains).
- Must build cleanly via `npm run build` (`scripts/build-prod.js`) and keep all PHPUnit tests green (`C:\xampp\php\php.exe artisan test`).

---

## 4. Approaches Considered

### Option A — Dedicated Requester Portal (`/portal`) + Smart Navbar `Login` Button *(Selected)*
- **How it works:** Add `GET /portal` (`PageController::portal` → `resources/views/portal.blade.php`), `resources/css/portal.css`, `resources/js/controllers/portal-controller.js`, and `portal` bundles in `scripts/build-prod.js`; add a smart `Login` / `My Portal` button in the navbar across `home`, `booking`, and `portal` (adding `requester-auth-model.js` to the `home` bundle and wiring session-aware navbar updates in `resources/js/core/navbar.js`).
- **Trade-offs:** Adds 1 Blade view + 1 JS/CSS bundle pair, in exchange for a clean separation between account/booking management (`/portal`) and reservation creation (`/booking`), plus full UI coverage for `PATCH /api/requester/profile`.

### Option B — Navbar `Login` Button + Profile Tab Inside `/booking` *(Rejected)*
- **How it works:** Keep only 4 pages and add another tab inside `/booking` for Profile & Password while linking the navbar `Login` button to `/booking`.
- **Trade-offs:** Fewer files, but `/booking` becomes overcrowded trying to serve as login screen, booking form, receipt uploader, reservation tracker, and profile settings page simultaneously.

---

## 5. Architect Calls Made for Your Review

1. **Navbar `Login` target:** Links straight to **Requester Portal (`/portal`)** (no dropdown clutter); `FIC and Admin Portal` stays in the footer and below the sign-in form on `/portal`.
2. **Signed-in navbar label:** Automatically flips from **`Login`** to **`My Portal`** (with a compact active dot / first name) on `home`, `booking`, and `portal` using `RequesterAuthModel.me()`.
3. **Receipt upload from `/portal`:** Clicking **Upload Receipt** on a `Pending Payment` reservation navigates to `/booking?tab=receipt&ref=<referenceId>` (pre-selecting the Receipt tab and pre-filling the reference ID) so GCash payment instructions and receipt upload live in one single place.
4. **Cross-page compatibility on `/booking`:** Keeps `/booking`'s existing inline auth gate and `"My Bookings"` tab intact (plus a **`My Portal`** link in `#requesterAccountBar`) so direct `/booking` visitors never hit a dead end and all existing tests pass without breakage.

---

## 6. What Is Left to the Builder

- Exact HTML/CSS polish of KPI cards, status filter pills, and profile/password layout inside `portal.blade.php` and `portal.css` following existing `core.css` / `booking.css` design tokens.
- Updating `README.md`, `SYSTEM_TECHNICAL_GUIDE.md`, and `DEFENSE_STUDY_GUIDE.md` routes/bundle lists (and `CAPSTONE_PAPER_REVISION_GUIDE.md` if helpful) to mention the new `/portal` page.
