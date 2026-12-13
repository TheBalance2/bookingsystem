# Anti-Slop 5-Page UI Redesign, Sidebar Requester Portal, Navbar Login Swap & Strict Internal/External Booking Lock — Implementation Plan

> **For agentic workers:** Execute directly with TDD discipline and clean verification before committing.

**Goal:** Eliminate AI-slop aesthetics across all 5 Blade pages (`/`, `/portal`, `/booking`, `/admin`, `/dashboard`), enforce WCAG AA accessibility via Web Interface Guidelines, convert `/portal` into an Admin-style Sidebar Dashboard Shell, replace `Book Now` in the navbar with `Login` / `My Portal`, and strictly enforce Internal-only / External-only booking submission in both UI and Laravel backend validation.

**Architecture:**
- **Single Design System (`core.css` + `layout.css` + `components.css`):** Dealt `Hanken Grotesk` typography (`400` display with tight `-0.03em` tracking, `400` body at `16px/1.6`, `500–600` buttons/labels), warm institutional paper (`#f7f6f2`), stone secondary (`#eeece6`), crisp hairline borders (`rgba(20, 25, 35, 0.12)`), deep ink (`#141923`), solid SIC Navy (`#0e2244`) primary CTA, subtle muted brass (`#9a7420`) accent trim only, zero violet/lavender anywhere, zero gradients/glows/blur navbar.
- **Asset Optimization:** Resize `public/images/sic-header-logo.png` (5.45 MB -> <= 40 KB crisp 256×256 PNG via PHP GD) so all 5 pages load fast.
- **Shared Sidebar Shell Primitives:** Define `.dashboard-layout`, `.sidebar`, `.sidebar-brand`, `.sidebar-nav`, `.sidebar-section-label`, `.sidebar-link`, `.sidebar-footer`, `.sidebar-backdrop`, `.dashboard-main`, and `.dashboard-topbar` cleanly so both `/dashboard` and signed-in `/portal` share the exact institutional shell.
- **Strict Role-Locked Booking Flow:** Backend `StoreBookingRequest::withValidator()` rejects mismatched `userType` vs authenticated requester's `requester_type` with HTTP `422` (while keeping Staff `+ Special Booking` unrestricted). Frontend `booking-controller.js` hides forbidden tabs, ignores query overrides, and locks active booking mode to the signed-in requester's account type.

---

### Task 1: Backend Strict Internal/External Booking Lock (TDD)
- **Files:** `app/Http/Requests/StoreBookingRequest.php`, `tests/Feature/BookingLifecycleTest.php`
- **Steps:**
  1. Add PHPUnit tests in `BookingLifecycleTest.php`:
     - Internal requester submitting `userType: 'External'` receives `422` with `userType` validation error.
     - External requester submitting `userType: 'Internal'` receives `422` with `userType` validation error.
     - Staff (`Admin` / `Facility-In-Charge`) submitting `/api/bookings/special` with either `Internal` or `External` still succeeds (`201`).
  2. Update `StoreBookingRequest::withValidator()` to verify `$requester->requesterProfile->requester_type === $submittedUserType` for non-special booking requests.
  3. Run `C:\xampp\php\php.exe artisan test --filter=BookingLifecycleTest`.

### Task 2: Optimize Logo Asset + Overhaul Core Design System, Navbar & Shared Components
- **Files:** `public/images/sic-header-logo.png`, `resources/css/core.css`, `resources/css/layout.css`, `resources/css/components.css`, `resources/css/responsive.css`, `resources/js/core/navbar.js`
- **Steps:**
  1. Resize `public/images/sic-header-logo.png` down to a sharp 256×256 alpha-preserved PNG (`<= 40 KB`).
  2. Replace Google Fonts import in `core.css` with `Hanken Grotesk` (`400;500;600;700`), establish warm-paper palette tokens (`#f7f6f2`, `#eeece6`, `#141923`, `#555a64`, `#0e2244`, `#9a7420`), flat solid 44px buttons, explicit transitions (zero `transition: all`), `:focus-visible` outlines, and `tabular-nums`.
  3. Overhaul `layout.css`: solid opaque `72px` `#f7f6f2` navbar with `1px` hairline border (no backdrop blur, no scroll flip), single right-edge primary CTA `#navPortalBtn` (`Login` / `My Portal`), and high-contrast `#141923` footer (`#c8cdd6` text >= 4.5:1).
  4. Overhaul `components.css`: flat hairline `.form-card`, accessible `48px` (`16px` font) form inputs, terracotta `.user-badge.external` (`#9a3412` on `#fff7ed`, zero purple), clean modals with `overscroll-behavior: contain`, and zero `transition: var(--transition)` shorthands.
  5. Update `responsive.css` for crisp light-ground mobile drawer and responsive spacing.

