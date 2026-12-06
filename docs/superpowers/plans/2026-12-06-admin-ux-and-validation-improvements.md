# Admin UX & Validation Improvements Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Deliver five usability, validation, and auditability upgrades across the public pages and Admin/FIC dashboard: required facility fields (except Photos), split staff account names with `N/A` middle initial + Philippine 11-digit `09XXXXXXXXX` mobile validation, `"FIC and Admin Portal"` branding on portal links/login, plain-English Activity Log Details (UI + Excel), and a Notifications `"Read All"` action alongside `"Clear"`.

**Architecture:** All changes preserve the existing Vanilla JS MVC (`js/core`, `js/models`, `js/views`, `js/controllers`, `js/services`) and static HTML structure, compiling into `dist/*.min.js` and `dist/*.min.css` via `scripts/build-prod.js`. No Firestore security rule changes are needed because `users/{uid}` and `facilities/{facilityId}` already permit the additional structured fields (`lastName`, `firstName`, `middleInitial`). Automated Node `vm` unit tests in `scripts/tests/test-admin-ux-improvements.js` (blocked from HTTP by `.htaccess`) verify every module in isolation before building production bundles.

**Tech Stack:** Vanilla JavaScript (ES6+ IIFE modules), HTML5, CSS3, Firebase Auth/Firestore v10 compat, SheetJS (XLSX), Node.js (`scripts/build-prod.js` + `node --check` + `vm` test runner), Graphify CLI.

**Spec:** Approved user specification & Q&A decisions from conversation on 2026-12-06 (inline in Global Constraints below).

## Global Constraints

- **Facility Validation:** On both **Add Facility** and **Edit Facility**, require `facName`, `facDescription`, `facCapacity`, `facStatus`, `facVisibility`, and at least 1 entry in `currentAmenities`; keep Facility Photos (`currentImages`) optional.
- **Staff Account Names & Phone:** Replace single Full Name input with 3 separated inputs (**Last Name***, **First Name***, **Middle Initial** optional defaulting to `N/A`) formatted via `Utils.formatCombinedName(lastName, firstName, middleInitial)` as `"Last, First M."` (omitting `N/A` in display name while persisting `middleInitial: 'N/A'`), and enforce Philippine mobile format `/^09\d{9}$/` (`Utils.isValidPhMobile`, `maxlength="11"`, digits-only) across **Add Account**, **Edit Account**, and **Register Existing Firebase Login** modals.
- **Portal Naming:** Rename `"Admin Portal"` footer links on `index.html` and `booking.html` to `"FIC and Admin Portal"`, and update `admin.html` `<p class="login-subtitle">` to `"FIC and Admin Portal"`.
- **Activity Logs Details:** Render human-readable plain-English sentences for every action in `ActivityLogController.formatDetailsSummary(logItem)` (used identically in the Activity Logs table and Excel export). Never expose raw camelCase keys (`fullName`, `maxQty`, `nextSequence`) or raw internal slugs (`facility_incharge`, `idle_timeout`, `both`).
- **Notifications Actions:** Add `#notifReadAllBtn` (`Read All`) next to `#notifClearBtn` (`Clear`) in `#notifDropdown`. Show `Read All` only when `getUnreadCount() > 0`; clicking `Read All` calls `markAllRead()` (clears badge and unread styling while keeping history items visible), while `Clear` continues calling `clearHistory()` (removes all items).
- **Build & Graph Integrity:** Rebuild all 8 production bundles (`npm run build`), bump cache-busting query strings (`?v=27` on `booking.html` and `dashboard.html`, `?v=22` on `index.html`, `?v=20` on `admin.html`), pass all `node --check` and automated regression suites, and run `graphify update .`.

## Review Focus

1. **Facility amenity typed without pressing Enter:** User types `"Aircon"` into `#amenityInput` and clicks **Save Facility** without pressing Enter/comma — controller must flush `#amenityInput` into `currentAmenities` *before* checking `currentAmenities.length === 0` so valid input is not falsely rejected. *(Pinned in Task 1)*
2. **Editing legacy staff accounts that only store `fullName`:** Existing Firestore `users/{uid}` docs like `"CHRISTIAN JAY A. PANCHACALA"` or `"JOHN PAUL LEONES"` (no separate `lastName`/`firstName`/`middleInitial` fields) must pre-fill all 3 Edit Account inputs cleanly via `Utils.parseFullNameParts(fullName)` with `middleInitial` defaulting to `'N/A'`. *(Pinned in Task 2)*
3. **Blank or lowercase `"n/a"` Middle Initial on staff accounts:** Leaving Middle Initial empty or typing `"n/a"` / `"NA"` / `"-"` must store `middleInitial: 'N/A'` and build `fullName: "Santos, Maria"` (never `"Santos, Maria N/A."`). *(Pinned in Task 2)*
4. **Non-PH or wrong-length Contact Number on staff accounts:** Submitting `08171234567`, `0917123456` (10 digits), `091712345678` (12 digits), or `639171234567` must be blocked on Add Account, Edit Account, and Register Existing Login with an explicit `"09XXXXXXXXX (11 digits)"` message. *(Pinned in Task 2)*
5. **Legacy or unknown Activity Log `details` objects:** Existing Firestore `AUTH_LOGIN` / `AUTH_LOGOUT` logs (with `{ role: 'facility_incharge', fullName: '...' }` or `{ reason: 'idle_timeout' }`) and unrecognized future action payloads must format into readable English without leaking `facility_incharge`, `idle_timeout`, `fullName`, or raw JSON/camelCase keys. *(Pinned in Task 4)*

