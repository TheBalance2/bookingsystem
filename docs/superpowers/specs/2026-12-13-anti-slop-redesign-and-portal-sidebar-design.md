# Anti-Slop 5-Page UI Redesign, Sidebar Requester Portal, Navbar Login Swap & Strict Internal/External Booking Lock — Design Spec

**Date:** 2026-12-13  
**Status:** Approved  
**Skills Applied:** `design-taste-frontend` (`tasteskill 2.5.1`) + `web-design-guidelines` (Vercel Web Interface Guidelines)

---

## 1. Intent & Goals

Eliminate generic AI-generated visual clichés across **all 5 Blade pages** (`/`, `/portal`, `/booking`, `/admin`, `/dashboard`), bring the entire system up to institutional editorial quality and WCAG AA accessibility standards, upgrade the **Requester Portal (`/portal`)** into a full **sidebar dashboard shell** mirroring the Admin Dashboard, replace **Book Now** in the navbar with **Login / My Portal**, and strictly enforce **Internal-only / External-only** booking workflows in both UI and Laravel backend validation.

## 2. Design System Overhaul (`taste-skill` Dealt System + SIC Brand)

- **Page Kind:** `service` (Institutional Campus Reservation Service — San Isidro College, Malaybalay City, Bukidnon).
- **Dealt Typography (`start.mjs deal`):** **`Hanken Grotesk`** (`400` display with tight `-0.03em` / `-0.038em` tracking; `400` body at `16px/1.6`; `500–600` buttons & labels) — removes banned AI defaults (`Inter` + bold `Playfair Display 700/800`).
- **Dealt Brand Palette (`start.mjs brand` — 90–95% Neutral Institutional Paper, Zero Violet):**
  - Primary ground: `--p-bg: #f7f6f2` (warm institutional paper)
  - Secondary surface: `--p-surface: #eeece6` (stone) & `#ffffff` elevated hairline cards
  - Primary ink: `--p-ink: #141923` (>14:1 contrast) & `--p-muted: #555a64` (>=6:1 WCAG AA+)
  - Brand accent / primary action: `--p-action: #0e2244` (San Isidro College Navy) with `--p-action-ink: #f7f6f2` (>13:1 contrast)
  - Subtle institutional trim: muted brass `#9a7420` (hairline accent only, <2% of screen — zero yellow gradient buttons or glow shadows)
  - Inverse sidebar/footer surface: `--p-inv-bg: #141923` with high-contrast ivory text (`#f7f6f2` / `#c8cdd6`, >=4.5:1)
  - Zero violet/lavender anywhere: External badge shifts from `#7e22ce` purple to warm terracotta `#9a3412` on `#fff7ed` (`border: rgba(154,52,18,0.22)`).
- **Anti-Slop Visual Rules Enforced Across All 5 Pages:**
  - **Solid opaque navbar** (`72px` desktop / `56px` mobile, `#f7f6f2` ground, `1px` bottom hairline from paint 1 — zero `backdrop-filter` glass blur, zero scroll color flip).
  - **Flat solid buttons** (`44px` standard height, `36px` compact table actions, zero linear gradients, zero glow shadows, crisp 1px press/hover step).
  - **One hairline border family (`1px solid rgba(20, 25, 35, 0.12)`)** and one soft radius scale (`6px` controls, `8px` buttons/inputs, `12px` cards/modals).
  - **Zero AI-slop hero furniture:** No pulsing eyebrow pills with dots, no two-tone colored headline spans, no dark scrim over the campus photograph, no 3-step numbered pill strip inside the hero.
  - **Asset Performance Fix:** Optimize `public/images/sic-header-logo.png` (currently **5.45 MB**!) into a crisp web-sized seal (`<= 40 KB`) while preserving crisp Retina clarity across all 5 pages.

## 3. Functional Changes

### 3.1 Navbar: Replace `Book Now` with `Login` / `My Portal`
- Remove `<a href="{{ url('/booking') }}" class="nav-cta">Book Now</a>` from `home.blade.php`, `booking.blade.php`, and `portal.blade.php`.
- Promote `#navPortalBtn` (`Login` when signed out → `My Portal (FirstName)` with subtle active dot when signed in) to the single solid primary button (`.nav-cta`) on the right edge of the navbar.
- On `home.blade.php`, public navigation links are clean single-word nouns: `Home`, `Facilities`, `Calendar`, plus the single **`Login`** (`My Portal`) button.

### 3.2 Strict Internal vs External Booking Lock (Backend + Frontend)
- **Backend (`app/Http/Requests/StoreBookingRequest.php`):**
  - For non-special bookings (`! $this->isSpecialBookingRequest()`), compare the authenticated requester's `requesterProfile->requester_type` (`Internal` or `External`) against the submitted `userType`.
  - If mismatched, reject with HTTP `422` (`userType`: *"Internal requester accounts can only submit Internal reservations."* / *"External requester accounts can only submit External reservations."*).
  - Staff `+ Special Booking` (`isSpecialBookingRequest()`) remains allowed to create both Internal and External walk-in/VIP bookings.
- **Frontend (`resources/views/booking.blade.php` + `resources/js/controllers/booking-controller.js`):**
  - When an **Internal** requester is signed in: hide `#toggleExternal` and `#toggleReceipt`, lock active form to **Internal**, ignore `?tab=external` / `?tab=receipt` query overrides, and show a clean role indicator (*"Internal Requester Form"* + **My Bookings** + **My Portal**).
  - When an **External** requester is signed in: hide `#toggleInternal`, lock active form to **External** (keeping **Upload Payment Receipt** and **My Bookings** available), and ignore `?tab=internal` overrides.
  - Clicking an external-only facility link while signed in as Internal (or vice versa) does NOT unlock the forbidden form; shows a clear inline notice instead.

