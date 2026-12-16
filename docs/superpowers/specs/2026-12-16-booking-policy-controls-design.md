# Booking Policy Controls (Replacing Testing Mode) — Short Design

**Date:** 2026-12-16  
**Status:** Approved by User (2026-12-16)  
**Target Stack:** PHP 8.2 / Laravel 11 + MySQL (`InnoDB`) + Vanilla JS MVC + Bundled `public/dist/`

---

## 1. Intent & Why

Now that the capstone defense is complete, the system is transitioning from development/testing to live administrative use. Per adviser revision feedback, the single **Testing Mode** switch in the Admin Dashboard must be replaced with production-ready **Booking Policy Controls** that separate **Working Hours**, **3-Day Advance Notice**, and **Backdate Booking** into three independent ON/OFF switches. Administrators can then relax or re-enable any single rule (for example, opening 24/7 booking or lifting the 3-day rule for a month) without weakening the others, and without any leftover "Testing Mode" terminology.

---

## 2. Approaches Considered

| Approach | Summary | Trade-off | Decision |
| :--- | :--- | :--- | :--- |
| **Approach A — Unified Card + 3 Instant Toggles on `settings/system`** | One full-width **Booking Policy Controls** card (`dm-card-full`) in Section `01` with 3 stacked rule rows, each saving immediately via `PUT /api/settings/system` using `{ enforceWorkingHours, enforceAdvanceNotice, allowBackdateBooking }`. | Slightly denser inside one card, but stays visually balanced on desktop & mobile, keeps a single 30s polling request on public pages, and applies changes immediately without a separate Save button. | **Chosen** |
| **Approach B — Three Separate Cards in Grid** | Place Working Hours, 3-Day Advance Notice, and Backdate Booking in 3 separate `.dm-card` boxes (with per-card buttons or a shared Save button). | Extra vertical bulk above Backup & Recovery, uneven 3-card layout in the 2-column `.dm-grid`, and risk of forgetting to click Save if batched. | Rejected |

---

## 3. Goals, Non-Goals & Anti-Goals

- **Goals:**
  - Replace `settings/system.testingMode` with three explicit booleans defaulting to strict production values:
    - `enforceWorkingHours`: `true` (8:00 AM–5:00 PM `Asia/Manila` vs. 24/7 submissions)
    - `enforceAdvanceNotice`: `true` (minimum 3-day advance notice vs. short-notice/same-day allowed)
    - `allowBackdateBooking`: `false` (past dates blocked vs. past dates allowed)
  - Gracefully normalize any legacy `{ testingMode: true|false }` database row on read so existing deployments never break before an admin toggles a switch.
  - Enforce all three rules independently and consistently in Laravel (`StoreBookingRequest`), public booking forms (`booking-controller.js`), and the calendar availability modal (`calendar-view.js`, `calendar-controller.js`, `portal-controller.js`).
  - Always enforce Internal email domain validation (`@sic.edu.ph` / `@gmail.com`) in `RequesterAuthController`, `StoreBookingRequest`, and `booking-controller.js`.
  - Keep staff **Special Bookings** bypassing all three scheduling rules.
  - Remove all "Testing Mode" UI copy and active settings references from the Admin Dashboard, replacing them with clear production labels and specific audit log entries (`SETTINGS_BOOKING_POLICY_UPDATE`).
  - Rebuild `public/dist/` bundles and update seeder, SQL seed row, and PHPUnit feature tests.
- **Non-Goals:**
  - Configurable custom working hours (e.g., changing 8 AM–5 PM to custom times), custom advance-notice day counts, or automatic expiry timers (user selected Option 1: three simple ON/OFF switches).
  - Deleting or migrating historical `SETTINGS_TESTING_MODE_TOGGLE` rows already stored in `activity_logs` (they remain readable in the log viewer).
- **Anti-Goals:**
  - Relying only on browser validation without matching server-side enforcement in `StoreBookingRequest`.
  - Tripling `/api/settings/*` polling traffic on public pages by splitting into three separate setting keys.
  - Breaking existing tests when run outside 8 AM–5 PM Manila time (tests must freeze time deterministically where strict rules apply).

---

## 4. Constraints & Key Decisions

1. **Date Rule Interaction (exact matrix):**
   - `allowBackdateBooking = false`, `enforceAdvanceNotice = true` (strict default): past dates blocked (`startDate < today`), `today`..`today+2` blocked (`3-day notice`), `>= today+3` allowed.
   - `allowBackdateBooking = false`, `enforceAdvanceNotice = false`: past dates blocked, `>= today` allowed.
   - `allowBackdateBooking = true`, `enforceAdvanceNotice = true`: past dates (`< today`) allowed for late encoding, `today`..`today+2` blocked by 3-day notice, `>= today+3` allowed.
   - `allowBackdateBooking = true`, `enforceAdvanceNotice = false`: any date allowed.
2. **Backend API (`Setting`, `SettingController`, `StoreBookingRequest`, `RequesterAuthController`):**
   - Centralize normalization in `Setting::getBookingPolicy()` and `Setting::normalizeBookingPolicy(array $stored)`.
   - `GET /api/settings/system` returns `{ setting: { enforceWorkingHours, enforceAdvanceNotice, allowBackdateBooking } }`.
   - `PUT|PATCH /api/settings/system` (True Admin only) accepts partial or full updates of those three booleans (at least one required; non-booleans rejected with `422`), merges with current normalized state, and persists only the three clean keys.
   - `RequesterAuthController` and `StoreBookingRequest` always enforce `@sic.edu.ph` / `@gmail.com` for Internal requesters.
3. **Frontend & Admin UI:**
   - `dashboard.blade.php` + `admin.css` + `data-management-controller.js`: Full-width **Booking Policy Controls** card with an overall badge (`Standard Policy Active` / `Custom Policy Active`) and 3 accessible switch rows (`role="switch"`), live per-rule badges, instant save on click, toast feedback, and `SETTINGS_BOOKING_POLICY_UPDATE` activity log entries.
   - `api-client.js` & `settings-model.js`: Default `window.SIC_BOOKING_POLICY` to strict production values before first fetch; replace `setTestingMode` with `updateSystemPolicy(patch)`.
   - `booking-controller.js`: Dynamic `min` attribute updates on date inputs (`today+3`, `today`, or unrestricted when backdating is ON), inline rule-specific date error messages, and Manila-hour working-hours check when `enforceWorkingHours` is ON.
   - `calendar-view.js` + `calendar-controller.js` + `portal-controller.js`: Evaluate `isPast` using `!allowBackdateBooking` and `isTooClose` using `enforceAdvanceNotice`.
4. **Left to the Builder (Implementation Details):**
   - Exact CSS styling for the toggle switch and rule rows (matching the existing Navy/Gold/Off-White `.dm-*` tokens in `resources/css/admin.css`).
   - Exact test helper updates in `BookingLifecycleTest`, `CatalogSettingsAndAuditLogTest`, `RequesterAuthTest`, `SchemaAndSeederTest`, and `BladePagesAndZeroFirebaseTest`.