---

## File Structure

| File | Responsibility in This Plan |
|---|---|
| `scripts/tests/test-admin-ux-improvements.js` *(Create)* | Unit tests covering Tasks 1–5 (facility validation, name parsing/account validation, portal copy, plain-English log formatter, notification `Read All` + `Clear`) |
| `js/core/utils.js` *(Modify)* | Add `Utils.parseFullNameParts(fullName)` for legacy account name splitting |
| `js/models/user-model.js` *(Modify)* | Normalize and persist `lastName`, `firstName`, `middleInitial` alongside `fullName` on `users/{uid}` |
| `js/controllers/facility-controller.js` *(Modify)* | Validate `name`, `description`, `capacity`, `status`, `visibility`, and flushed `currentAmenities.length >= 1` on Add & Edit Facility (Photos optional) |
| `js/controllers/account-controller.js` *(Modify)* | Wire split name fields + default `N/A` M.I. + `Utils.isValidPhMobile` on Create, Edit, and Register Existing Login modals |
| `js/controllers/activity-log-controller.js` *(Modify)* | Replace `formatDetailsSummary(logItem)` with action-aware plain-English sentence builder + humanizer fallback; expose `formatDetailsSummary` on `window.ActivityLogController` |
| `js/services/notification-service.js` *(Modify)* | Wire `#notifReadAllBtn` visibility (`getUnreadCount() > 0`) and click handler (`markAllRead()`) while keeping `#notifClearBtn` (`clearHistory()`) |
| `dashboard.html` *(Modify)* | Required markers/attributes in `#facilityModal`; split name inputs + `maxlength="11"` phone inputs in `#accountModal` and `#registerExistingModal`; `#notifReadAllBtn` in `#notifDropdown`; bump `?v=27` |
| `css/admin.css` *(Modify)* | Styling for `.notif-action-btn.read-all` hover state |
| `index.html`, `booking.html`, `admin.html` *(Modify)* | Update portal link text / login subtitle to `"FIC and Admin Portal"`; bump cache versions |
| `dist/*.min.js`, `dist/*.min.css` *(Rebuild)* | Compiled production bundles via `npm run build` |
| `SYSTEM_TECHNICAL_GUIDE.md` *(Modify)* | Document split staff account validation and plain-English activity logs |

---

### Task 1: Require All Facility Fields Except Photos (Add & Edit)

**Files:**
- Modify: `dashboard.html:1844-1895`
- Modify: `js/controllers/facility-controller.js:228-265`
- Test: `scripts/tests/test-admin-ux-improvements.js`

**Interfaces:**
- Consumes: `FacilityModel.save(editingId, data, images, nextOrder)`
- Produces: Required validation on `#facilityForm` submit requiring non-empty `facName`, `facDescription`, `facCapacity`, `facStatus`, `facVisibility`, and `currentAmenities.length >= 1` (after flushing `#amenityInput`), while allowing `currentImages.length === 0`.

- [ ] **Step 1: Create `scripts/tests/test-admin-ux-improvements.js` with failing Task 1 tests**

Add a `testFacilityValidation()` block that loads `js/controllers/facility-controller.js` into a Node `vm` sandbox with mocked `#facilityForm`, `#facName`, `#facDescription`, `#facCapacity`, `#facStatus`, `#facVisibility`, `#amenityInput`, and `FacilityModel.save`, asserting:
1. Submitting with empty `facDescription` triggers `alert` containing `"description"` and does NOT call `FacilityModel.save`.
2. Submitting with empty `facCapacity` triggers `alert` containing `"capacity"` and does NOT call `FacilityModel.save`.
3. Submitting with empty `currentAmenities` and empty `amenityInput` triggers `alert` containing `"amenity"` and does NOT call `FacilityModel.save`.
4. Typing `"Aircon, Projector"` directly into `#amenityInput` without pressing Enter and submitting (with 0 photos) flushes both amenities and calls `FacilityModel.save` once with `amenities: ['Aircon', 'Projector']` and `images: []`.
5. Editing an existing facility with missing capacity or amenities is also blocked (same validation applies to Add & Edit).

