---
title: SIC Booking System — Complete Defense Study Guide
tags:
  - defense
  - study-guide
  - sic-booking-system
  - capstone
created: 2026-12-06
---

# SIC Digital Reservation System — Complete Defense Study Guide

> [!tip] How to Use This Note on Your Phone (Obsidian)
> - **Don't memorize line-by-line code.** Focus on the **big picture**, the **5 flows**, and the **clickable Q&A flashcards** at the bottom.
> - Tap any folded **`> [!question]-`** box to reveal the answer like a flashcard.
> - Before defense day, read the **30-Second Intro** out loud 5 times until it feels natural.

---

## Quick Jump (Table of Contents)
- [[#30-Second System Intro (Memorize This First)]]
- [[#Block 1: The 6 JS Patterns Used Everywhere]]
- [[#Block 2: The 4 Pages & Folder Map (MVC)]]
- [[#Block 3: The 5 Core System Flows]]
- [[#Block 4: "Show Me the Code" Pinpoint Map]]
- [[#Extra 1: Database Design (All 14 Firestore Collections)]]
- [[#Extra 2: Booking Status Lifecycle (Start to Finish)]]
- [[#Extra 3: Admin vs Facility-In-Charge Permissions]]
- [[#Extra 4: Special Features Panelists Notice Live]]
- [[#Extra 5: Complete File-by-File Dictionary (Every File in 1 Line)]]
- [[#Extra 6: Top 17 Panelist Q&A Flashcards]]
- [[#Extra 7: Defense Day Checklist, Live Demo Edit & Rescue Plan]]

---

## 30-Second System Intro (Memorize This First)

> [!quote] Say This When Asked "Explain Your System"
> "Our system is the **San Isidro College Digital Facility & Vehicle Reservation System** (`sicreservations.com`). It uses a **Hybrid Serverless + PHP** architecture:
> 1. **Frontend:** Strict **MVC JavaScript** paired with **Vue.js 3** (for reactive modules) and **Bootstrap 5** (for responsive layout).
> 2. **Database & Login:** **Google Firebase (Cloud Firestore & Firebase Authentication)** for real-time updates without page refreshes, protected by server-side **Role-Based Access Control** in `firestore.rules`.
> 3. **PHP Backend:** Two **Hostinger PHP** endpoints (`api/send-email.php` and `api/rate-limit.php`) for SMTP emails with PDF attachments and server-side anti-spam rate limiting.
> 4. **Production Security:** A Node.js build script (`npm run build`) bundles, minifies, and obfuscates our JS/CSS into `dist/`, while `.htaccess` blocks direct browser access to raw source files."

---

## Block 1: The 6 JS Patterns Used Everywhere

Almost every JavaScript file in this project repeats these exact **6 patterns**. Recognize these and 90% of the code stops looking scary.

### 1. The "Private Bubble" Wrapper — IIFE
```js
(function () {
  'use strict';

  const LAYER = 'AuthModel';        // private — only THIS file sees it
  const AuthModel = { ... };        // private at first

  window.AuthModel = AuthModel;     // share ONLY AuthModel with other files
})();
```
- **Plain English:** Closes the door around each file so variables don't collide across files. Only the finished tool (`window.AuthModel`) is shared.
- **Technical Name:** **IIFE** (*Immediately Invoked Function Expression*).

### 2. Waiting for the Internet — `async / await` + `try / catch`
```js
async login(email, password) {
  try {
    return await auth.signInWithEmailAndPassword(email, password);
  } catch (err) {
    Logger.error(LAYER, 'Login failed:', err);
    throw err;
  }
}
```
- `async` = This function talks to something slow (Firebase/PHP).
- `await` = Wait for the reply without freezing the whole page.
- `try / catch` = If something fails (wrong password, no Wi-Fi), catch the error cleanly instead of crashing silently.

### 3. Grabbing HTML & Listening for Clicks — DOM Events
```js
const eventModalEl = document.getElementById('eventModal');
if (eventModalEl) {
  eventModalEl.addEventListener('click', (e) => {
    if (e.target === e.currentTarget) closeEventModal();
  });
}
```
- `document.getElementById(...)` finds the HTML element by `id`.
- `.addEventListener('click', ...)` runs code whenever the user clicks/submits.
- `(e) => { ... }` is an **arrow function** (short way to write `function(e) { ... }`).

### 4. Talking to Firestore (Cloud Database)
```js
db.collection('facilities')
  .orderBy('order', 'asc')
  .onSnapshot(snapshot => {
    const facilities = [];
    snapshot.forEach(doc => {
      facilities.push({ id: doc.id, ...doc.data() });
    });
    onUpdate(facilities);
  });
```
- `.get()` = **One-time read** ("give me the data once right now").
- `.onSnapshot(...)` = **Live radio stream** ("keep watching — whenever Firestore changes, automatically update the screen without refreshing!").
- `{ id: doc.id, ...doc.data() }` = Spread operator `...` combines the document ID and all its fields into one object.
- `db.runTransaction(...)` = **All-or-nothing write** (used in `BookingModel.create()` so two users never get the same Booking ID).

### 5. Calling Your PHP Backend — `fetch()`
```js
const res = await fetch('api/rate-limit.php', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json' },
  body: JSON.stringify({ email: cleanEmail })
});
const data = await res.json();
```
- `fetch()` sends an HTTP `POST` request with JSON data to your Hostinger PHP endpoints (`api/rate-limit.php` and `api/send-email.php`).
- `res.status === 429` means PHP replied **"Too Many Requests"** (rate-limit triggered).

### 6. Vue.js 3 (Used in ONLY 3 Files!)
Used ONLY in `login-app.js`, `facilities-app.js`, and `reports-app.js`:
- `data()` = Live reactive variables (typing in an input updates `this.email` automatically via `v-model`).
- `mounted()` = Runs once automatically when the page loads.
- `computed` = Auto-recalculated values (e.g., filtered bookings list in Reports).
- `methods` = Functions called by button clicks (e.g., `login()`, `exportToExcel()`).
- `.mount('#loginApp')` = Attaches Vue to `<div id="loginApp">` in HTML.

---

## Block 2: The 4 Pages & Folder Map (MVC)

### System Architecture Diagram
```mermaid
flowchart TD
    UI["4 HTML Pages + Bootstrap 5 + CSS\n(index, booking, admin, dashboard)"]
    VUE["Vue 3 Apps (js/vue-apps/)\nlogin, facilities, reports"]
    VIEW["MVC Views (js/views/)\nPure UI rendering"]
    CTRL["MVC Controllers (js/controllers/)\nClicks, validation, orchestration"]
    SVC["Services (js/services/)\nPDF, Email, RateLimit, PSGC Address, Notifs"]
    MDL["MVC Models (js/models/)\nONLY layer touching db & auth"]
    CORE["Core Layer (js/core/)\nFirebase config, Utils, Session, IdleTimeout"]
    FB[("Firebase Cloud Firestore + Auth\nGuarded by firestore.rules")]
    PHP["Hostinger PHP Backend (api/)\nrate-limit.php & send-email.php"]

    UI --> VUE
    UI --> CTRL
    CTRL --> VIEW
    CTRL --> SVC
    CTRL --> MDL
    VUE --> MDL
    MDL --> CORE
    CORE --> FB
    SVC --> PHP
```

### The Restaurant Analogy (How MVC Folders Work)
| Folder / File | Restaurant Role | Exact Job |
| :--- | :--- | :--- |
| **4 `.html` pages + `css/`** | Dining Room | Screens, forms, buttons, Navy & Gold styling |
| **`js/views/` & `js/vue-apps/`** | Waiters | Render tables, popups, cards — **never** write to Firestore directly |
| **`js/controllers/`** | Head Chef | Handles clicks/forms, validates inputs, calls Models & Services, updates Views |
| **`js/models/`** | Pantry Keeper | **ONLY** files allowed to call `db.collection(...)` or `auth.*` |
| **`js/services/`** | Outside Specialists | PDF maker, Email sender, Rate limiter, PH Address API, Notification bell |
| **`js/core/`** | Electricity & Plumbing | Firebase config, XSS `Utils`, `Session` role state, 30-min `idle-timeout` |
| **`api/` (PHP)** | Locked Back Office | Runs on Hostinger server (hidden SMTP password + IP rate limiter) |
| **`firestore.rules` & `.htaccess`** | Security Guards | Database guard (Google servers) + Web server guard (Apache) |
| **`scripts/build-prod.js` → `dist/`** | Packaging Machine | `npm run build` packs 40+ files into 4 minified/obfuscated bundles |

### The 4 HTML Pages (The Whole App!)
| Page | Who Uses It | Production Bundle | Main Files |
| :--- | :--- | :--- | :--- |
| **`index.html`** | Public | `dist/home.min.js` | `facilities-app.js`, `calendar-controller.js`, `calendar-view.js` |
| **`booking.html`** | Public Requesters | `dist/booking.min.js` | `booking-controller.js`, `booking-form-view.js`, `booking-model.js`, 4 services |
| **`admin.html`** | Staff Login | `dist/admin.min.js` | `login-app.js`, `auth-model.js`, `user-model.js` |
| **`dashboard.html`** | Admin & FIC | `dist/dashboard.min.js` | `dashboard-controller.js`, `reports-app.js`, `special-booking-controller.js`, catalog CRUD controllers |

---

## Block 3: The 5 Core System Flows

### Flow 1: Public Homepage & Calendar (`index.html`)
1. `facilities-app.js` loads active facilities from `facilities` and **lazy-loads** full photo galleries from `facility_images` only when clicked (keeps homepage fast).
2. `calendar-controller.js` calls `BookingModel.listenApprovedAndPending()` which listens to **`public_schedule`** — NOT `bookings`.
3. `public_schedule` has **zero personal info** (only facility, classroom, vehicle, userType, status, dates, times).
4. `CalendarView.buildFacilityColorMap()` assigns synchronized colors to facilities (plus rose-pink `#db2777` for Vehicles).
5. Clicking any date opens a modal of booked slots with deep-links (`booking.html?date=...&facility=...`) that auto-fill the form.

### Flow 2: Submitting a Booking + External Receipt Upload (`booking.html`)
1. **Validation (`booking-controller.js`):**
   - Internal: `@sic.edu.ph` or `@gmail.com` email, 11-digit PH mobile (`09XXXXXXXXX`), Department → Office/School cascade (auto-fills Office Head).
   - External: Live PH Address dropdowns (PSGC API), required **Letter of Intent PDF** checked on **4 levels**: `.pdf` extension, `application/pdf` MIME, `<= 700 KB` size, AND **`hasPdfMagicBytes()`** verifying the first 5 binary bytes are `%PDF-`.
   - Blank optional fields (middle initial, external org/dept/position) normalize to `N/A` via `Utils.orNA()`.
   - Double-click prevention via `isSubmitting` lock + loading spinner.
2. **Form-Level Live Conflict Check:** Queries `public_schedule`.
   - Overlaps an **`Approved`** booking → **Red blocking alert + Submit disabled**.
   - Overlaps only a **`Pending`** booking → **Amber warning + Submit still allowed**.
3. **Rate Limiting (`rate-limit-service.js` → `api/rate-limit.php`):**
   - Checks `localStorage` mirror + Hostinger PHP server limit (**3 / 5 min per email**, **5 / 5 min per IP**) using `flock(LOCK_EX)`.
   - If allowed, PHP mints a **single-use 64-hex-char `emailToken`** (3-min TTL, bound to email + IP).
4. **Atomic Transaction (`BookingModel.create()`):**
   - Uses `db.runTransaction()` to increment `settings/bookingId` by `+1` (`SIC-2026-001`, `002`...) and write atomically to:
     - `bookings` (full private record)
     - `public_schedule` (sanitized calendar mirror)
     - `booking_lookup` (keyed by `SHA-256(RefID|Email)`)
     - `letters_of_intent` (External PDF stored separately to stay under Firestore's 1 MiB doc cap)
5. **Email Confirmation (`email-service.js` → `api/send-email.php`):**
   - Sends HTML + plain-text email (plus PDF attachment for External users so they can pay at the Business Office).
   - `send-email.php` burns the `emailToken` atomically via `rename()` so Burp Repeater/Intruder cannot replay emails!
6. **External Receipt Upload (Later):**
   - User enters Reference ID + Email → JS computes `SHA-256(RefID|Email)` via `findByReferenceAndEmail()` → exact `get` on `booking_lookup/{hash}` (`allow list: if false`) → compresses receipt image via HTML5 Canvas (`Utils.compressImage`, stripping EXIF) → writes to `receipts` and transitions booking + `public_schedule` from `Pending Payment` → `Payment Under Review`.

### Flow 3: Staff Login, Role Separation & Live Revocation (`admin.html` → `dashboard.html`)
1. `login-app.js` calls `AuthModel.login()`. Wrong email and wrong password show the **exact same generic error** (anti-enumeration).
2. Calls `UserModel.getProfile(uid)` to verify profile exists in `users/{uid}` and `status === 'Active'`.
3. On `dashboard.html`, `dashboard-controller.js` (`AuthModel.onChange`) verifies role (`admin` vs `facility_incharge`), stores it in `Session`, and hides Admin-only tabs from FIC.
4. Starts **`UserModel.listenProfile(uid)`** — if an Admin deactivates or removes a logged-in staff account, they are signed out **immediately mid-session** (`admin.html?reason=revoked`).
5. Starts **`idle-timeout.js`** — tracks activity across browser tabs via `localStorage`, shows a 2-minute countdown warning at **minute 28**, logs `AUTH_LOGOUT (idle_timeout)`, and logs out automatically at **minute 30**.

### Flow 4: Approving & Denying Bookings (`dashboard.html`)
- **Approve (`window.approveBooking()` in `dashboard-controller.js`):**
  1. If it's a Vehicle booking with no driver yet → prompts staff to assign a driver first.
  2. Calls **`BookingModel.getApprovedConflictsLive()`** → runs a fresh Firestore query across all `Approved` bookings checking facilities (with alias normalization like `Conference Room` / `SDMC Conference Room`), exact classrooms (`Room 101`), vehicles, and drivers.
  3. **If conflict exists:** **Hard-blocks** approval and opens `#approveConflictModal` showing the conflicting Reference ID + a 1-click **"Deny This Request"** button that pre-fills the denial reason!
  4. **If clear:** `BookingModel.updateStatus()` updates `bookings` + `public_schedule` → `PdfService` generates official 2-copy RFUFVE PDF → `EmailService` sends approval email with PDF attached → `ActivityLogModel.log()` writes `BOOKING_APPROVE`.
- **Deny (`#denyBookingModal`):**
  1. Requires a written reason (4 quick-fill chips available).
  2. Saves `status: 'Rejected'`, `denialReason`, and `deniedAt` (starts the **30-day auto-purge** timer).
  3. Emails requester with the denial reason + FIC `Reply-To` contact → logs `BOOKING_REJECT`.

### Flow 5: The Security Wall (Server-Side Defense-in-Depth)
Even if someone edits JavaScript in DevTools, **servers enforce every rule**:
- **`firestore.rules` (Google servers):**
  - Enforces `isSuperAdmin()`, `isFacilityInCharge()`, `isStaff()` by reading `users/{uid}` on the server.
  - Blocks public reads of `bookings`, `letters_of_intent`, `receipts`, `users`, `activity_logs`.
  - Prevents privilege escalation (`request.resource.data.role == resource.data.role`) and self-deactivation/self-deletion (`userId != request.auth.uid`).
  - Makes audit logs immutable (`allow update: if false` on `activity_logs`) and prevents actor spoofing (`actorUid == request.auth.uid`).
  - Enforces **8:00 AM – 5:00 PM PHT** working hours using Google's trusted `request.time` server clock (`isWorkingHours()`), unless Admin switches on `settings/system.testingMode`.
  - Validates public booking fields (`isValidPublicBooking`) & blocks forging `hasReceipt` or `isSpecialBooking`.
  - Requires atomic counter `+1` increment (`counterIncrementedInSameWrite()`).
- **Hostinger PHP (`api/rate-limit.php` & `api/send-email.php`):**
  - Strict `Origin`/`Referer` allowlist (`HTTP 403` for external callers).
  - 4 MB payload cap (`HTTP 413`), header injection stripping (`cleanHeaderValue()` removes `\r`, `\n`, `\0`).
  - Single-use `emailToken` burned atomically with `rename()`, 24-hour idempotency lock (`fopen(..., 'x')` → `HTTP 409` on duplicates).
  - Concurrency-safe `flock(LOCK_EX)` email limits: **3 / 5 min per recipient**, **5 submission emails / 5 min per IP**, **12 total emails / 10 min per IP**.
  - SMTP password stored exclusively in server-only `smtp-credentials.php` (gitignored + `.htaccess` blocked).
- **Apache `.htaccess` + CSP Headers:**
  - Returns `403 Forbidden` for `/js/`, `/scripts/`, `/graphify-out/`, `/node_modules/`, `/.git/`, `firestore.rules`, `smtp-credentials.php`, `.md`, `.map`, `.log`.
  - Security headers: `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, `unset X-Powered-By`, plus CSP `<meta>` tags on all 4 HTML pages.

---

## Block 4: "Show Me the Code" Pinpoint Map

When a panelist says *"Open the file that handles X"*, jump straight here:

| Topic | Exact File | Line / Function to Show |
| :--- | :--- | :--- |
| **Role Security (Admin vs FIC)** | `firestore.rules` | L35–51: `isSuperAdmin()`, `isFacilityInCharge()`, `isStaff()` |
| **Working Hours (Server Clock)** | `firestore.rules` | L57–67: `isWorkingHours()`, `isTestingMode()` |
| **Zero-PII Calendar & Lookup** | `firestore.rules` | L248–281: `public_schedule` & `booking_lookup` (`allow list: if false`) |
| **Immutable Audit Logs** | `firestore.rules` | L142–155: `activity_logs` (`allow update: if false`) |
| **Denied-Only Deletion / 30-Day Purge** | `firestore.rules` | L236–242: `status == 'Rejected'` + `archived == true` or `30d` |
| **Atomic Sequential IDs** | `js/models/booking-model.js` | L228: `create()` (`db.runTransaction`) |
| **Double-Booking Hard-Block** | `js/models/booking-model.js` & `js/controllers/dashboard-controller.js` | L522: `getApprovedConflictsLive()` & L804: `window.approveBooking()` |
| **Fake PDF Magic-Byte Check** | `js/controllers/booking-controller.js` | L569: `hasPdfMagicBytes()` (`%PDF-`) |
| **XSS & URL Sanitization** | `js/core/utils.js` | L16–35: `escapeHtml()`, `sanitizeUrl()` |
| **Server-Side Rate Limiting** | `api/rate-limit.php` & `js/services/rate-limit-service.js` | L100: `flock($fp, LOCK_EX)` & L108: `checkAndConsume()` |
| **Email Anti-Replay & Header Guard** | `api/send-email.php` | L100: `cleanHeaderValue()`, L164: `@rename()`, L200: `fopen(..., 'x')` |
| **30-Min Idle Logout** | `js/core/idle-timeout.js` | L76: `triggerIdleLogout()` |
| **Password Re-Auth (High-Risk Actions)** | `js/models/auth-model.js` | L82–97: `reauthenticate()` |
| **Create Staff Without Logging Admin Out** | `js/models/auth-model.js` | L44–68: `createLoginWithSecondaryApp()` (`Persistence.NONE`) |
| **Official PDFs & Integrity Report Hash** | `js/services/pdf-service.js` | L162: `buildStandardBookingPdf()`, L1082: `computeReportVerificationCode()`, L1108: `buildReportPdf()` |
| **Excel Report Export (Admin)** | `js/vue-apps/reports-app.js` | L624: `exportToExcel()` (SheetJS XLSX) |
| **Production Build & Obfuscation** | `scripts/build-prod.js` | L19–100: `JS_BUNDLES`, Terser + `javascript-obfuscator` + CleanCSS |

---

## Extra 1: Database Design (All 14 Firestore Collections)

> [!important] Why 14 Collections Instead of 1 Big `bookings` Table?
> Two reasons panelists love:
> 1. **Data Privacy (PII Isolation):** Keeps personal info strictly staff-only while `public_schedule` powers the public calendar safely.
> 2. **Performance & Firestore's 1 MiB Document Limit:** Heavy files (`letters_of_intent`, `receipts`, `facility_images`) live in separate collections so loading the bookings table or homepage stays fast and never hits Firestore's 1 MiB doc size cap.

| # | Collection | Stores | Who Can Read | Who Can Write |
| :-: | :--- | :--- | :--- | :--- |
| 1 | `bookings` | Full private reservations (names, emails, phones, addresses, purpose, status, denialReason, archive flags) | **Staff only** | Public create (validated + atomic counter); Staff update; Admin archive/restore; delete ONLY `Rejected` |
| 2 | `public_schedule` | Sanitized mirror (facility, classroom, vehicle, dates, times, userType, status — **NO PII**) | **Public** | Atomic mirror on create; Staff updates; Public `Pending Payment` → `Payment Under Review` |
| 3 | `booking_lookup` | Index keyed by `SHA-256(RefID\|Email)` for private external receipt uploads | Exact `get` only (`list: false`) | Atomic create with booking; Admin update; deleted with Denied parent |
| 4 | `letters_of_intent` | External requester PDFs (`application/pdf`, `< 1 MB`) | **Staff only** | Atomic create with booking; immutable (`update: false`) |
| 5 | `receipts` | Compressed external payment receipt images (`< 1 MB`) | **Staff only** | Public create ONLY during `Pending Payment` → `Payment Under Review` |
| 6 | `facilities` | Campus facilities (name, capacity, visibility, status, order) | **Public** | **Admin only** |
| 7 | `facility_images` | High-res gallery photos for facilities (lazy-loaded) | **Public** | **Admin only** |
| 8 | `classrooms` | Individual rooms (`Room 101`, capacity, status) | **Public** | **Admin only** |
| 9 | `vehicles` | Campus vehicles (name, plate/type, status) | **Public** | **Admin only** |
| 10 | `drivers` | Driver roster (name, phone, status) | **Public** | **Admin only** |
| 11 | `departments` | Departments, offices/schools, and CAPITAL-LETTER Office Heads | **Public** | **Admin only** |
| 12 | `equipments` | Reservable equipment (visibility, max quantity, status) | **Public** | **Admin only** |
| 13 | `users` | Staff role profiles (`role: 'admin' \| 'facility_incharge'`, `status: 'Active' \| 'Inactive'`) | Own profile or **Admin** | **Admin only** (no role escalation, no self-delete/deactivate) |
| 14 | `activity_logs` | Tamper-proof audit log (actor UID, role, action, target, timestamp) | **Admin only** | Active Staff create (own UID/role); **`update: false`**; Admin monthly purge |
| — | `settings/*` | 3 config docs: `settings/bookingId` (ID prefix + counter), `settings/signatories` (PDF names + FIC email), `settings/system` (`testingMode` switch) | **Public** | `bookingId`: Admin (+1 atomic on create); `signatories`: **Staff**; `system`: **Admin only** |

---

## Extra 2: Booking Status Lifecycle (Start to Finish)

```mermaid
flowchart LR
    INT["Internal Form\n(@sic.edu.ph / @gmail.com)"] --> P["Pending"]
    EXT["External Form\n(+ Letter of Intent PDF)"] --> PP["Pending Payment"]
    PP -->|"Uploads Receipt via\nSHA-256 booking_lookup"| PUR["Payment Under Review"]

    P -->|"Staff Approve\n(Live Conflict Check Clear)"| APP["Approved\n(Emails Official PDF +\nUpdates Public Calendar)"]
    PUR -->|"Staff Approve\n(Live Conflict Check Clear)"| APP

    SB["Staff + Special Booking\n(Walk-in / VIP,\nStill Conflict-Checked)"] --> APP

    P -->|"Staff Deny\n(Reason Required)"| REJ["Rejected / Denied\n(Emails Reason +\nStarts 30-Day Clock)"]
    PUR -->|"Staff Deny\n(Reason Required)"| REJ

    APP -->|"Past Year:\nAdmin Yearly Archive"| ARC["Archived\n(Non-destructive,\nRestorable Anytime)"]
    REJ -->|"Archived + Admin Delete\nOR 30-Day Auto-Purge"| DEL["Permanently Deleted"]
```

> [!important] Key Business Rules to Remember
> - **Internal** starts as `Pending`. **External** starts as `Pending Payment` → moves to `Payment Under Review` after uploading a receipt.
> - **Special Booking** (entered by Admin/FIC in Dashboard) bypasses the 3-day notice & working-hours rule and **auto-approves**, BUT it is **still hard-blocked** if it overlaps an existing Approved booking!
> - **Approved/Pending bookings can NEVER be permanently deleted** — past years are safely moved to **Archived** (restorable anytime). Only **`Rejected` (Denied)** bookings can be permanently deleted (manually by Admin after archiving, or automatically **30 days after `deniedAt`**).

---

## Extra 3: Admin vs Facility-In-Charge Permissions

| Feature / Module | True Admin (`admin`) | Facility-In-Charge (`facility_incharge`) |
| :--- | :---: | :---: |
| View, Approve, Deny Reservations & Assign Drivers | Yes | Yes |
| Create `+ Special Booking` | Yes | Yes |
| View `Conflicts` Tab & `Archived` Tab (view-only for FIC) | Yes | Yes (View Archived only) |
| Edit **PDF Signatories** & FIC Reply-To Email | Yes | Yes |
| Export **Print-Only Integrity PDF Reports** | Yes | Yes |
| Export **Excel (`.xlsx`) Reports** | Yes | **No** |
| Manage Facilities, Classrooms, Vehicles, Drivers, Departments, Equipment | Yes | **No** |
| Configure / Reset Booking ID Counter (`SIC-2026-XXX`) | Yes | **No** |
| Manage Staff Accounts (Add Admin/FIC, Activate/Deactivate) | Yes | **No** |
| View & Purge Immutable **Activity Logs** | Yes | **No** |
| Backup (Excel/JSON), Restore JSON, Yearly Archive, Delete Denied | Yes (with Password Re-Auth) | **No** |
| Toggle **Testing / Backdate Mode** (`settings/system`) | Yes | **No** |

> [!tip] `firestore.rules` Helper Functions (`L25–L51`)
> All three first check `hasActiveProfile()` (signed in + `users/{uid}` has `status == 'Active'`):
> - **`isSuperAdmin()`** → `role == 'admin'` (**Admin only** — accounts, audit logs, catalogs, `testingMode`, resetting `bookingId`).
> - **`isFacilityInCharge()`** → `role == 'facility_incharge'` (**FIC only**).
> - **`isStaff()`** → `isSuperAdmin() || isFacilityInCharge()` (**Both Admin & FIC** — reading bookings/receipts/LOIs, approving/denying, editing PDF signatories, creating audit logs).

---

## Extra 4: Special Features Panelists Notice Live

1. **Side-by-Side `Conflicts` Tab (First-Come, First-Served):**
   - Groups overlapping `Pending ↔ Pending` and `Pending ↔ Approved` bookings side-by-side.
   - Displays exact submission timestamp and ranks them **`#1 First Submitted`** vs **`#2 Later Request`** so staff decide fairly.
2. **Tamper-Evident Integrity PDF Reports (`reports-app.js` + `pdf-service.js`):**
   - Locked to **print-only** (`userPermissions: ['print']`) with a random per-export owner password (blocks editing/copying in PDF editors).
   - Stamped with generator name, timestamp, page numbers, and a **12-character SHA-256 verification code** logged in `activity_logs` (`REPORT_EXPORT`) so an Admin can prove a printed report was never altered!
3. **Philippine Cascading Address (`address-service.js`):**
   - Pulls live Region → Province → City/Municipality → Barangay data from the **PSGC GitLab API**.
   - **Offline Fallback:** If the PSGC API is unreachable, `enableManualAddress()` automatically switches to clean manual text inputs so users are never stuck!
4. **Testing / Backdate Mode (`settings/system.testingMode`):**
   - Controlled ONLY by the True Admin in Data Management.
   - When **OFF (Production):** Enforces **3-day advance booking notice**, **no past dates**, and **8:00 AM – 5:00 PM PHT** working hours (checked server-side in `firestore.rules`!).
   - When **ON (Demo / Testing):** Unlocks those 3 date/time restrictions so panelists can test submitting bookings at night or for tomorrow!
5. **Production Build Pipeline (`npm run build` / `scripts/build-prod.js`):**
   - Wraps each page's JS in an IIFE (so `firebaseConfig`, `db`, and `auth` are NOT exposed as global browser console variables).
   - Minifies with **Terser**, obfuscates with **`javascript-obfuscator`**, minifies CSS with **CleanCSS**, and emits **zero `.map` source maps**.
   - **Important:** Because HTML loads `dist/*.min.js`, whenever you edit any file inside `js/` or `css/`, you **must** run `npm run build`!

---

## Extra 5: Complete File-by-File Dictionary (Every File in 1 Line)

If a panelist randomly points at ANY file in your VS Code sidebar, check here:

### Root Files
- `index.html` — Public landing page (Vue Facilities gallery + FullCalendar availability).
- `booking.html` — Public Internal/External reservation forms + External receipt upload.
- `admin.html` — Staff login portal (Vue 3 reactive form).
- `dashboard.html` — Dual-role Staff Management Portal (Admin & FIC).
- `firestore.rules` — Server-side Firebase security rules (RBAC, validation, PII isolation, working hours).
- `.htaccess` — Hostinger Apache security headers & `403` blocking of raw source/config files.
- `firebase.json` — Firebase CLI config pointing to `firestore.rules`.
- `package.json` — Node.js dev dependencies (`terser`, `javascript-obfuscator`, `clean-css`) & `npm run build` script.
- `SYSTEM_TECHNICAL_GUIDE.md` — Official technical & security defense reference.
- `FACILITY_IN_CHARGE_MANUAL.md` — End-user operational manual for the Facility-In-Charge.

### PHP Backend (`api/`)
- `api/rate-limit.php` — Server-side IP/email booking rate limiter (`flock`) + mints single-use `emailToken`.
- `api/send-email.php` — Hostinger SMTP mailer with HTML/text + PDF attachments + anti-replay token/dedup/rate limits.

### Build & Compiled Output (`scripts/`, `dist/`, `css/`)
- `scripts/build-prod.js` — Compiles `js/` and `css/` into 4 obfuscated JS + 4 minified CSS bundles in `dist/`.
- `dist/*.min.js` & `dist/*.min.css` — Production bundles loaded by the 4 HTML pages (`home`, `booking`, `admin`, `dashboard`).
- `css/*.css` — Modular stylesheets (`core` brand vars, `layout` nav/footer, `components` modals/tables, `landing`, `booking`, `admin`, `responsive`).

### Core Layer (`js/core/`)
- `firebase-config.js` — Initializes Firebase SDK (`db` for Firestore, `auth` for Auth).
- `utils.js` — Shared helpers: `escapeHtml()`, `sanitizeUrl()`, `compressImage()`, date/time formatting, `orNA()`.
- `session.js` — Holds active staff role in memory (`isAdmin()`, `isFacilityInCharge()`, `requireStaff()`).
- `idle-timeout.js` — 30-minute cross-tab inactivity auto-logout with 2-minute warning modal.
- `logger.js` — Scoped console logger (`[Module]` tags); silences `log`/`info`/`debug` in production.
- `navbar.js` — Shared mobile hamburger menu & navbar scroll styling.
- `protect.js` — Live-domain client deterrent (blocks casual right-click/DevTools shortcuts; unlocked on `localhost`).

### Models Layer (`js/models/`) — *ONLY layer touching Firestore / Auth*
- `booking-model.js` — Bookings CRUD, atomic sequential ID transaction (`create`), live conflict engine (`getApprovedConflictsLive`), hashed receipt lookup (`findByReferenceAndEmail`), archive/restore, 30-day denied auto-purge, restore field whitelisting.
- `auth-model.js` — Firebase Auth login/logout/session observer, password `reauthenticate()`, and `createLoginWithSecondaryApp()`.
- `user-model.js` — Staff `users/{uid}` role profile CRUD & live `listenProfile()` listener.
- `activity-log-model.js` — Writes & queries monthly audit logs in `activity_logs`.
- `facility-model.js` — `facilities` & `facility_images` CRUD (plus default seeding).
- `classroom-model.js` — `classrooms` catalog CRUD.
- `vehicle-model.js` — `vehicles` catalog CRUD.
- `driver-model.js` — `drivers` roster CRUD.
- `department-model.js` — `departments` & Office/School Head catalog CRUD.
- `equipment-model.js` — `equipments` catalog CRUD (visibility & max quantity).
- `settings-model.js` — Reads/writes `settings/bookingId`, `settings/signatories`, and `settings/system` (`testingMode`).

### Services Layer (`js/services/`)
- `pdf-service.js` — Generates official Internal (2-copy) & External RFUFVE PDFs + tamper-evident Integrity PDF reports (`jsPDF`).
- `email-service.js` — Calls `api/send-email.php` (with EmailJS fallback ONLY on network failure, never on `4xx` security blocks).
- `rate-limit-service.js` — Calls `api/rate-limit.php` + maintains `localStorage` mirror & wait-time countdown.
- `address-service.js` — Fetches PH Region → Province → City → Barangay from PSGC API (with manual fallback).
- `notification-service.js` — Real-time dashboard bell dropdown, unread counter, Web Audio chime, and desktop alerts.

### Views & Vue Apps (`js/views/`, `js/vue-apps/`)
- `ui-view.js` — Toast notifications, full-size receipt image viewer, password re-auth confirmation modal.
- `calendar-view.js` — FullCalendar setup, synchronized facility/vehicle color map, legend, & date-availability modal.
- `booking-form-view.js` — Populates form dropdowns/equipment checkboxes, shows field errors & conflict banners.
- `dashboard-view.js` — Renders stats cards, bookings table, pagination, reservation details modal, & approve-conflict modal.
- `admin-crud-view.js` — Renders Admin tables for facilities, classrooms, vehicles, drivers, departments, and equipment.
- `vue-apps/login-app.js` — Vue 3 app for `admin.html` login screen.
- `vue-apps/facilities-app.js` — Vue 3 app for `index.html` Facilities Showcase & lazy-loaded photo gallery modal.
- `vue-apps/reports-app.js` — Vue 3 app for `dashboard.html` Reports (filtered stats, Integrity PDF + SheetJS Excel export).

### Controllers Layer (`js/controllers/`)
- `calendar-controller.js` — Wires `index.html` FullCalendar + `public_schedule` live listener + modal clicks.
- `booking-controller.js` — Wires `booking.html` Internal/External forms, validation, PDF magic bytes, conflict check, submit, & receipt upload.
- `dashboard-controller.js` — Main `dashboard.html` brain: auth guard, live profile revocation, bookings listener, search/filter/Conflicts tab, approve/deny/archive/delete, daily 30-day denied auto-purge.
- `special-booking-controller.js` — Handles `+ Special Booking` modal (auto-approved, still live conflict-checked).
- `facility-controller.js` — Admin CRUD for Facilities, gallery photos, & Classrooms.
- `vehicle-controller.js` — Admin CRUD for Vehicles & Drivers.
- `department-controller.js` — Admin CRUD for Departments & Office Heads (auto-UPPERCASE).
- `equipment-controller.js` — Admin CRUD for reservable Equipment.
- `settings-controller.js` — Admin Booking ID prefix/reset & Staff PDF Signatories/FIC contact email.
- `account-controller.js` — Admin Staff Account creation (Admin & FIC), activation/deactivation, last-active-Admin guard.
- `activity-log-controller.js` — Admin monthly Audit Log viewer, actor filter, & monthly purge.
- `data-management-controller.js` — Admin Excel/JSON backups, JSON restore, Yearly Archiving/Restore, Denied purge, & Testing Mode toggle.

---

## Extra 6: Top 17 Panelist Q&A Flashcards

*(Tap each question in Obsidian to reveal the answer!)*

> [!question]- Q1: Why Firebase Firestore instead of MySQL?
> Because our system relies on **real-time updates**—when staff approve a booking, the public calendar updates instantly, and new requests trigger a live dashboard bell/chime without refreshing (`onSnapshot`). Firestore also gives us built-in Firebase Auth and atomic transactions (`runTransaction`), while we still paired it with Hostinger PHP for SMTP emails and IP rate limiting.

> [!question]- Q2: Isn't your Firebase API key exposed on the frontend?
> No—in Firebase's security model, the web `apiKey` is only a public project identifier, not a secret password. Real access control is enforced on Google's servers by `firestore.rules` and Firebase Auth JWT tokens. Even with the key, unauthenticated users cannot read private bookings, change roles, or bypass rules.

> [!question]- Q3: What stops a hacker from using DevTools to bypass JS validation or become Admin?
> Frontend JS checks are only for UX. Every security boundary is enforced server-side:
> 1. `firestore.rules` checks `users/{uid}` directly on Google's servers (`isSuperAdmin()`, `isFacilityInCharge()`), blocks role escalation (`role == resource.data.role`), validates booking fields, and checks working hours using Google's `request.time` server clock.
> 2. `api/rate-limit.php` and `api/send-email.php` enforce origin allowlists, rate limits, and single-use tokens on Hostinger.

> [!question]- Q4: How do you protect personal data (Data Privacy Act) if the calendar is public?
> We separate private and public data at the database level. Only logged-in Staff can read `bookings`, `letters_of_intent`, and `receipts`. The public calendar only reads `public_schedule` (zero PII—just facility, date, time, userType, status). External receipt uploads look up a one-way `SHA-256(RefID|Email)` hash in `booking_lookup` with `allow list: if false`.

> [!question]- Q5: What if two people book the exact same room at the exact same second?
> Two layers protect it:
> 1. `BookingModel.create()` uses `db.runTransaction()` to increment `settings/bookingId` atomically, so two concurrent submissions never get duplicate Reference IDs.
> 2. Only `Approved` bookings lock a slot—when staff clicks **Approve**, `getApprovedConflictsLive()` runs a fresh Firestore check across facilities, classrooms, vehicles, and drivers and **hard-blocks** approval if there is any overlap.

> [!question]- Q6: How do you stop someone from spamming 50 fake bookings or replaying emails in Burp Suite?
> `api/rate-limit.php` enforces **3 submissions / 5 min per email** and **5 / 5 min per IP** using `flock(LOCK_EX)` and returns HTTP `429`. When allowed, it mints a single-use `emailToken` bound to that email & IP; `api/send-email.php` atomically burns that token via `rename()`, enforces a 24-hour `O_CREAT|O_EXCL` idempotency lock (`HTTP 409`), and caps outgoing emails (3/5min per recipient, 5 submission/5min per IP, 12 total/10min per IP).

> [!question]- Q7: What if someone renames a malicious `.exe` or `.html` to `letter.pdf` and uploads it?
> We don't trust just the extension or MIME type. `hasPdfMagicBytes()` in `booking-controller.js` reads the first 5 raw binary bytes via `FileReader.readAsArrayBuffer` to verify the `%PDF-` signature (`0x25 0x50 0x44 0x46 0x2D`) and enforces a 700 KB limit. Server-side `firestore.rules` also enforces `mimeType == 'application/pdf'` and `< 1 MB`, and files are never executed on the server.

> [!question]- Q8: How do you prevent XSS (`<script>` injection) and Email Header Injection?
> Every user-supplied value rendered in HTML goes through `Utils.escapeHtml()`, and URLs go through `Utils.sanitizeUrl()` (blocking `javascript:` URIs). All 4 pages enforce a strict `Content-Security-Policy` header, and `.htaccess` sets `X-Content-Type-Options: nosniff` and `X-Frame-Options: SAMEORIGIN`. In PHP, `cleanHeaderValue()` strips `\r`, `\n`, and `\0` from all email fields.

> [!question]- Q9: Why have BOTH an Admin and a Facility-In-Charge role?
> **Principle of Least Privilege.** The FIC focuses purely on daily booking operations (approve/deny, drivers, special bookings, signatories, print-only tamper-evident PDF reports), while only the True Admin controls campus catalogs, staff accounts, audit logs, backups/restores, yearly archiving, and `testingMode`—with password re-authentication required before destructive or restore actions.

> [!question]- Q10: Why can't staff permanently delete Approved bookings?
> To preserve institutional audit trails and prevent accidental data loss. Past years are moved out of the active queue using non-destructive **Yearly Archiving** (restorable anytime). Permanent deletion is strictly limited by `firestore.rules` to **`Rejected` (Denied)** bookings—either manually by Admin after archiving, or automatically **30 days after denial**.

> [!question]- Q11: Why didn't you use React / Laravel / pure PHP?
> We chose lightweight modular MVC JS + Vue 3 CDN + Firebase + minimal Hostinger PHP because our target hosting is standard shared hosting (Hostinger) without needing a Node.js server or paid VPS, while still getting real-time Firestore sync, instant deployment, zero heavy server maintenance, and clean MVC modularity.

> [!question]- Q12: What happens if the PSGC address API or Hostinger email endpoint goes down?
> Both have graceful fallbacks:
> - If the PSGC Philippine address API fails, `address-service.js` runs `enableManualAddress()` so External users can still type their address manually.
> - If `api/send-email.php` is unreachable due to a network outage, `email-service.js` falls back to **EmailJS** (but NEVER falls back on `4xx` security rejections like `403`, `409`, or `429`!).

> [!question]- Q13: What happens if a user double-clicks Submit, or loses internet mid-submit?
> Every form has an `isSubmitting` mutex lock that disables the Submit button with a loading spinner until the request finishes, preventing duplicate clicks. And because `BookingModel.create()` uses a Firestore transaction, either ALL documents save cleanly together or NONE of them save—no half-broken bookings.

> [!question]- Q14: What are your system's current limitations & future recommendations?
> *(Panelists LOVE honest, thoughtful engineering reflection!)*
> 1. **Online Payment Integration:** External requesters currently pay physically at the SIC Business Office and upload a receipt photo; a future version can integrate GCash/PayMaya payment gateways (e.g., PayMongo) for automatic verification.
> 2. **SMS Notifications:** Currently notifications are email + dashboard alerts; future work can add SMS notifications for requesters without constant internet access.
> 3. **File Storage Scaling:** Currently PDFs/receipts are stored cleanly in separated Firestore collections under 1 MiB to stay on Firebase's free Spark tier; if attachment sizes grow beyond 1 MB in the future, they can migrate seamlessly to Firebase Cloud Storage or S3.

> [!question]- Q15: If I ask you to edit a feature right now, what do you edit and what must you run?
> We never edit `dist/*.min.js` directly! We edit the modular source file in `js/` (e.g., `js/controllers/` or `js/models/`) or `css/`, then run **`npm run build`** (`scripts/build-prod.js`) to regenerate the minified/obfuscated bundles in `dist/`, and hard-refresh the browser (`Ctrl + Shift + R`). If we change security rules, we edit `firestore.rules` and publish it in Firebase Console.

> [!question]- Q16: The school's domain uses PHP Laravel + MySQL. How can your system be included in theirs?
> **Two practical ways (remember: "Subdomain today, swap `js/models/` later"):**
> 1. **Immediate Integration via Subdomain (Recommended / Decoupled Architecture):** Deploy on a school subdomain like `reservations.sic.edu.ph` and link it from the main Laravel portal—just like universities separate Enrollment, LMS, and Library systems. It runs on the same Apache/PHP hosting with **zero risk of breaking the main Laravel site** and **zero extra load on their MySQL server**.
> 2. **Easy Migration to Laravel + MySQL Thanks to Strict MVC:** Because **ONLY `js/models/`** talks to Firebase, none of our HTML, Views, Controllers, Calendar, or PDF Generator depend on Firestore directly. To move into MySQL later, the frontend stays untouched—only swap `js/models/*.js` to call Laravel REST API endpoints (`fetch('/api/...')`). Our 14 Firestore collections already map almost 1-to-1 to normalized MySQL tables, and we already support full JSON/Excel export!
> 3. **Why Firebase first?** Real-time `onSnapshot` calendar & bell alerts work out of the box without paying for/maintaining a separate WebSocket server (like Pusher or Laravel Reverb) on shared hosting. For future SSO, Laravel can issue Firebase Custom Auth Tokens so staff sign in with one account.

> [!question]- Bonus — Q17: Did you use AI tools to build this?
> *"Yes, we used AI coding assistance as a development productivity tool—just like modern software teams use copilots. We defined the requirements around San Isidro College's actual reservation workflow, structured the codebase in MVC, and reviewed and tested every security rule, conflict check, PDF form, rate limiter, and deployment ourselves."*

---

## Extra 7: Defense Day Checklist, Live Demo Edit & Rescue Plan

### Quick Live Demo Trick: Changing the Idle Timeout to 30 Seconds
If a panelist asks to see the 30-minute auto-logout happen live in **30 seconds**:
1. Open **`js/core/idle-timeout.js`** (lines **14–16**):
   ```js
   const IDLE_LIMIT_MS      = 30 * 1000; // 30 seconds (for demo)
   const WARNING_BEFORE_MS  = 10 * 1000; // Warn with 10s left (at 20s)
   const CHECK_INTERVAL_MS  = 1000;      // Check every 1 second
   ```
2. Run **`npm run build`** in the terminal (so `dist/dashboard.min.js` updates!).
3. Hard-refresh the browser (**`Ctrl + Shift + R`**) and don't move the mouse for 20s → warning modal pops up counting down `0:10` → auto-logs out at `0:00` to `admin.html?reason=idle`.
4. **After the demo:** Change those 3 lines back to `30 * 60 * 1000`, `2 * 60 * 1000`, and `5000`, then run `npm run build` again!

### 5-Minute Pre-Defense Setup
- [ ] **Check Testing / Backdate Mode** (Log in as True Admin → Data Management):
  - Turn **ON** if your defense is outside 8 AM–5 PM PHT or you want to demo booking a date < 3 days from today.
  - Turn **OFF** if panelists specifically ask to test the 3-day advance lock & 8 AM–5 PM restriction!
- [ ] **Have 2 test accounts ready:** 1 True Admin login + 1 Facility-In-Charge login (open in two browser profiles or normal + Incognito so you can demo live role differences & instant mid-session revocation!).
- [ ] **Hard Refresh (`Ctrl + Shift + R`)** to ensure the browser has the latest `dist/*.min.*` bundles.
- [ ] **Have `api/smtp-credentials.php` active on Hostinger** and your own test inbox open so panelists can see the live confirmation/approval PDF email arrive!
- [ ] **Open VS Code ready** with `firestore.rules`, `js/models/booking-model.js`, `js/controllers/booking-controller.js`, and `js/controllers/dashboard-controller.js` pinned in tabs.

### The 3-Step Blank-Out Rescue Plan
> [!warning] Never Say "I Don't Know, AI Made It." Do This Instead:
> 1. **Buy 3 seconds calmly:** *"Let me open the exact module so I give you the accurate implementation."*
> 2. **Pick the right folder using MVC:** Database? `js/models/`. Button/form logic? `js/controllers/`. PDF/Email/RateLimit? `js/services/`. Security? `firestore.rules` or `api/`.
> 3. **Press `Ctrl + F` in VS Code** for the keyword (`conflict`, `magic`, `archive`, `role`, `email`) and read the header comment & function name out loud. Panelists respect calm code navigation way more than memorized trivia!