### Task 3: Redesign Landing Page (`/`), Staff Login (`/admin`) & Admin/FIC Dashboard (`/dashboard`)
- **Files:** `resources/views/home.blade.php`, `resources/css/landing.css`, `resources/js/views/calendar-view.js`, `resources/views/admin.blade.php`, `resources/views/dashboard.blade.php`, `resources/css/admin.css`
- **Steps:**
  1. **`home.blade.php` + `landing.css`:** Remove `Book Now` from navbar (`#navPortalBtn` becomes `.nav-cta`). Implement dealt `hero-photo` layout (full-bleed `campus-bg.jpg`, solid `#f7f6f2` left content card with `Hanken Grotesk 400` headline, zero eyebrow pill, zero highlight span, zero scrim, zero 3-step pill strip). Left-aligned Facilities header with photo-above-body cards (`1.03` image hover zoom, `2px` lift, zero photo text overlays). Stone-surface Calendar section; remove violet (`#7c3aed`, `#9333ea`, `#4f46e5`) from `calendar-view.js` & `home.blade.php` legend (replace with terracotta, pine, ochre, steel).
  2. **`admin.blade.php` + `admin.css`:** Replace dark glowing gradient login page with clean warm-paper `#f7f6f2` institutional sign-in card matching `/portal`.
  3. **`dashboard.blade.php` + `admin.css`:** Harmonize sidebar (`#141923` solid), warm-paper `#f7f6f2` workspace, crisp hairline cards/tables, flat solid buttons (replacing yellow/amber gradients), convert all `<a href="#">` sidebar actions to semantic `<button type="button">` elements (preserving exact IDs, `data-filter`, `data-view`, and `admin-only` classes), add `overscroll-behavior: contain` on sidebar/modals, replace `transition: var(--transition)` shorthands, and ensure WCAG AA contrast throughout.

### Task 4: Rebuild Requester Portal (`/portal`) Sidebar Dashboard Shell & Strict Booking Page (`/booking`)
- **Files:** `resources/views/portal.blade.php`, `resources/css/portal.css`, `resources/js/controllers/portal-controller.js`, `resources/views/booking.blade.php`, `resources/css/booking.css`, `resources/js/controllers/booking-controller.js`
- **Steps:**
  1. **`portal.blade.php` + `portal.css` + `portal-controller.js`:**
     - Signed-out state (`#portalAuthGate`): Solid opaque warm-paper navbar (`Login` active, no `Book Now`) + centered warm-paper sign-in/register card + footer.
     - Signed-in state (`#portalDashboard`): Full `.dashboard-layout` matching `/dashboard` — left `#141923` fixed sidebar (with mobile slide drawer + backdrop, `#portalMobileMenuBtn`, SIC Seal, **Reservations**: `#portalTabReservations` `My Reservations`, `New Reservation` `/booking`, `#portalSidebarReceiptLink` `Upload Payment Receipt` [External only]; **Schedule**: `#portalTabCalendar` `Live Calendar`; **Account**: `#portalTabProfile` `Profile & Security`; footer `Back to Public Site` + `#portalSignOutBtn`), clean `#ffffff` topbar with dynamic active heading, requester type badge, welcome name/email, and `+ New Reservation` CTA. Hide public navbar & public footer cleanly via `body.portal-authenticated` when inside the signed-in dashboard shell so it feels 100% like `/dashboard`!
     - Add `Escape` key dismissal for `#regSuccessModal` and preserve all tested DOM IDs.
  2. **`booking.blade.php` + `booking.css` + `booking-controller.js`:**
     - Remove `Book Now` from navbar (`#navPortalBtn` is the single right-edge `.nav-cta`).
     - Replace dark gradient `.page-header` with crisp warm-paper typographic header.
     - Enforce strict Internal/External form lock in `booking-controller.js`:
       - Internal user: hide `#toggleExternal` & `#toggleReceipt`, lock allowed tabs to `['internal', 'myBookings']`, block `?tab=external`/`?tab=receipt` overrides, and display a helpful inline notice if an External-only facility was linked.
       - External user: hide `#toggleInternal`, lock allowed tabs to `['external', 'receipt', 'myBookings']`, block `?tab=internal` overrides, and display a helpful inline notice if an Internal-only facility was linked.
     - Add `Escape` dismissal for `#regSuccessModal` and fix `…` ellipses, `spellcheck="false"`, explicit transitions, and flat styling across all form cards/sections.

### Task 5: Build Production Bundles, Update & Run Automated Tests, Run `taste-skill` Visual + Copy-Lint Checks & Accessibility Audit
- **Steps:**
  1. Run `npm run build` to rebuild all 10 minified assets in `public/dist/` (bump cache-bust query strings in all 5 Blade templates).
  2. Update & extend PHPUnit tests (`RequesterPortalTest.php`, `BookingLifecycleTest.php`, `BladePagesAndZeroFirebaseTest.php`) and Node.js runtime tests (`tests/js/requester-portal-runtime.test.mjs`) to verify:
     - No `Book Now` link in any navbar.
     - Strict backend & frontend Internal/External booking lock.
     - Sidebar Requester Portal DOM & runtime behavior.
     - Zero Firebase remnants and all 60+ tests passing.
  3. Run `taste-skill/scripts/copy-lint.mjs` on rendered HTML + headless Chrome screenshots (`shoot.mjs`) across desktop (`1440px`) and mobile (`390px`) via single-command local PHP server, and visually inspect screenshots with `read_file`.
  4. Run `graphify update .` (workspace rule).
  5. Dispatch ONE fresh Senior Code Reviewer (`pro`) to inspect the entire branch diff, fix any Critical/Important findings, re-verify tests, merge cleanly into `master`, and push `origin/master` so Hostinger auto-deploys live!