- [ ] **Step 2: Run test to verify Task 1 fails**

Run: `node scripts/tests/test-admin-ux-improvements.js`
Expected: FAIL — `FacilityModel.save` is called even when description, capacity, or amenities are empty.

- [ ] **Step 3: Update `#facilityModal` markup in `dashboard.html:1844-1895`**

Add `<span class="required">*</span>` and `required` attributes to `#facDescription`, `#facCapacity`, `#facStatus`, `#facVisibility`, and `<span class="required">*</span>` to the `Amenities & Features` label. Keep `Facility Photos` labeled with `(Optional)` (e.g. `Facility Photos <span style="font-weight:400; color:var(--gray-400);">(Optional)</span>`).

- [ ] **Step 4: Enforce required field checks in `js/controllers/facility-controller.js:228-265`**

In the `facilityForm` `submit` handler:
1. Flush any leftover text in `amenityInput` into `currentAmenities` *first* (before checking amenities count, covering Review Focus #1).
2. Validate in order and `alert` + focus the offending element before returning:
   - `!name` -> `'Please enter a facility name.'`
   - `!description` -> `'Please enter a facility description.'`
   - `!capacity` -> `'Please enter the facility capacity.'`
   - `!status` -> `'Please select a facility status.'`
   - `!visibility` -> `'Please select where this facility appears in the booking forms.'`
   - `currentAmenities.length === 0` -> `'Please add at least one amenity or feature.'`
3. Do NOT require `currentImages.length > 0`.

- [ ] **Step 5: Run test to verify Task 1 passes**

Run: `node scripts/tests/test-admin-ux-improvements.js`
Expected: PASS (`TASK_1_FACILITY_VALIDATION_PASSED`).

- [ ] **Step 6: Commit Task 1**

```powershell
git add dashboard.html js/controllers/facility-controller.js scripts/tests/test-admin-ux-improvements.js
git commit -m "feat: require all facility fields except photos on add and edit"
```

---

### Task 2: Split Staff Account Names (Last, First, M.I. Default `N/A`) & PH Mobile Validation (`09XXXXXXXXX`)

**Files:**
- Modify: `js/core/utils.js:166-198,340-379`
- Modify: `js/models/user-model.js:14-30,97-143`
- Modify: `dashboard.html:2204-2335`
- Modify: `js/controllers/account-controller.js:26-74,178-410`
- Test: `scripts/tests/test-admin-ux-improvements.js`

**Interfaces:**
- Consumes: `Utils.formatCombinedName(lastName, firstName, middleInitial)`, `Utils.orNA(value)`, `Utils.isValidPhMobile(str)`, `Utils.stripNonDigitsInput(el)`
- Produces:
  - `Utils.parseFullNameParts(fullName: string) -> { lastName: string, firstName: string, middleInitial: string }`
  - `UserModel.normalizeProfile(id, data)` returning `{ ..., lastName, firstName, middleInitial, fullName }`
  - `UserModel.createProfile(uid, payload)` & `UserModel.update(uid, payload)` persisting `lastName`, `firstName`, `middleInitial` (`'N/A'` when blank/NA), and `fullName` (`"Last, First M."`, omitting `N/A`)
  - DOM IDs in `#accountModal`: `#accLastName`, `#accFirstName`, `#accMiddleInitial`, `#accContact` (`maxlength="11"`)
  - DOM IDs in `#registerExistingModal`: `#regLastName`, `#regFirstName`, `#regMiddleInitial`, `#regContact` (`maxlength="11"`)

- [ ] **Step 1: Add failing Task 2 tests to `scripts/tests/test-admin-ux-improvements.js`**

Add `testAccountNamesAndPhone()` assertions:
1. `Utils.parseFullNameParts('Dela Cruz, Juan P.')` -> `{ lastName: 'Dela Cruz', firstName: 'Juan', middleInitial: 'P' }`.
2. `Utils.parseFullNameParts('Santos, Maria')` -> `{ lastName: 'Santos', firstName: 'Maria', middleInitial: 'N/A' }`.
3. `Utils.parseFullNameParts('CHRISTIAN JAY A. PANCHACALA')` -> `{ lastName: 'PANCHACALA', firstName: 'CHRISTIAN JAY', middleInitial: 'A' }`.
4. `Utils.parseFullNameParts('JOHN PAUL LEONES')` -> `{ lastName: 'LEONES', firstName: 'JOHN PAUL', middleInitial: 'N/A' }`.
5. `UserModel.createProfile` with `{ lastName: 'Santos', firstName: 'Maria', middleInitial: '' }` stores `middleInitial: 'N/A'` and `fullName: 'Santos, Maria'`; with `middleInitial: 'p'` stores `middleInitial: 'P'` and `fullName: 'Santos, Maria P.'`.
6. Submitting `#accountForm` (Create or Edit) or `#registerExistingForm` with invalid phones (`'08171234567'`, `'0917123456'`, `'091712345678'`, `'639171234567'`) triggers `alert` mentioning `'09'` and `'11'` and blocks save.
7. Submitting `#accountForm` with `{ lastName: 'Reyes', firstName: 'Ana', middleInitial: 'n/a', contact: '09171234567' }` saves `fullName: 'Reyes, Ana'`, `middleInitial: 'N/A'`, `contactNumber: '09171234567'`.
8. Calling `window.editAccount(legacyUid)` on a user with only `fullName: 'CHRISTIAN JAY A. PANCHACALA'` pre-fills `#accLastName = 'PANCHACALA'`, `#accFirstName = 'CHRISTIAN JAY'`, `#accMiddleInitial = 'A'`.

- [ ] **Step 2: Run test to verify Task 2 fails**

Run: `node scripts/tests/test-admin-ux-improvements.js`
Expected: FAIL — `Utils.parseFullNameParts is not a function`.

- [ ] **Step 3: Add `Utils.parseFullNameParts(fullName)` in `js/core/utils.js`**

Implement `parseFullNameParts(fullName)` right below `formatCombinedName`:
- Trim input; empty returns `{ lastName: '', firstName: '', middleInitial: 'N/A' }`.
- If input contains `,`: split on first comma -> `lastName` on left; on right, tokenize by whitespace, if last token matches `/^[A-Za-z]\.?$/` (or `/^N\/?A$/i` ignored), extract `middleInitial` (uppercased without trailing `.`) and join remaining tokens as `firstName`.
- If no comma: tokenize by whitespace; 1 token -> `lastName`; 2 tokens -> `firstName = tokens[0]`, `lastName = tokens[1]`; 3+ tokens -> find rightmost token matching `/^[A-Za-z]\.?$/` at index `1..len-2` to split `firstName | middleInitial | lastName`, else `lastName = tokens[len-1]`, `firstName = tokens.slice(0, -1).join(' ')`.
- Normalize `middleInitial` via `orNA(mi)` (stripping trailing `.` first so `'A.'` becomes `'A'`, blank/NA becomes `'N/A'`).
- Export `parseFullNameParts` on `window.Utils`.

- [ ] **Step 4: Update `js/models/user-model.js` to store and normalize split name fields**

In `normalizeProfile(id, data)`, `createProfile(uid, payload)`, and `update(uid, payload)`:
- When `lastName` or `firstName` is supplied, normalize `lastName = String(payload.lastName || '').trim()`, `firstName = String(payload.firstName || '').trim()`, `middleInitial = Utils.orNA(String(payload.middleInitial || '').replace(/\.+$/, ''))`, and compute `fullName = Utils.formatCombinedName(lastName, firstName, middleInitial)`.
- In `normalizeProfile`, if `data.lastName` / `data.firstName` are missing on legacy docs, derive them lazily via `Utils.parseFullNameParts(data.fullName)` so consumers always receive consistent `{ lastName, firstName, middleInitial, fullName }`.

- [ ] **Step 5: Update `#accountModal` and `#registerExistingModal` in `dashboard.html:2204-2335`**

In both modals:
- Replace single `accFullName` / `regFullName` with a 3-column grid (`grid-template-columns: 1fr 1fr 110px; gap: var(--space-sm);` or responsive `.form-grid`):
  - **Last Name*** (`#accLastName` / `#regLastName`, `placeholder="e.g. Dela Cruz"`, `required`)
  - **First Name*** (`#accFirstName` / `#regFirstName`, `placeholder="e.g. Juan"`, `required`)
  - **Middle Initial** (`#accMiddleInitial` / `#regMiddleInitial`, `maxlength="5"`, `value="N/A"`, `placeholder="N/A"`)
- Update `#accContact` and `#regContact` to `maxlength="11"`, `pattern="09[0-9]{9}"`, `placeholder="09XXXXXXXXX (11 digits)"`, with helper hint text `"Philippine mobile number starting with 09 (11 digits)"`.

- [ ] **Step 6: Update `js/controllers/account-controller.js` for split names & PH mobile validation**

1. Replace `accFullNameInput` / `regFullNameInput` refs with `#accLastName`, `#accFirstName`, `#accMiddleInitial` and `#regLastName`, `#regFirstName`, `#regMiddleInitial`.
2. On opening Add Account (`addAccountBtn`) and Register Existing (`registerExistingLoginBtn`), reset form and default `#accMiddleInitial.value = 'N/A'` / `#regMiddleInitial.value = 'N/A'`.
3. On `editAccount(uid)`, populate `#accLastName`, `#accFirstName`, `#accMiddleInitial` from `user.lastName`/`user.firstName`/`user.middleInitial` (falling back to `Utils.parseFullNameParts(user.fullName)` for legacy profiles, defaulting M.I. to `'N/A'`).
4. Enforce `maxlength="11"` digits-only via `Utils.stripNonDigitsInput` (truncating to 11 digits if pasted) and validate on submit for Create, Edit, and Register Existing:
   - Require `lastName` and `firstName`.
   - Normalize `middleInitial = Utils.orNA(miRaw.replace(/\.+$/, ''))` and compute `fullName = Utils.formatCombinedName(lastName, firstName, middleInitial)`.
   - Validate `Utils.isValidPhMobile(contactNumber)` -> if false, `alert('Contact number must be a valid 11-digit Philippine mobile number starting with 09 (e.g. 09171234567).')` and return.
5. Pass `{ lastName, firstName, middleInitial, fullName, contactNumber, ... }` to `UserModel.createProfile` and `UserModel.update`.

- [ ] **Step 7: Run test to verify Task 2 passes**

Run: `node scripts/tests/test-admin-ux-improvements.js`
Expected: PASS (`TASK_2_ACCOUNT_NAMES_AND_PHONE_PASSED`).

- [ ] **Step 8: Commit Task 2**

```powershell
git add js/core/utils.js js/models/user-model.js dashboard.html js/controllers/account-controller.js scripts/tests/test-admin-ux-improvements.js
git commit -m "feat: split staff account name fields with N/A M.I. and enforce 11-digit 09 PH mobile"
```

---

### Task 3: Rename "Admin Portal" Links & Login Subtitle to "FIC and Admin Portal"

**Files:**
- Modify: `index.html:322`
- Modify: `booking.html:716`
- Modify: `admin.html:10,28`
- Test: `scripts/tests/test-admin-ux-improvements.js`

**Interfaces:**
- Consumes: Existing `admin.html` routes.
- Produces: Consistent `"FIC and Admin Portal"` copy on `index.html` footer link, `booking.html` footer link, and `admin.html` title/subtitle.

- [ ] **Step 1: Add failing Task 3 assertions to `scripts/tests/test-admin-ux-improvements.js`**

Add `testPortalNaming()` reading `index.html`, `booking.html`, and `admin.html` from disk and asserting:
1. `index.html` contains `<a href="admin.html">FIC and Admin Portal</a>` and does NOT contain `>Admin Portal<`.
2. `booking.html` contains `<a href="admin.html">FIC and Admin Portal</a>` and does NOT contain `>Admin Portal<`.
3. `admin.html` contains `<p class="login-subtitle">FIC and Admin Portal</p>`.

- [ ] **Step 2: Run test to verify Task 3 fails**

Run: `node scripts/tests/test-admin-ux-improvements.js`
Expected: FAIL — `index.html` still has `Admin Portal`.

- [ ] **Step 3: Update portal link & login copy in `index.html`, `booking.html`, and `admin.html`**

- `index.html:322`: `<a href="admin.html">FIC and Admin Portal</a>`
- `booking.html:716`: `<a href="admin.html">FIC and Admin Portal</a>`
- `admin.html:10`: `<title>FIC and Admin Portal Login — San Isidro College</title>`
- `admin.html:28`: `<p class="login-subtitle">FIC and Admin Portal</p>`

- [ ] **Step 4: Run test to verify Task 3 passes**

Run: `node scripts/tests/test-admin-ux-improvements.js`
Expected: PASS (`TASK_3_PORTAL_NAMING_PASSED`).

- [ ] **Step 5: Commit Task 3**

```powershell
git add index.html booking.html admin.html scripts/tests/test-admin-ux-improvements.js
git commit -m "feat: rename Admin Portal links and login subtitle to FIC and Admin Portal"
```

---

### Task 4: Plain-English Activity Logs Details Formatter (UI Table & Excel Export)

**Files:**
- Modify: `js/controllers/activity-log-controller.js:102-132,415-420`
- Test: `scripts/tests/test-admin-ux-improvements.js`

**Interfaces:**
- Consumes: `Utils.formatStatusLabel(status)`, `Utils.formatFacilityVisibilityLabel(visibility)`, `Utils.formatDateRange(startDate, endDate)`
- Produces: `ActivityLogController.formatDetailsSummary(logItem: Object) -> string` (exported on `window.ActivityLogController` and used by both `renderTable()`, `getFilteredLogs()`, and the Excel export handler).

- [ ] **Step 1: Add failing Task 4 tests to `scripts/tests/test-admin-ux-improvements.js`**

Add `testActivityLogPlainEnglish()` loading `js/core/utils.js` and `js/controllers/activity-log-controller.js` into a sandbox and asserting `ActivityLogController.formatDetailsSummary(logItem)` outputs plain English with ZERO raw keys (`fullName:`, `role:`, `facility_incharge`, `idle_timeout`, `maxQty:`, `nextSequence:`) across:
1. `AUTH_LOGIN` (`{ role: 'admin', fullName: 'CHRISTIAN JAY A. PANCHACALA' }`) -> `'Signed in as Administrator'`.
2. `AUTH_LOGIN` (`{ role: 'facility_incharge', fullName: 'JOHN PAUL LEONES' }`) -> `'Signed in as Facility-In-Charge'`.
3. `AUTH_LOGOUT` (`{ role: 'admin', fullName: '...', reason: 'idle_timeout' }`) -> `'Signed out automatically due to inactivity (Administrator)'`.
4. `AUTH_LOGOUT` (`{ role: 'facility_incharge', fullName: '...' }`) -> `'Signed out manually (Facility-In-Charge)'`.
5. `BOOKING_APPROVE` (`{ requester: 'Dela Cruz, Juan', location: 'Gymnasium', startDate: '2026-12-10', endDate: '2026-12-10', driverName: 'Pedro' }`) -> readable sentence mentioning requester, location, formatted date (`Dec 10, 2026`), and assigned driver.
6. `BOOKING_REJECT` (`{ requester: 'Dela Cruz, Juan', location: 'Gymnasium', denialReason: 'Conflict' }`) -> readable sentence including `'Reason: Conflict'`.
7. `ACCOUNT_CREATE` (`{ role: 'facility_incharge', position: 'FIC Staff', contactNumber: '09171234567', status: 'Active' }`) -> readable sentence containing `'Facility-In-Charge'`, `'FIC Staff'`, `'09171234567'`, and NO raw `fullName:` or `facility_incharge`.
8. `EQUIPMENT_CREATE` (`{ name: 'Projector', visibility: 'both', maxQty: 5, status: 'Active' }`) -> readable sentence showing `'Internal & External Forms'`, `'Max Qty: 5'`, `'Active'`.
9. `SETTINGS_BOOKING_ID_UPDATE` (`{ prefix: 'SIC', year: '2026', nextSequence: 12 }`) -> `'Updated next Booking ID to SIC-2026-012'`.
10. `SETTINGS_SIGNATORIES_UPDATE` (`{ facilitiesInCharge: 'Engr. Cruz', ficContactEmail: 'fic@sic.edu.ph' }`) -> readable sentence without `ficContactEmail:`.
11. `REPORT_EXPORT` (`{ format: 'PDF (Print-Only)', count: 14, verificationCode: 'ABCD-1234-EF56' }`) -> `'Downloaded PDF (Print-Only) report with 14 records (Verification Code: ABCD-1234-EF56)'`.
12. Unknown action with `{ customFieldName: 'facility_incharge', maxLimit: 3 }` -> humanizer fallback converts camelCase to `'Custom Field Name: Facility-In-Charge'` and `'Max Limit: 3'` (never raw `customFieldName:` or `facility_incharge`).

- [ ] **Step 2: Run test to verify Task 4 fails**

Run: `node scripts/tests/test-admin-ux-improvements.js`
Expected: FAIL — `formatDetailsSummary` is not exposed and returns raw `role: admin • fullName: ...`.

- [ ] **Step 3: Implement plain-English `formatDetailsSummary(logItem)` in `js/controllers/activity-log-controller.js`**

Add helper maps and formatters inside `activity-log-controller.js`:
- `formatRoleName(role)`: `'admin'` -> `'Administrator'`, `'facility_incharge'` -> `'Facility-In-Charge'`.
- `formatVisibility(vis)`: uses `Utils.formatFacilityVisibilityLabel(vis)` (`'both'` -> `'Internal & External Forms'`, `'internal'` -> `'Internal Form Only'`, `'external'` -> `'External Form Only'`).
- `humanizeValue(key, val)`: converts `'facility_incharge'`/`'admin'` roles, `'idle_timeout'` -> `'Inactivity timeout'`, `'Rejected'` -> `'Denied'`, booleans to `'Enabled'`/`'Disabled'`, arrays joined cleanly with `, `.
- `humanizeKey(key)`: splits camelCase (`maxQty` -> `'Max Qty'`, `contactNumber` -> `'Contact Number'`, `ficContactEmail` -> `'FIC Contact Email'`).
- Action-specific plain-English templates covering all 44 `ACTION_META` keys:
  - **Auth:** `AUTH_LOGIN`, `AUTH_LOGOUT`
  - **Bookings:** `BOOKING_APPROVE`, `BOOKING_REJECT`, `BOOKING_SPECIAL_CREATE`, `BOOKING_DELETE`, `BOOKING_BULK_DELETE`, `BOOKING_ARCHIVE`, `BOOKING_ARCHIVE_RESTORE`, `BOOKING_AUTO_PURGE`, `BOOKING_BACKUP`, `BOOKING_RESTORE`, `DATA_SYNC_PUBLIC_SCHEDULE`
  - **Reports & Logs:** `REPORT_EXPORT`, `LOGS_EXPORT`, `LOGS_DELETE_MONTH`
  - **Catalogs:** `FACILITY_*`, `CLASSROOM_*`, `VEHICLE_*`, `DRIVER_*`, `DEPARTMENT_*`, `EQUIPMENT_*`
  - **Settings:** `SETTINGS_BOOKING_ID_UPDATE`, `SETTINGS_BOOKING_ID_RESET`, `SETTINGS_SIGNATORIES_UPDATE`, `SETTINGS_TESTING_MODE_TOGGLE`
  - **Accounts:** `ACCOUNT_CREATE`, `ACCOUNT_REGISTER_EXISTING`, `ACCOUNT_UPDATE`, `ACCOUNT_ACTIVATE`, `ACCOUNT_DEACTIVATE`, `ACCOUNT_DELETE`, `ACCOUNT_PASSWORD_RESET`
- Humanized fallback for any unknown/future action so raw camelCase keys never leak.
- Export `formatDetailsSummary` on `window.ActivityLogController`.

- [ ] **Step 4: Run test to verify Task 4 passes**

Run: `node scripts/tests/test-admin-ux-improvements.js`
Expected: PASS (`TASK_4_ACTIVITY_LOG_DETAILS_PASSED`).

- [ ] **Step 5: Commit Task 4**

```powershell
git add js/controllers/activity-log-controller.js scripts/tests/test-admin-ux-improvements.js
git commit -m "feat: rewrite Activity Logs Details column and exports into plain English"
```

---

### Task 5: Notifications "Read All" Button Alongside "Clear"

**Files:**
- Modify: `dashboard.html:164-172`
- Modify: `css/admin.css:1203-1220`
- Modify: `js/services/notification-service.js:30-40,205-215,296-305,593-635`
- Test: `scripts/tests/test-admin-ux-improvements.js`

**Interfaces:**
- Consumes: Existing `markAllRead()` and `clearHistory()` in `js/services/notification-service.js`.
- Produces: `#notifReadAllBtn` (`Read All`) in `#notifDropdown` shown when `getUnreadCount() > 0` and hidden when `0`; `#notifClearBtn` (`Clear`) shown whenever `historyItems.length > 0`.

- [ ] **Step 1: Add failing Task 5 tests to `scripts/tests/test-admin-ux-improvements.js`**

Add `testNotificationsReadAllAndClear()` loading `js/core/utils.js` and `js/services/notification-service.js` into a sandbox with mocked `#notifBadge`, `#notifReadAllBtn`, `#notifClearBtn`, `#notifList`, and asserting:
1. Initially (0 items): both `#notifReadAllBtn` and `#notifClearBtn` are hidden (`style.display === 'none'`).
2. After `BookingNotifier.notify(booking1, 'new_internal')` and `notify(booking2, 'receipt_uploaded')`: badge shows `'2'`, `#notifReadAllBtn` is visible (`'inline-flex'`), `#notifClearBtn` is visible (`'inline-flex'`).
3. Clicking `#notifReadAllBtn`: badge hides (`'none'`), `#notifReadAllBtn` hides (`'none'`), `#notifClearBtn` **stays visible** (`'inline-flex'`), both items remain rendered in `#notifList` with no `unread` class, and `isUnreadBooking(booking1.id)` is `false`.
4. Clicking `#notifClearBtn`: `#notifClearBtn` hides (`'none'`), `#notifReadAllBtn` stays hidden, and `#notifList` renders empty state (`'No recent booking alerts'`).

- [ ] **Step 2: Run test to verify Task 5 fails**

Run: `node scripts/tests/test-admin-ux-improvements.js`
Expected: FAIL — `#notifReadAllBtn` is never wired or toggled by `notification-service.js`.

- [ ] **Step 3: Add `#notifReadAllBtn` in `dashboard.html:165-172` and `.notif-action-btn.read-all` in `css/admin.css`**

In `dashboard.html` inside `.notif-dropdown-actions`:
```html
<button type="button" class="notif-action-btn" id="notifMuteBtn" aria-pressed="false"></button>
<button type="button" class="notif-action-btn read-all" id="notifReadAllBtn" style="display:none;">Read All</button>
<button type="button" class="notif-action-btn clear" id="notifClearBtn" style="display:none;">Clear</button>
```
In `css/admin.css`, add `.notif-action-btn.read-all:hover` with navy/blue tint (`background: rgba(15, 39, 71, 0.08); color: var(--navy); border-color: rgba(15, 39, 71, 0.25);`).

- [ ] **Step 4: Wire `readAllBtn` in `js/services/notification-service.js`**

- Add `let readAllBtn = null;` next to `clearBtn`.
- In `init()`, resolve `readAllBtn = document.getElementById('notifReadAllBtn');` and bind click listener calling `e.stopPropagation(); markAllRead();`.
- In `renderBadge()` and `renderHistoryList()`, set `if (readAllBtn) readAllBtn.style.display = getUnreadCount() > 0 ? 'inline-flex' : 'none';`. Keep `clearBtn` visibility driven by `historyItems.length > 0`.

- [ ] **Step 5: Run test to verify Task 5 passes**

Run: `node scripts/tests/test-admin-ux-improvements.js`
Expected: PASS (`ALL_ADMIN_UX_IMPROVEMENTS_TESTS_PASSED`).

- [ ] **Step 6: Commit Task 5**

```powershell
git add dashboard.html css/admin.css js/services/notification-service.js scripts/tests/test-admin-ux-improvements.js
git commit -m "feat: add Read All notification button alongside Clear"
```

---

### Task 6: Production Build, Cache-Busting, Docs, Regression Suite & Graphify Sync

**Files:**
- Modify: `dashboard.html` (`?v=26` -> `?v=27`), `booking.html` (`?v=26` -> `?v=27`), `index.html` (`?v=21` -> `?v=22`), `admin.html` (`?v=19` -> `?v=20`)
- Rebuild: `dist/home.min.js`, `dist/booking.min.js`, `dist/admin.min.js`, `dist/dashboard.min.js`, `dist/*.min.css`
- Modify: `SYSTEM_TECHNICAL_GUIDE.md`
- Sync: `graphify-out/` (`graphify update .`)

**Interfaces:**
- Consumes: All changes from Tasks 1–5.
- Produces: Verified production bundles in `dist/`, passing full regression suite, updated documentation and code graph.

- [ ] **Step 1: Bump cache-busting query strings and update `SYSTEM_TECHNICAL_GUIDE.md`**

Bump `?v=` on `dashboard.html`, `booking.html`, `index.html`, and `admin.html`, and add brief notes in `SYSTEM_TECHNICAL_GUIDE.md` covering required facility metadata, split staff account names + 11-digit PH mobile validation, plain-English audit log summaries, and `Read All` notification management.

- [ ] **Step 2: Rebuild production bundles and verify syntax across all modified source & `dist/` files**

Run:
```powershell
npm run build; if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }; node --check js/core/utils.js; node --check js/models/user-model.js; node --check js/controllers/facility-controller.js; node --check js/controllers/account-controller.js; node --check js/controllers/activity-log-controller.js; node --check js/services/notification-service.js; node --check dist/home.min.js; node --check dist/booking.min.js; node --check dist/admin.min.js; node --check dist/dashboard.min.js
```
Expected: `Production build complete.` and exit code `0`.

- [ ] **Step 3: Run the new test suite plus all existing regression test suites**

Run:
```powershell
node scripts/tests/test-admin-ux-improvements.js; if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }; node "C:\Users\edeje\.gemini\antigravity\brain\522af912-6e31-4eee-9f9e-8e7431e18ae2\scratch\test-equipment-and-conflicts.js"; if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }; node "C:\Users\edeje\.gemini\antigravity\brain\522af912-6e31-4eee-9f9e-8e7431e18ae2\scratch\test-seven-changes.js"; if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }; node "C:\Users\edeje\.gemini\antigravity\brain\522af912-6e31-4eee-9f9e-8e7431e18ae2\scratch\test-approval-conflicts.js"
```
Expected: All 4 test scripts print `*_PASSED` and exit `0`.

- [ ] **Step 4: Update Graphify code graph**

Run: `graphify update .`
Expected: `Code graph updated.` with exit code `0`.

- [ ] **Step 5: Commit production bundles, cache-busters, docs & graph update**

```powershell
git add dashboard.html booking.html index.html admin.html dist/ SYSTEM_TECHNICAL_GUIDE.md graphify-out/
git commit -m "chore: rebuild production bundles and sync docs/graph for admin UX improvements"
```