### 3.3 Requester Portal (`/portal`) — Sidebar Dashboard Shell
- **Signed-Out State (`#portalAuthGate`):** Crisp warm-paper sign-in & registration screen (matching `/admin` staff login), keeping `#regSuccessModal`, 60s Resend cooldown, `403 email-unverified` inline Resend, and `?verified=1|already|expired` banners.
- **Signed-In State (`#portalDashboard`):** Full `.dashboard-layout` **Sidebar + Topbar** shell mirroring `/dashboard`:
  - **Left Fixed Sidebar (`aside.sidebar` on `#141923`, mobile drawer + backdrop):**
    - SIC Seal + **San Isidro College / Requester Portal**
    - **Reservations** group:
      - `My Reservations` (`<button type="button" data-portal-tab="reservations">`)
      - `New Reservation` (`<a href="/booking">`)
      - `Upload Payment Receipt` *(External requesters only — `<a href="/booking?tab=receipt">`)*
    - **Schedule** group:
      - `Live Calendar` (`<button type="button" data-portal-tab="calendar">`)
    - **Account** group:
      - `Profile & Security` (`<button type="button" data-portal-tab="profile">`)
    - **Sidebar Footer:** `Back to Public Site` (`/`) + `Sign Out` (`#portalSignOutBtn`)
  - **Topbar:** Mobile menu toggle (`#portalMobileMenuBtn`), active section heading & subtitle, requester account badge (`Internal` / `External`), name/email, and primary **`New Reservation`** CTA (`/booking`).
  - **Main Content Panels:** Preserve all tested DOM IDs (`#kpiTotal`, `#kpiPending`, `#kpiPendingPayment`, `#kpiApproved`, `#kpiRejected`, `#portalSearchInput`, `#portalStatusFilters`, `#portalBookingsList`, `#portalCalendar`, `#portalCalScopeAll`, `#portalCalScopeMine`, `#portalProfileForm`, `#portalPasswordForm`, `#profAgencyTypeOther`, etc.) inside clean 1px-bordered white cards on `#f7f6f2`.

## 4. Page-by-Page Redesign Scope (All 5 Pages)

1. **`/` (`home.blade.php` + `landing.css`):** Dealt `hero-photo` layout (full-bleed `campus-bg.jpg` with solid `#f7f6f2` left 6-col editorial card, zero scrim/glow/eyebrow pill), left-aligned Facilities grid with clean photo-above-body cards (`1.03` image hover zoom, `2px` card lift, zero photo text overlays), stone-surface Live Availability Calendar section with non-violet palette, and high-contrast institutional footer.
2. **`/portal` (`portal.blade.php` + `portal.css`):** Editorial warm-paper Auth Gate when signed out + full Admin-style Sidebar + Topbar Dashboard Shell when signed in (reusing shared dashboard sidebar/topbar CSS primitives!).
3. **`/booking` (`booking.blade.php` + `booking.css`):** Solid warm-paper navbar (Login/My Portal only), clean typographic page header (no dark gradient banner), strict Internal/External form lock, flat white 1px-bordered form card, `48px` accessible inputs (`16px` font), crisp Express Saved Profile bar, and consistent flat buttons.
4. **`/admin` (`admin.blade.php` + `admin.css`):** Clean institutional warm-paper staff sign-in page matching `/portal`'s Auth Gate (no dark blue glowing backdrop), crisp `Hanken Grotesk` 400 title, `48px` inputs, accessible password toggle, and back/requester portal links.
5. **`/dashboard` (`dashboard.blade.php` + `admin.css`):** Refined institutional `#141923` sidebar + `#f7f6f2` warm-paper workspace, semantic `<button type="button">` sidebar nav items (replacing `<a href="#">`), flat solid buttons (replacing yellow gradients), `tabular-nums` on all KPI cards and booking tables, non-violet badges, WCAG AA+ contrast across all controls, and preserved 100% of Admin/FIC JS & Vue bindings.

## 5. Web Interface Guidelines Accessibility & Compliance Audit

Apply and verify across all 5 pages:
- Replace every `transition: all` / `transition: var(--transition)` shorthand with explicit property lists (`background-color`, `border-color`, `color`, `transform`, `opacity`).
- Add `overscroll-behavior: contain` to all modals and mobile drawers, and `scroll-margin-top: 88px` to section anchor targets.
- Add `font-variant-numeric: tabular-nums` to KPI numbers, reference IDs, dates, and data tables.
- Add visible `:focus-visible` 2px outlines everywhere (never `outline: none` without replacement) and `Escape` key dismissal on modals (including `#regSuccessModal` and `#facilityDetailModal`).
- Use semantic `<button type="button">` for non-navigation actions (replacing `<a href="#">` in sidebar nav and clickable divs), explicit `width`/`height` on `<img>`, `aria-hidden="true"` on decorative SVGs, `aria-label` on icon buttons, `spellcheck="false"` on emails/ref IDs, `…` instead of `...`, and `prefers-reduced-motion` safety.
- Run `taste-skill/scripts/copy-lint.mjs` + real headless Chrome visual checks (`shoot.mjs`) across desktop (1440px) and mobile (390px) + full PHPUnit & Node.js runtime suites before merging and pushing to GitHub/Hostinger.
