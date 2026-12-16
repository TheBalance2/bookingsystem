# Booking Policy Controls Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the single Admin Dashboard "Testing Mode" switch with three independent production Booking Policy switches (**Working Hours Rule**, **3-Day Advance Notice Rule**, and **Backdate Booking**) enforced across Laravel, the public booking forms, calendars, audit logs, and tests.

**Architecture:** Keep the single `settings` row (`key = 'system'`) and `/api/settings/system` endpoint, upgrading its JSON payload to `{ enforceWorkingHours, enforceAdvanceNotice, allowBackdateBooking }` with strict production defaults (`true`, `true`, `false`) and legacy `{ testingMode }` read normalization. Enforce each flag independently in `StoreBookingRequest`, `booking-controller.js`, and `calendar-view.js`, always enforce Internal email domains (`@sic.edu.ph` / `@gmail.com`), and render one full-width **Booking Policy Controls** card (`dm-card-full`) with three instant `role="switch"` toggles in Section `01` of the Admin Dashboard.

**Tech Stack:** PHP 8.2 / Laravel 11, PHPUnit (`php artisan test`), Vanilla JS MVC, Blade, CSS (`resources/css/admin.css`), Node bundle script (`npm run build` -> `public/dist/`).

**Spec:** [docs/superpowers/specs/2026-12-16-booking-policy-controls-design.md](file:///c:/xampp/htdocs/bookingsystem/docs/superpowers/specs/2026-12-16-booking-policy-controls-design.md)

## Global Constraints

- Default booking policy is strict production: `enforceWorkingHours = true`, `enforceAdvanceNotice = true`, `allowBackdateBooking = false`.
- Legacy `{ testingMode: true|false }` database rows must normalize cleanly on read (`true` -> `false, false, true`; `false` -> `true, true, false`) and persist only the 3 clean keys on write.
- Internal email domain (`@sic.edu.ph` / `@gmail.com`) is always enforced for Internal registration and Internal bookings regardless of booking policy switches.
- Staff Special Bookings continue bypassing all three scheduling rules.
- Remove all "Testing Mode" wording from the Admin Dashboard UI, active settings API/model, and new audit logs; keep historical `SETTINGS_TESTING_MODE_TOGGLE` entries readable in the activity log viewer.
- Rebuild all 10 `public/dist/*.min.js` and `public/dist/*.min.css` bundles via `npm run build` after frontend/CSS edits, and run `graphify update .` after code changes.

## Review Focus

1. **Legacy DB row upgrade:** A deployed Hostinger database still holding `{"testingMode":true}` or `{"testingMode":false}` in `settings.key = 'system'` must return valid 3-flag booleans on `GET /api/settings/system` and cleanly drop `testingMode` on the first `PUT /api/settings/system`. *(Pinned in Task 1)*
2. **Partial update & empty/invalid payload rejection:** `PUT /api/settings/system` with one flag (e.g., `{"enforceAdvanceNotice": false}`) must preserve the other two flags, while `{}` or unknown-only payloads (e.g., `{"testingMode": false}`) or non-booleans (e.g., `{"enforceWorkingHours": ["bad"]}`) must fail with HTTP `422`. *(Pinned in Task 1)*
3. **Mixed date-rule matrix (`allowBackdateBooking = true` + `enforceAdvanceNotice = true`):** Past dates (`< today`) must be accepted, upcoming short-notice dates (`today`..`today+2`) must still be rejected with the 3-day notice error, and `>= today+3` must succeed; conversely, `allowBackdateBooking = false` + `enforceAdvanceNotice = false` must allow `today` while still rejecting past dates. *(Pinned in Task 2 & Task 3)*
4. **Always-on Internal email enforcement when all scheduling rules are relaxed:** Even when `enforceWorkingHours = false`, `enforceAdvanceNotice = false`, and `allowBackdateBooking = true`, an Internal requester using `@yahoo.com` or `@example.org` must still be rejected with `422` on both `/api/requester/register` and `/api/public/bookings`. *(Pinned in Task 2)*
5. **Time-of-day determinism & frontend-backend clock alignment:** `BookingLifecycleTest` must pass regardless of the real-world clock when `php artisan test` runs, and the browser working-hours check must evaluate `Asia/Manila` hour (not just arbitrary client timezone) so browser and Laravel agree. *(Pinned in Task 2 & Task 3)*

---

### Task 1: Backend Booking Policy Model, Settings API, Seeder & SQL Seed Row

**Files:**
- Modify: `app/Models/Setting.php`
- Modify: `app/Http/Controllers/SettingController.php`
- Modify: `database/seeders/SicDefaultDataSeeder.php:230-235`
- Modify: `database/sic_bookingsystem_hostinger.sql:435`
- Test: `tests/Feature/SchemaAndSeederTest.php`
- Test: `tests/Feature/CatalogSettingsAndAuditLogTest.php`

**Interfaces:**
- Consumes: Existing `settings` table (`key`, `value`, `updated_by_user_id`, `updated_at`) and `PUT|PATCH /api/settings/system` route (`EnsureTrueAdmin` middleware).
- Produces:
  - `Setting::DEFAULT_BOOKING_POLICY`: `['enforceWorkingHours' => true, 'enforceAdvanceNotice' => true, 'allowBackdateBooking' => false]`
  - `Setting::normalizeBookingPolicy(array $stored): array` returning the exact 3 boolean keys
  - `Setting::getBookingPolicy(): array` reading `'system'` and returning normalized policy
  - `GET /api/settings/system` -> `{ setting: { enforceWorkingHours: bool, enforceAdvanceNotice: bool, allowBackdateBooking: bool } }`
  - `PUT|PATCH /api/settings/system` accepting partial or full subset of those 3 booleans (at least 1 required, `422` otherwise)

- [ ] **Step 1: Update and expand failing tests in `tests/Feature/SchemaAndSeederTest.php` and `tests/Feature/CatalogSettingsAndAuditLogTest.php`**

In `tests/Feature/SchemaAndSeederTest.php`:
- Replace `$this->assertTrue(Setting::getValue('system')['testingMode']);` with assertions checking seeded strict defaults:
  ```php
  $this->assertSame([
      'enforceWorkingHours' => true,
      'enforceAdvanceNotice' => true,
      'allowBackdateBooking' => false,
  ], Setting::getValue('system'));
  $this->assertSame([
      'enforceWorkingHours' => true,
      'enforceAdvanceNotice' => true,
      'allowBackdateBooking' => false,
  ], Setting::getBookingPolicy());
  ```
- Replace the `Setting::putValue('system', ['testingMode' => false], ...)` check with saving `['enforceWorkingHours' => false, 'enforceAdvanceNotice' => true, 'allowBackdateBooking' => false]` and asserting `$savedSetting->value['enforceWorkingHours']` is `false`.

In `tests/Feature/CatalogSettingsAndAuditLogTest.php` (`test_settings_rbac_defaults_validation_and_persistence`):
- Assert `GET /api/settings/system` (both seeded and after `Setting::query()->delete()`) returns `setting.enforceWorkingHours === true`, `setting.enforceAdvanceNotice === true`, `setting.allowBackdateBooking === false`, and does not contain `setting.testingMode`.
- Assert legacy fallback: when `Setting::putValue('system', ['testingMode' => true])` exists in DB, `GET /api/settings/system` returns `enforceWorkingHours: false, enforceAdvanceNotice: false, allowBackdateBooking: true`; when `['testingMode' => false]`, it returns `true, true, false`.
- Assert unauthenticated `PUT /api/settings/system` returns `401` and FIC returns `403`.
- Assert Admin partial update `PUT /api/settings/system` with `['enforceWorkingHours' => false]` returns `200` with `enforceWorkingHours: false, enforceAdvanceNotice: true, allowBackdateBooking: false` (and drops legacy `testingMode` key from DB).
- Assert follow-up partial update `['allowBackdateBooking' => true]` preserves `enforceWorkingHours: false` and `enforceAdvanceNotice: true`.
- Assert invalid payloads return `422`: `[]`, `['testingMode' => false]`, `['enforceWorkingHours' => ['invalid']]`, `['enforceAdvanceNotice' => 'not-bool']`.

- [ ] **Step 2: Run targeted tests to verify they fail**

Run: `php artisan test --filter="SchemaAndSeederTest|test_settings_rbac_defaults_validation_and_persistence"`
Expected: FAIL because `Setting::getBookingPolicy()` does not exist and `/api/settings/system` still returns/validates `testingMode`.

- [ ] **Step 3: Implement `Setting::normalizeBookingPolicy` & `Setting::getBookingPolicy` in `app/Models/Setting.php`**

Add `public const DEFAULT_BOOKING_POLICY`, `public static function normalizeBookingPolicy(array $stored): array`, and `public static function getBookingPolicy(): array`:
- If none of `'enforceWorkingHours'`, `'enforceAdvanceNotice'`, `'allowBackdateBooking'` exist in `$stored` AND `array_key_exists('testingMode', $stored)`, map `(bool) $stored['testingMode']` to `false, false, true` (when `true`) or `true, true, false` (when `false`).
- Otherwise cast each present key to `bool` and default missing keys from `DEFAULT_BOOKING_POLICY`. Return only the 3 keys.

- [ ] **Step 4: Update `SettingController`, `SicDefaultDataSeeder`, and `database/sic_bookingsystem_hostinger.sql`**

- In `app/Http/Controllers/SettingController.php`:
  - `show('system')`: return `Setting::normalizeBookingPolicy($stored)`.
  - `defaultsFor('system')`: return `Setting::DEFAULT_BOOKING_POLICY`.
  - `updateSystem(Request $request)`: extract `enforceWorkingHours`, `enforceAdvanceNotice`, `allowBackdateBooking` (only keys present in `$request->all()`), reject if none of the 3 keys are present (`ValidationException` on `'policy'`), validate present keys strictly as boolean (`['boolean']` — rejecting non-boolean strings/arrays), merge into `Setting::getBookingPolicy()`, save via `Setting::putValue('system', $next, $request->user()?->id)`, and return `['setting' => $next]`.
- In `database/seeders/SicDefaultDataSeeder.php`: seed `'system'` with `Setting::DEFAULT_BOOKING_POLICY`.
- In `database/sic_bookingsystem_hostinger.sql` line 435: update the `'system'` seed value to `'{\"enforceWorkingHours\":true,\"enforceAdvanceNotice\":true,\"allowBackdateBooking\":false}'`.

- [ ] **Step 5: Run targeted tests to verify they pass**

Run: `php artisan test --filter="SchemaAndSeederTest|CatalogSettingsAndAuditLogTest"`
Expected: PASS (0 failures).

- [ ] **Step 6: Commit Task 1**

```bash
git add app/Models/Setting.php app/Http/Controllers/SettingController.php database/seeders/SicDefaultDataSeeder.php database/sic_bookingsystem_hostinger.sql tests/Feature/SchemaAndSeederTest.php tests/Feature/CatalogSettingsAndAuditLogTest.php
git commit -m "feat(settings): replace testingMode with independent booking policy flags"
```

---

### Task 2: Backend Independent Policy Enforcement & Always-On Internal Email Validation

**Files:**
- Modify: `app/Http/Requests/StoreBookingRequest.php:347-382`
- Modify: `app/Http/Controllers/RequesterAuthController.php:82-99`
- Test: `tests/Feature/BookingLifecycleTest.php`
- Test: `tests/Feature/RequesterAuthTest.php`

**Interfaces:**
- Consumes: `Setting::getBookingPolicy(): array` from Task 1.
- Produces:
  - Independent enforcement in `StoreBookingRequest::withValidator()` of `enforceWorkingHours`, `allowBackdateBooking`, and `enforceAdvanceNotice` for non-special bookings.
  - Always-on `@sic.edu.ph` / `@gmail.com` enforcement for Internal requesters in both `StoreBookingRequest` and `RequesterAuthController`.

- [ ] **Step 1: Update and add failing tests in `tests/Feature/BookingLifecycleTest.php` and `tests/Feature/RequesterAuthTest.php`**

In `tests/Feature/BookingLifecycleTest.php`:
- In `setUp()`, freeze time to `$this->travelTo(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Manila'));` so all tests run deterministically inside Manila working hours and 10+ days before `2026-12-20`.
- Update `test_production_testing_mode_false_enforces_manila_hours_advance_notice_and_internal_email_domain` (rename to `test_booking_policy_rules_are_enforced_independently_and_internal_email_is_always_enforced`) to verify:
  1. Strict defaults (`true, true, false`): rejects `07:59` and `17:00` Asia/Manila (`422`), rejects past date `2026-12-09` (`422`), rejects `< 3` days `2026-12-12` (`422`), accepts `+3` days `2026-12-13` (`201`), rejects non-`@sic.edu.ph`/`@gmail.com` Internal email (`422`), and Special Booking still bypasses all three rules at `22:00` for same-day/past dates (`201`).
  2. Working hours OFF (`enforceWorkingHours: false, enforceAdvanceNotice: true, allowBackdateBooking: false`) at `22:00` Asia/Manila: accepts `+3` day booking (`201`), still rejects `< 3` days (`422`) and past date (`422`).
  3. 3-day notice OFF (`enforceWorkingHours: true, enforceAdvanceNotice: false, allowBackdateBooking: false`) at `10:00` Asia/Manila: accepts today `2026-12-10` (`201`) and tomorrow `2026-12-11` (`201`), still rejects past date `2026-12-09` (`422`) and off-hours `18:00` (`422`).
  4. Backdate ON + 3-day notice ON (`enforceWorkingHours: true, enforceAdvanceNotice: true, allowBackdateBooking: true`) at `10:00` Asia/Manila: accepts past date `2026-12-08` (`201`), still rejects upcoming short-notice `2026-12-11` (`422`).
  5. All three relaxed (`false, false, true`): accepts off-hours past date (`201`), while non-`@sic.edu.ph`/`@gmail.com` Internal booking STILL returns `422` on `email`.

In `tests/Feature/RequesterAuthTest.php`:
- Remove `Setting::putValue('system', ['testingMode' => false])` and replace the old `testingMode === true` arbitrary-domain assertion at lines 210–221 with an assertion verifying that even when all three booking policy flags are relaxed (`enforceWorkingHours: false, enforceAdvanceNotice: false, allowBackdateBooking: true`), Internal registration with `tester@yahoo.com` STILL returns `422` with validation error on `email`.

- [ ] **Step 2: Run targeted tests to verify they fail**

Run: `php artisan test --filter="BookingLifecycleTest|RequesterAuthTest"`
Expected: FAIL because `StoreBookingRequest` and `RequesterAuthController` still check `testingMode`.

- [ ] **Step 3: Implement independent rule enforcement in `app/Http/Requests/StoreBookingRequest.php` and always-on email check in `app/Http/Controllers/RequesterAuthController.php`**

- In `app/Http/Requests/StoreBookingRequest.php` (lines 347–382):
  - Always enforce `@sic.edu.ph` / `@gmail.com` when `$userType === 'Internal'`.
  - When `! $this->isSpecialBookingRequest()`, fetch `$policy = Setting::getBookingPolicy();`, compute `$nowManila = now('Asia/Manila')`:
    - If `$policy['enforceWorkingHours']` and `($hour < 8 || $hour >= 17)` -> add `startTime` error `'Bookings can only be submitted during working hours (8:00 AM - 5:00 PM Asia/Manila).'`.
    - For `$data['startDate']`:
      - If `! $policy['allowBackdateBooking'] && $data['startDate'] < $todayManila` -> add `startDate` error `'Start date cannot be in the past.'`.
      - Elseif `$policy['enforceAdvanceNotice'] && $data['startDate'] >= $todayManila && $data['startDate'] < $minNoticeDate` -> add `startDate` error `'Reservations must be submitted at least 3 days in advance.'`.
- In `app/Http/Controllers/RequesterAuthController.php` (lines 82–99):
  - Remove `$testingMode` lookup and always reject Internal registrations whose email fails `/^[^\s@]+@(sic\.edu\.ph|gmail\.com)$/i`.

- [ ] **Step 4: Run targeted tests to verify they pass**

Run: `php artisan test --filter="BookingLifecycleTest|RequesterAuthTest"`
Expected: PASS (0 failures).

- [ ] **Step 5: Commit Task 2**

```bash
git add app/Http/Requests/StoreBookingRequest.php app/Http/Controllers/RequesterAuthController.php tests/Feature/BookingLifecycleTest.php tests/Feature/RequesterAuthTest.php
git commit -m "feat(booking): enforce working hours, 3-day notice, and backdating independently"
```

---

### Task 3: Frontend Policy Model, Booking Forms & Calendar Enforcement

**Files:**
- Modify: `resources/js/core/api-client.js:25-32`
- Modify: `resources/js/models/settings-model.js:46-89`
- Modify: `resources/js/controllers/booking-controller.js`
- Modify: `resources/js/controllers/calendar-controller.js`
- Modify: `resources/js/controllers/portal-controller.js`
- Modify: `resources/js/views/calendar-view.js:280-383`

**Interfaces:**
- Consumes: `GET /api/settings/system` and `PUT /api/settings/system` from Task 1.
- Produces:
  - `window.SIC_BOOKING_POLICY = { enforceWorkingHours: true, enforceAdvanceNotice: true, allowBackdateBooking: false }`
  - `SettingsModel.DEFAULT_BOOKING_POLICY`
  - `SettingsModel.normalizeBookingPolicy(raw)` -> `{ enforceWorkingHours: boolean, enforceAdvanceNotice: boolean, allowBackdateBooking: boolean }`
  - `SettingsModel.getSystemConfig()` -> `{ enforceWorkingHours, enforceAdvanceNotice, allowBackdateBooking, updatedAt }`
  - `SettingsModel.updateSystemPolicy(patch)` -> calls `PUT /api/settings/system`, updates `window.SIC_BOOKING_POLICY`, invalidates `'settings-system'`, returns normalized policy.
  - `CalendarView.renderDateAvailabilityModal(dateStr, allApprovedBookings, activeFacilities, colorMap, bookingPolicy)`

- [ ] **Step 1: Update `resources/js/core/api-client.js` and `resources/js/models/settings-model.js`**

- In `resources/js/core/api-client.js`: replace `window.SIC_TESTING_MODE = true` with `window.SIC_BOOKING_POLICY = { enforceWorkingHours: true, enforceAdvanceNotice: true, allowBackdateBooking: false }`.
- In `resources/js/models/settings-model.js`:
  - Add `DEFAULT_BOOKING_POLICY` and `normalizeBookingPolicy(d)` (handling partial keys + legacy `testingMode` fallback cleanly).
  - Update `getSystemConfig()` to normalize `res.setting`, update `window.SIC_BOOKING_POLICY`, and return `{ ...policy, updatedAt: d.updatedAt || null }`.
  - Replace `setTestingMode` with `updateSystemPolicy(patch)` sending only valid boolean keys from `['enforceWorkingHours', 'enforceAdvanceNotice', 'allowBackdateBooking']` to `ApiClient.put('/api/settings/system', payload)`, updating `window.SIC_BOOKING_POLICY`, invalidating `'settings-system'`, and returning the normalized policy.

- [ ] **Step 2: Update `resources/js/controllers/booking-controller.js` for independent policy enforcement**

- Replace `TESTING_MODE` with `let bookingPolicy = SettingsModel.normalizeBookingPolicy(window.SIC_BOOKING_POLICY)` synced in `SettingsModel.listenSystemConfig(cfg => { bookingPolicy = SettingsModel.normalizeBookingPolicy(cfg); applyDateRangeMinConstraints(...); })`.
- Add helper `getManilaHour()` using `Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', hour: '2-digit', hourCycle: 'h23' })` with fallback to `new Date().getHours()`.
- Add `getStartDateError(dateStr)` using live `today` and `today + 3` dates:
  - Missing -> `'Please select a start date'`
  - `!bookingPolicy.allowBackdateBooking && parsed < today` -> `'Start date cannot be in the past'`
  - `bookingPolicy.enforceAdvanceNotice && parsed >= today && parsed < minNoticeDate` -> `'Please select a start date at least 3 days in the future'`
  - Otherwise `null`.
- Update `applyDateRangeMinConstraints(startId, endId)` and `linkDateRange` to compute `todayStr` and `minNoticeStr` dynamically:
  - `bookingPolicy.allowBackdateBooking === true` -> remove `min` on `startEl` (so past dates remain selectable); set `endEl.min = startEl.value` if chosen else remove `min`.
  - `bookingPolicy.allowBackdateBooking === false && bookingPolicy.enforceAdvanceNotice === true` -> `min = minNoticeStr` (`today + 3`).
  - `bookingPolicy.allowBackdateBooking === false && bookingPolicy.enforceAdvanceNotice === false` -> `min = todayStr`.
- Update working-hours submit guards (Internal & External) to check `if (bookingPolicy.enforceWorkingHours && (currentHour < 8 || currentHour >= 17))` with alert `'Bookings can only be submitted during working hours (8:00 AM - 5:00 PM PHT).'`.
- Always enforce `Utils.isAllowedInternalEmail(val)` on Internal email live-clear, Internal submit validation, and Internal requester registration (`@sic.edu.ph` / `@gmail.com`).

- [ ] **Step 3: Update `calendar-controller.js`, `portal-controller.js`, and `calendar-view.js`**

- In `calendar-controller.js` and `portal-controller.js`: replace `let testingMode` with `let bookingPolicy = ...` normalized via `SettingsModel.normalizeBookingPolicy(...)`, synced via `SettingsModel.listenSystemConfig`, and passed to `CalendarView.renderDateAvailabilityModal(..., bookingPolicy)`.
- In `calendar-view.js` (`renderDateAvailabilityModal`): accept `bookingPolicy` object (normalizing safely if omitted), compute:
  - `const isPast = !allowBackdateBooking && (dateObj < today);`
  - `const isTooClose = enforceAdvanceNotice && (dateObj >= today && dateObj < minDate);`
  keeping all existing status labels (`Past Date`, `Unavailable (3-day notice required)`, `Available All Day`, `Partially Available`) accurate for every flag combination.

- [ ] **Step 4: Syntax-check all modified JS files**

Run: `node --check resources/js/core/api-client.js; node --check resources/js/models/settings-model.js; node --check resources/js/controllers/booking-controller.js; node --check resources/js/controllers/calendar-controller.js; node --check resources/js/controllers/portal-controller.js; node --check resources/js/views/calendar-view.js`
Expected: All exit with code `0` and zero syntax errors.

- [ ] **Step 5: Commit Task 3**

```bash
git add resources/js/core/api-client.js resources/js/models/settings-model.js resources/js/controllers/booking-controller.js resources/js/controllers/calendar-controller.js resources/js/controllers/portal-controller.js resources/js/views/calendar-view.js
git commit -m "feat(frontend): enforce booking policy rules independently in forms and calendars"
```

---

### Task 4: Admin Dashboard Booking Policy Controls UI, Styles, Activity Logs, Dist Build & Full Verification

**Files:**
- Modify: `resources/views/dashboard.blade.php:1295-1346`
- Modify: `resources/css/admin.css`
- Modify: `resources/js/controllers/data-management-controller.js:1445-1509`
- Modify: `resources/js/controllers/activity-log-controller.js`
- Modify: `tests/Feature/BladePagesAndZeroFirebaseTest.php`
- Rebuild: `public/dist/*.min.js`, `public/dist/*.min.css`

**Interfaces:**
- Consumes: `SettingsModel.listenSystemConfig`, `SettingsModel.updateSystemPolicy`, `SettingsModel.normalizeBookingPolicy` from Task 3.
- Produces:
  - Admin Dashboard Section `01` full-width card `#bookingPolicyCard` with:
    - Summary badge `#bookingPolicySummaryBadge` (`Standard Policy Active` when `true, true, false`; `Custom Policy Active` otherwise)
    - Three `role="switch"` toggle buttons (`#toggleWorkingHoursRule`, `#toggleAdvanceNoticeRule`, `#toggleBackdateBooking`) with live status badges (`#workingHoursStatusBadge`, `#advanceNoticeStatusBadge`, `#backdateBookingStatusBadge`) and per-rule descriptions
  - Activity log action `SETTINGS_BOOKING_POLICY_UPDATE` rendered clearly in `activity-log-controller.js` (while legacy `SETTINGS_TESTING_MODE_TOGGLE` rows remain readable)

- [ ] **Step 1: Add failing UI assertions in `tests/Feature/BladePagesAndZeroFirebaseTest.php`**

In `test_blade_views_contain_expected_ui_elements_and_omit_legacy_firebase_controls()`:
- Assert `$dashboardHtml` contains `id="bookingPolicyCard"`, `id="bookingPolicySummaryBadge"`, `id="toggleWorkingHoursRule"`, `id="toggleAdvanceNoticeRule"`, and `id="toggleBackdateBooking"`.
- Assert `$dashboardHtml` does NOT contain `Testing Mode` (case-insensitive), `toggleTestingModeBtn`, or `settings/system.testingMode`.
- In `test_email_service_extracts_pdf_data_uri_string_and_activity_log_controller_supports_requesters_and_direct_resets()`: assert `$activityLogJs` contains `SETTINGS_BOOKING_POLICY_UPDATE`.

- [ ] **Step 2: Run `BladePagesAndZeroFirebaseTest` to verify it fails**

Run: `php artisan test --filter="BladePagesAndZeroFirebaseTest"`
Expected: FAIL because `dashboard.blade.php` still renders `Testing Mode` and `toggleTestingModeBtn`.

- [ ] **Step 3: Implement the Booking Policy Controls UI in `dashboard.blade.php`, CSS in `admin.css`, controller logic in `data-management-controller.js`, and log formatter in `activity-log-controller.js`**

- In `resources/views/dashboard.blade.php` (lines 1295–1346):
  - Update page subtitle to: `Manage public booking scheduling policies, export or restore reservation backups, and perform yearly archiving and denied-booking cleanup.`
  - Section `01`: heading `Scheduling & Booking Policy Controls`, description `Independently manage working hours, 3-day advance notice, and backdate booking rules for public reservations.`
  - Replace the single `.dm-grid` Testing Mode card with one `<section class="dm-card dm-card-full" id="bookingPolicyCard" aria-labelledby="dmTitleBookingPolicy">` containing:
    - Header: icon + `Booking Policy Controls` + `#bookingPolicySummaryBadge` + subtitle `Applied immediately to the public booking form, availability calendars, and server validation. Staff Special Bookings always bypass these rules.`
    - Body: `.dm-policy-list` with 3 `.dm-policy-row` items:
      1. **Working Hours Rule (8:00 AM – 5:00 PM PHT)** — badge `#workingHoursStatusBadge` (`Enforced` / `24/7 Open`), description, switch `#toggleWorkingHoursRule` (`role="switch"`, `data-policy-key="enforceWorkingHours"`).
      2. **3-Day Advance Notice Rule** — badge `#advanceNoticeStatusBadge` (`Enforced` / `Rule Lifted`), description, switch `#toggleAdvanceNoticeRule` (`role="switch"`, `data-policy-key="enforceAdvanceNotice"`).
      3. **Backdate Booking (Past Dates)** — badge `#backdateBookingStatusBadge` (`Blocked` / `Allowed`), description, switch `#toggleBackdateBooking` (`role="switch"`, `data-policy-key="allowBackdateBooking"`).
    - Footer: `Changes apply immediately across all clients` + `Special Bookings always bypass these rules`.
- In `resources/css/admin.css`: add clean `.dm-policy-list`, `.dm-policy-row`, `.dm-policy-meta`, `.dm-policy-controls`, and accessible `.dm-switch` / `.dm-switch-thumb` styles matching existing `--navy`, `--gold`, `--success`, `--warning-light`, `--gray-200` tokens, plus mobile stacking rules inside the `@media` responsive block.
- In `resources/js/controllers/data-management-controller.js`:
  - Replace the Testing Mode switch block with `renderBookingPolicyUi(policy)` and a shared click handler for the 3 toggle buttons:
    - Guard with `Session.requireAdmin('update booking policy controls')`.
    - Disable clicked button while awaiting `SettingsModel.updateSystemPolicy({ [key]: nextVal })`.
    - Re-render from returned server state, log `SETTINGS_BOOKING_POLICY_UPDATE` to `ActivityLogModel` with `{ rule: ruleLabel, enabled: nextVal, ...updatedPolicy }`, and display a clear toast naming the exact rule and new behavior.
    - On error, revert UI to previous state and show error toast.
- In `resources/js/controllers/activity-log-controller.js`:
  - Add `SETTINGS_BOOKING_POLICY_UPDATE: { label: 'Updated Booking Policy', badge: 'pending' }` to `ACTION_META`.
  - Add friendly key labels for `rule`, `enabled`, `enforceWorkingHours`, `enforceAdvanceNotice`, `allowBackdateBooking`.
  - Add a clean `case 'SETTINGS_BOOKING_POLICY_UPDATE':` summary formatter (e.g., `"Disabled 3-Day Advance Notice Rule (short-notice bookings allowed)"`).
  - Keep `SETTINGS_TESTING_MODE_TOGGLE` intact so existing legacy log rows still render nicely.

- [ ] **Step 4: Syntax-check modified JS, rebuild production bundles, and run the entire test suite**

Run:
1. `node --check resources/js/controllers/data-management-controller.js; node --check resources/js/controllers/activity-log-controller.js`
2. `npm run build`
3. `php artisan test`
4. `graphify update .`

Expected: All JS syntax checks pass, all 10 `public/dist/` bundles rebuild cleanly, `php artisan test` passes with 0 failures, and graphify updates cleanly.

- [ ] **Step 5: Commit Task 4 (and design/plan docs)**

```bash
git add resources/views/dashboard.blade.php resources/css/admin.css resources/js/controllers/data-management-controller.js resources/js/controllers/activity-log-controller.js public/dist tests/Feature/BladePagesAndZeroFirebaseTest.php docs/superpowers/specs/2026-12-16-booking-policy-controls-design.md docs/superpowers/plans/2026-12-16-booking-policy-controls.md
git commit -m "feat(admin): replace Testing Mode UI with independent Booking Policy Controls"
```
