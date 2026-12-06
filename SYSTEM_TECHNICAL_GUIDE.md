# San Isidro College Digital Reservation System — Technical & Security Defense Guide

> **Purpose:** This document is a complete technical reference for explaining how the **San Isidro College (SIC) Digital Facility & Vehicle Reservation System** (`https://sicreservations.com`) is architected, how each feature works under the hood, and every security control protecting the system during testing and technical evaluation.

---

## 1. 60-Second System Summary (How to Introduce It)

> *"The San Isidro College Digital Reservation System is a full-stack web application hosted on Hostinger (`sicreservations.com`) with a **Hybrid Serverless + PHP Backend** architecture. The frontend follows a strict **MVC (Model–View–Controller)** architecture paired with **Vue.js 3** for reactive modules and **Bootstrap 5** for layout. Real-time data persistence and authentication run on **Google Firebase (Cloud Firestore & Firebase Authentication)** with server-enforced **Role-Based Access Control (RBAC)** in `firestore.rules`. Server-side email notifications (with PDF attachments) and anti-spam rate limiting run on **Hostinger PHP endpoints** (`api/send-email.php`, `api/rate-limit.php`). For production, all JavaScript and CSS are compiled, minified, and obfuscated via a custom **Node.js build pipeline** (`dist/*.min.*`) while raw source files are blocked at the Apache level via `.htaccess`."*

---

## 2. How the System Was Built (Architecture & Tech Stack)

### 2.1 Technology Stack

| Layer | Technology | Role in the System |
| :--- | :--- | :--- |
| **Architecture** | **MVC (Model–View–Controller) + Vue.js 3** | Clean separation between data access (`js/models/`), UI rendering (`js/views/`, `js/vue-apps/`), external integrations (`js/services/`), and business logic (`js/controllers/`). |
| **Frontend UI** | **HTML5, Modular CSS3, Bootstrap 5.3.3 Grid, Vue.js 3.5.13** | Responsive UI across desktop and mobile; Vue 3 drives the Login portal (`admin.html`), Facilities Showcase & Gallery (`index.html`), and Reports/Excel Export (`dashboard.html`). |
| **Database & Auth** | **Firebase Cloud Firestore & Firebase Authentication** | Real-time NoSQL cloud database with live `onSnapshot` listeners, atomic transactions, and server-side RBAC enforcement via `firestore.rules`. |
| **Server-Side Backend** | **Hostinger PHP 8 + Apache (`.htaccess`)** | Handles SMTP email delivery with MIME PDF attachments (`api/send-email.php`), file-locked rate limiting (`api/rate-limit.php`), HTTP security headers, and source-file blocking. |
| **Production Build** | **Node.js (`scripts/build-prod.js`) — Terser, `javascript-obfuscator`, CleanCSS** | Bundles 40+ modular JS/CSS source files into 4 minified/obfuscated JS bundles and 4 minified CSS bundles inside `dist/` with **zero source maps**. |
| **Libraries** | **FullCalendar 6**, **jsPDF 2.5**, **SheetJS (XLSX 0.20.3)**, **PSGC GitLab API** | Live availability calendar, official SIC 2-copy PDF reservation forms, Excel analytics exports, and official Philippine Region → Province → City → Barangay cascading address dropdowns. |

---

### 2.2 MVC Architectural Rules (Why the Code Is Structured This Way)

Instead of putting database queries, HTML generation, and button handlers into one giant script, the codebase enforces four strict boundaries:

1. **Core Layer (`js/core/`)** — Shared infrastructure: Firebase initialization (`firebase-config.js`), XSS/date/validation utilities (`utils.js`), role session state (`session.js`), 30-minute idle auto-logout (`idle-timeout.js`), scoped logger (`logger.js`), responsive navbar (`navbar.js`), and live-domain client deterrent (`protect.js`).
2. **Model Layer (`js/models/`)** — The **only** files permitted to call Firestore (`db.collection(...)`) or Firebase Auth (`auth.*`):
   - `booking-model.js`, `auth-model.js`, `user-model.js`, `facility-model.js`, `vehicle-model.js`, `classroom-model.js`, `driver-model.js`, `department-model.js`, `settings-model.js`, `activity-log-model.js`.
3. **Service Layer (`js/services/`)** — Reusable business integrations:
   - `pdf-service.js` (generates official Internal & External SIC PDF forms using `jsPDF`)
   - `email-service.js` (sends transactional notifications via `api/send-email.php` with EmailJS fallback)
   - `rate-limit-service.js` (coordinates server-side `api/rate-limit.php` + client-side `localStorage` cooldown)
   - `address-service.js` (fetches live Philippine geographic hierarchy from PSGC API)
   - `notification-service.js` (real-time notification bell, audio chime, and desktop alerts for new bookings)
4. **View Layer (`js/views/` & `js/vue-apps/`)** — Pure DOM/Vue rendering; never calls Firestore directly.
5. **Controller Layer (`js/controllers/`)** — Connects user events, input validation, Services, Models, and Views across the 4 pages:
   - `index.html` → `dist/home.min.js` + `dist/home.min.css`
   - `booking.html` → `dist/booking.min.js` + `dist/booking.min.css`
   - `admin.html` → `dist/admin.min.js` + `dist/admin.min.css`
   - `dashboard.html` → `dist/dashboard.min.js` + `dist/dashboard.min.css`

---

### 2.3 Cloud Firestore Data Architecture (14 Collections)

A common question from IT evaluators is *"Why are there multiple collections instead of just one `bookings` table?"* We intentionally split collections for **security (PII isolation)** and **performance (Firestore's 1 MiB document size limit)**:

| Collection | Purpose | Who Can Read | Who Can Write |
| :--- | :--- | :--- | :--- |
| **`bookings`** | Full confidential booking records (names, emails, phone numbers, addresses, purposes, denial reasons, archive metadata). | **Staff only** (Admin & FIC) | Public create (validated + atomic counter); Staff (Admin & FIC) update/approve/deny; Admin archives/restores; permanent delete restricted strictly to **Denied** records (Admin anytime or 30-day auto-purge). |
| **`public_schedule`** | **Sanitized mirror** containing ONLY non-sensitive schedule fields (`facility`, `classroom`, `vehicle`, `userType`, `status`, dates/times). Powers the homepage calendar & public Approved-conflict submission block without leaking any personal data. | Public | Atomic mirror on create; Staff updates; Public limited transition (`Pending Payment` → `Payment Under Review`). |
| **`booking_lookup`** | **Privacy-preserving index** keyed by `SHA-256(ReferenceID\|Email)`. Lets external users upload receipts without being able to read or list anyone else's booking. | Exact `get` only (`allow list: if false`) | Atomic create with booking; Admin updates; deleted when parent Denied booking is deleted/purged. |
| **`letters_of_intent`** | External requesters' Letter of Intent PDFs (separated to stay safely under Firestore's 1 MiB doc cap). | **Staff only** | Atomic create with booking (`mimeType == 'application/pdf'`, `< 1 MB`); immutable (`update: false`). |
| **`receipts`** | External payment receipt images (separated for size & privacy). | **Staff only** | Public create ONLY during atomic `Pending Payment` → `Payment Under Review` transition (`< 1 MB`). |
| **`facilities` / `facility_images`** | Campus facilities metadata & separate high-res photo galleries (avoids slow reads & 1 MiB cap). | Public | **Admin only** |
| **`vehicles` / `drivers` / `classrooms` / `departments` / `equipments`** | Dynamic lookup catalogs (including reservable equipment with form visibility/max quantity and automatic CAPITAL-LETTER Office Head names) managed from the Admin Dashboard so forms never require code edits when campus resources change. | Public | **Admin only** |
| **`users`** | Staff role profiles (`role: 'admin' \| 'facility_incharge'`, `status: 'Active' \| 'Inactive'`). | Own profile or **True Admin** | **True Admin only** (can create FIC or additional Admin accounts; cannot escalate existing roles, self-deactivate, or remove the last active Admin). |
| **`activity_logs`** | Tamper-proof audit trail of logins, approvals, denials, archiving, 30-day purges, report exports, edits, and backups. | **True Admin only** | Active staff create (verified UID/role); **`allow update: if false`** (immutable); True Admin monthly purge. |
| **`settings/bookingId`** | Sequential ID format (`SIC-2026-001`) and atomic counter. | Public | **Admin** configures/resets; staff/public booking transactions can ONLY increment `nextSequence` by `+1`. |
| **`settings/signatories`** | Official PDF signatory names/titles + FIC contact email (`rgantalao@sic.edu.ph`). | Public | **Staff (Admin & FIC)** |
| **`settings/system`** | Global security switch (`testingMode`: toggles 3-day advance lock, past-date lock, and working-hours guard). | Public | **True Admin only** |

---

## 3. How Every Major Feature Was Designed & Added

### 3.1 Public Landing Page & Synchronized Availability Calendar (`index.html`)
- **Facilities Showcase (`facilities-app.js`):** Vue 3 loads active facilities dynamically from Firestore, displays cards with thumbnails, and lazy-loads full photo galleries from `facility_images` when a facility modal opens.
- **Availability Calendar (`calendar-view.js`, `calendar-controller.js`):** Powered by FullCalendar 6 reading from `public_schedule` (zero PII exposed).
  - **Single-Source Color Map:** `CalendarView.buildFacilityColorMap()` assigns deterministic high-contrast colors to all 8 canonical facilities, normalizes naming variations (`SMDC Conference Room` / `SDMC Conference Room` / `Conference Room`), gives **Vehicles** a dedicated rose-pink swatch (`#db2777`), and automatically assigns collision-free colors to any newly added facility (16-color palette + deterministic golden-angle HSL overflow).
  - **Async Race-Condition Fix:** Whenever `FacilityModel.getActive()` finishes loading, `CalendarController` updates the legend and immediately re-renders approved events so calendar event pills (`eventDisplay: 'block'`) and legend swatches are always 100% synchronized.
  - **Click-to-Check Availability:** Clicking any date opens a modal listing every facility's booked time slots for that date with direct deep-links (`booking.html?date=...&facility=...`).

### 3.2 Internal & External Reservation Forms (`booking.html`, `booking-controller.js`)
- **Dual Workflow:**
  - **Internal Reservations (SIC Staff/Faculty):** Restricted to `@sic.edu.ph` or `@gmail.com` emails, pre-filled campus address, dynamic Department → Office/School cascade (auto-filling Dean/Office Head), live 11-digit Philippine mobile validation (`09XXXXXXXXX`), live same-day end-time enforcement, and immediate `Pending` status.
  - **External Reservations (Outside Organizations):** Cascading Philippine address selector (PSGC API), required **Letter of Intent PDF upload** (checked by extension, MIME, 700 KB size, and binary `%PDF-` magic bytes), starts in `Pending Payment` status, generates an immediate downloadable Request PDF for Business Office payment, and includes a dedicated **Upload Receipt** tab using the hashed `booking_lookup` index.
- **Atomic Sequential Booking IDs (`BookingModel.create`):** Uses `db.runTransaction()` so concurrent submissions never generate duplicate Reference IDs (`SIC-2026-001`, `SIC-2026-002`, ...) and atomically writes `bookings`, `public_schedule`, `booking_lookup`, and `letters_of_intent` together.
- **Automated Schedule Conflict Prevention (Form-Level):** Queries `public_schedule` live as the user picks dates/times and again before submitting (prior to consuming rate-limit quota). Overlapping an **Approved** booking displays a red blocking alert and **disables Submit** so double-booking requests cannot be sent; overlapping only a **Pending** request displays an amber warning and still allows submission.
- **Optional Fields Defaulting to `N/A`:** Middle Initial (Internal, External, and Special Booking) and External Organization Name, Office/Department, and Position are optional and automatically normalize blank inputs to `N/A` via `Utils.orNA()`.
- **Double-Submit Protection & Live Field Error Clearing:** Every form uses an `isSubmitting` lock + disabled submit button with loading spinner, and clears inline error states immediately as the user corrects inputs.

### 3.3 Official PDF Form Generator (`pdf-service.js`)
- Dynamically builds print-ready **Request for the Use of Facilities/Vehicles/Equipment (RFUFVE)** PDFs right in the browser using `jsPDF`:
  - **Internal:** 2-copy layout with dynamic signatories loaded from `settings/signatories` (General Admin Service Coordinator approval).
  - **External:** Full layout with VP for Administration & Finance approval block.
  - Handles multi-line text wrapping for equipment lists and checkbox alignment (`SDMC Conference Room`, vehicles, etc.).
  - Embedded as an actual PDF attachment in approval emails (and early submission emails for External requesters).

### 3.4 Native Hostinger PHP Email System (`api/send-email.php`, `email-service.js`)
- Replaced third-party-only email limits with a native PHP mailer on Hostinger (`reservations@sicreservations.com`) supporting **HTML + plain-text MIME multipart messages**, **direct PDF attachments**, and an `EmailJS` fallback.
- **Denial Reason Workflow:** When the FIC clicks **Deny**, `#denyBookingModal` requires a written explanation (with 4 quick-fill reason chips), saves `denialReason` on the booking and in `activity_logs`, displays it in Reservation Details, and includes it clearly inside the denial email.
- **FIC Contact Footer & Reply-To:** Every email automatically sets `Reply-To` and displays a "Questions or Clarifications?" footer pointing to the editable Facility-in-Charge email (`rgantalao@sic.edu.ph`, configurable in Dashboard Settings).

### 3.5 Dual-Role Management Portal (`admin.html`, `dashboard.html`)
- **Role-Based Access Hierarchy (2 Distinct Roles):**
  - **True Administrator (`admin`):** Full access to the entire portal—manages Reservations (View, Approve, Deny, Assign Drivers, `+ Special Booking`), Facilities & Classrooms, Vehicles & Drivers, Departments (with automatic CAPITAL-LETTER Office Head names), Booking ID Settings, PDF Signatories, Reports (**PDF + Excel**), Staff Accounts (can add both **Administrator** and **Facility-In-Charge** accounts, with self-protection and last-active-Admin safeguards), Immutable Activity Logs, Backups/Restores, **Yearly Archiving** (past years only), deleting **Denied** bookings, and the global **Testing / Backdate Mode** switch.
  - **Facility-In-Charge (`facility_incharge`):** Focused strictly on daily operations—**Managing Bookings** (View, Approve, Deny, Assign Drivers, `+ Special Booking`, view-only Archived tab), **Reports** (**print-only Integrity PDF only**), and **PDF Signatories**. All administrative and catalog setup pages are hidden from the FIC sidebar/topbar and blocked in `firestore.rules`.
- **Two-Step Archive-Before-Delete, Yearly Archiving & 30-Day Denied Retention:** Important reservation documents can never be permanently deleted directly from the active list. Clicking **Delete** on an active **Denied** booking moves it to the **Archived** tab first (`BookingModel.archiveOne`), where an Admin can either **Restore** it or **Permanently Delete** it (with password re-authentication). Both `BookingModel.remove()` and `firestore.rules` (`resource.data.status == 'Rejected' && resource.data.archived == true`) enforce this two-step safety net server-side. Approved and Pending records are archived non-destructively via **Yearly Archiving** (past years only), and Denied bookings also auto-delete **30 days after denial** (`deniedAt`).
- **Approval Schedule Conflict Hard-Block & Side-by-Side Conflicts Filter (`BookingModel.buildConflictIndex` / `findApprovedConflicts` / `getApprovedConflictsLive`):**
  - A dedicated **`Conflicts`** filter tab (and sidebar link) groups **both** `Pending ↔ Pending` and `Pending ↔ Approved` overlapping reservations side-by-side, displays exact **Date & Time Submitted** in a dedicated `Submitted` column, and ranks each group with **`#1 First Submitted`** vs. **`#2 Later Request`** badges for fair First-Come, First-Served review. Clicking any conflict badge jumps directly to that pair.
  - Clicking **Approve** (from the table or details modal) runs a fresh live Firestore check against all `Approved` bookings across facilities (with alias normalization), exact classrooms (`Room 101` vs `Room 101`), vehicles, and assigned drivers.
  - If an overlap exists, approval is **hard-blocked** and `#approveConflictModal` displays every conflicting Approved booking's Reference ID, requester, resource, schedule, and purpose—with a one-click **Deny This Request** button that opens the Denial modal pre-filled with the conflicting Reference ID.
  - The same conflict check also guards **`+ Special Booking`** submissions (which auto-approve immediately and automatically email the requester the **Approved** notification with the attached RFUFVE PDF form) while preserving the staff member's form inputs if blocked.
- **Integrity Reports (`reports-app.js`, `pdf-service.js`):** FIC downloads print-only Integrity PDF reports (`userPermissions: ['print']` locked with a per-export random owner password, stamped with Generator info, timestamp, page numbers, and a 12-character SHA-256 verification code recorded in `activity_logs` as `REPORT_EXPORT`). Admins can download either the Integrity PDF or multi-sheet `.xlsx` Excel reports.
- **Usability, Validation & Audit Polish (`facility-controller.js`, `account-controller.js`, `activity-log-controller.js`, `notification-service.js`):**
  - **Facility Catalog Validation:** Adding or editing a facility requires all metadata fields (`Name`, `Description`, `Capacity`, `Status`, `Show in Booking Form`, and at least one Amenity/Feature tag) while keeping Facility Photos optional.
  - **Structured Staff Account Profiles:** Creating, editing, or registering FIC/Admin accounts uses separated `Last Name`, `First Name`, and `Middle Initial` (defaulting to `N/A`, displayed as `Last, First M.`) and strictly enforces 11-digit Philippine mobile numbers (`09XXXXXXXXX`).
  - **Plain-English Activity Logs & Notification Center:** Every entry in Activity Logs (table and Excel export) translates internal fields into plain-English sentences for non-technical staff, and the Notification Center provides both **Read All** (clears unread badges while preserving alert history) and **Clear** (removes history). Public footer links and the login screen consistently display **"FIC and Admin Portal"**.

---

## 4. Complete Security Architecture (Defense-in-Depth)

If IT experts ask *"What security measures are implemented?"*, you can walk through these **10 concrete layers**—none of these are cosmetic; every critical rule is enforced server-side.

### 1. Server-Side Role-Based Access Control (`firestore.rules`)
- Even if a malicious user opens DevTools and modifies JavaScript to bypass UI checks (`Session.requireAdmin` / `Session.requireFic`), **Cloud Firestore Security Rules reject unauthorized reads/writes at Google's servers**.
- Role checks (`isSuperAdmin()`, `isFacilityInCharge()`, `hasActiveProfile()`) read the authenticated user's `users/{uid}` document directly on the server.
- **Privilege Escalation Prevention:** `firestore.rules` guarantees `request.resource.data.role == resource.data.role` on updates (roles cannot be escalated after creation), allows Admins to create either `facility_incharge` or `admin` accounts, forbids self-deactivation/self-deletion (`userId != request.auth.uid`), and the UI prevents removing or deactivating the last active Administrator.
- **Real-Time Mid-Session Revocation:** `dashboard-controller.js` subscribes to `UserModel.listenProfile(user.uid)`. If the Admin deactivates or removes a staff account while they are logged in, their session is terminated immediately and redirected to `admin.html?reason=revoked`.

### 2. Zero-PII Public Data Isolation & Cryptographic Receipt Lookup
- The `bookings`, `receipts`, and `letters_of_intent` collections have **`allow read: if isStaff();`**—an unauthenticated visitor can **never** query or scrape requester names, emails, phone numbers, addresses, or payment receipts.
- Public features read only from `public_schedule` (stripped of all PII).
- External receipt upload verifies identity using a **`SHA-256(ReferenceID|Email)`** hash stored in `booking_lookup/{hash}` with **`allow list: if false;`**. Attackers cannot enumerate booking IDs or guess receipt upload endpoints.

### 3. Authentication & Session Hardening
- **Firebase Authentication** handles password hashing, token signing (JWT), and automatic brute-force lockout (`auth/too-many-requests`).
- **Anti-Enumeration Login Errors (`login-app.js`):** Wrong email and wrong password both display the exact same generic message (`"Invalid email or password. Please try again."`) so attackers cannot probe which staff emails exist.
- **Secondary App Account Creation (`auth-model.js`):** Creating a new FIC account uses a temporary isolated Firebase App instance with `Persistence.NONE`, so the Admin's session token is never swapped or exposed.
- **30-Minute Idle Auto-Logout (`idle-timeout.js`):** Tracks user interaction across browser tabs via `localStorage`, shows a 2-minute countdown modal at minute 28, logs `AUTH_LOGOUT (idle_timeout)`, and signs the user out automatically at minute 30.
- **Password Re-Authentication (`ui-view.js`, `auth-model.js`):** Before high-risk Admin actions (deleting a booking, removing a staff account, mass monthly delete, purging logs, restoring a backup), the Admin must re-enter their password verified via `user.reauthenticateWithCredential()`.

### 4. Anti-Spam Rate Limiting & Abuse Controls (NFR-02)
- **Server-Side Booking Rate Limiter (`api/rate-limit.php`):** Enforces **max 3 submissions per 5 minutes per email** and **max 5 submissions per 5 minutes per IP** using atomic POSIX file locking (`flock(LOCK_EX)`) with SHA-256 hashed bucket keys and proper `HTTP 429 Too Many Requests` + `Retry-After` headers.
- **Client-Side Mirror & Countdown (`rate-limit-service.js`):** Mirrors the 5-minute window in `localStorage` and shows a friendly inline warning banner with remaining wait time, plus `isSubmitting` mutex locks preventing double-clicks.
- **Email Endpoint Anti-Replay & Burp Suite Hardening (`api/send-email.php` + `api/rate-limit.php`):**
  - **Single-Use Submission Token:** `api/rate-limit.php` mints a cryptographically random 64-hex-char `emailToken` bound to the requester's email and IP (3-minute TTL). `api/send-email.php` atomically claims and burns it via kernel `rename()` on first use—blocking Burp Repeater/Intruder replays even if the attacker alters `reference_id`.
  - **Atomic Idempotency Lock (`O_CREAT | O_EXCL`):** Locks `SHA-256(reference_id | status | to_email)` for 24 hours across parallel threads (`HTTP 409 Conflict` on duplicates).
  - **Concurrency-Safe `flock(LOCK_EX)` Rate Limits:** Enforces max **3 emails / 5 min per recipient**, **5 submission emails / 5 min per IP**, and **12 total emails / 10 min per IP**, plus a 4 MB payload cap (`HTTP 413`) and strict Origin/Referer allowlisting (`HTTP 403`).
  - **No Client Fallback on 4xx Rejections (`email-service.js`):** Intentional server rejections (`HTTP 400/403/409/429`) never fall back to EmailJS.

### 5. Input Validation, XSS Prevention & Injection Protection
- **XSS Sanitization (`utils.js`):** Every dynamic value injected into HTML passes through `Utils.escapeHtml()` (`&`, `<`, `>`, `"`, `'`). All image/PDF URLs pass through `Utils.sanitizeUrl()`, allowing only `http://`, `https://`, `data:image/`, and `data:application/pdf` (blocking `javascript:` and `data:text/html` payloads).
- **Email Header Injection Protection (`api/send-email.php`):** `cleanHeaderValue()` strips `\r`, `\n`, and `\0` (null bytes) from all email fields before constructing MIME/SMTP headers.
- **Server-Side Payload Validation (`firestore.rules`):** `isValidPublicBooking()` validates string types, lengths (e.g., `purpose <= 2000` chars), allowed statuses (`Pending` / `Pending Payment`), and blocks public users from forging `hasReceipt` or `isSpecialBooking` flags.
- **Backup Restore Whitelisting (`booking-model.js`):** `ALLOWED_RESTORE_FIELDS` strictly strips any unrecognized or tampered fields before restoring JSON backups.

### 6. File Upload Security (Magic-Byte Verification)
- **Letter of Intent PDFs (`booking-controller.js` + `firestore.rules`):** Verified on 4 levels—file extension (`.pdf`), MIME type (`application/pdf`), raw size limit (`<= 700 KB`), AND **binary magic-byte signature verification** (`%PDF-` = `0x25 0x50 0x44 0x46 0x2D`) using `FileReader.readAsArrayBuffer(file.slice(0, 5))` so disguised scripts or executables renamed to `.pdf` are rejected. Firestore Rules also enforce `mimeType == 'application/pdf'` and `< 1,000,000` bytes.
- **Receipt Images:** Re-encoded and compressed via HTML5 Canvas (`Utils.compressImage`), stripping EXIF metadata and enforcing `< 1 MB` in Firestore Rules.

### 7. HTTP Security Headers & Content Security Policy (CSP)
- **Content-Security-Policy (CSP)** meta tags on `index.html`, `booking.html`, `admin.html`, and `dashboard.html` restrict `script-src`, `connect-src`, `style-src`, `img-src`, `frame-src`, `base-uri 'self'`, and `form-action 'self'` to explicitly whitelisted CDNs and Firebase domains.
- **Apache Hardening (`.htaccess`):**
  - `Options -Indexes` & `ServerSignature Off` (disables directory listing & hides Apache version)
  - `X-Content-Type-Options: nosniff` (blocks MIME-type sniffing)
  - `X-Frame-Options: SAMEORIGIN` (blocks clickjacking)
  - `Referrer-Policy: strict-origin-when-cross-origin`
  - `Permissions-Policy: geolocation=(), microphone=(), camera=()`
  - `Header always unset X-Powered-By` (hides PHP version)

### 8. Immutable Audit Trail (`activity_logs`)
- Every sensitive action (login, logout, idle logout, booking approve/deny/delete, special booking creation, resource CRUD, settings change, account creation/deactivation, backup/restore) is logged with actor UID, email, role, target ID, details, and server timestamp.
- Firestore Rules enforce **`allow update: if false;`** so nobody—not even the Admin—can alter past log entries, and validate `actorUid == request.auth.uid` and `actorRole == get(profilePath()).data.role` so actors cannot spoof log entries under another person's identity.

### 9. Server-Enforced Business Rules & Schedule Integrity
- **Atomic Counter Integrity:** Public booking creation in `firestore.rules` requires `counterIncrementedInSameWrite()`, preventing spoofed or out-of-sequence booking IDs.
- **Working-Hours Enforcement:** Public submissions are restricted to **8:00 AM – 5:00 PM Philippine Time (UTC+8)** directly inside `firestore.rules` using Google's trusted `request.time` server clock (cannot be bypassed by changing the user's PC clock), with an Admin-only `settings/system.testingMode` toggle for defense/testing outside office hours.
- **Zero Double-Booking Approval Guard:** Live Firestore conflict check blocks approving overlapping facilities, classrooms, vehicles, or drivers.

### 10. Source Code & Credential Protection
- **Production Build Pipeline (`scripts/build-prod.js`):** Concatenates each page's JS inside a private IIFE (so `firebaseConfig`, `db`, and `auth` are NOT exposed as global Console variables), minifies with **Terser** (stripping comments and `debugger`), obfuscates with **`javascript-obfuscator`** (base64 rotated string arrays, hex identifiers), minifies CSS with **CleanCSS**, and emits **no `.map` source maps**.
- **Server-Side File Blocking (`.htaccess`):** Blocks direct HTTP access (`403 Forbidden`) to `/js/`, `/scripts/`, `/graphify-out/`, `/node_modules/`, `/.git/`, `/.agents/`, `firestore.rules`, `package.json`, `smtp-credentials.php`, `.md`, `.map`, `.log`, and `.bak` files.
- **Credential Hygiene:** Hostinger SMTP password lives exclusively in a server-only `smtp-credentials.php` file ignored by `.gitignore` and blocked by `.htaccess`—never committed to Git.
- **Client Deterrent (`protect.js`) & Production Log Silencing (`logger.js`):** Disables casual right-click (outside inputs) and DevTools shortcuts on the live domain (fully unlocked on `localhost`), and silences `console.log`/`debug`/`info` in production.

---

## 5. IT Panelist / Technical Defense Q&A Cheat Sheet

Use these concise, technically sound answers if evaluators challenge you during testing or defense:

### Q1: *"Why did you use Firebase Firestore instead of a traditional MySQL database?"*
> *"Our system relies heavily on real-time updates—when a Facility-in-Charge approves a booking, the public Availability Calendar updates immediately, and when a new request arrives, the FIC dashboard receives a live notification chime without refreshing. Firestore's real-time `onSnapshot` listeners, built-in Firebase Authentication, and atomic transactions fit that workflow directly, while we still paired it with Hostinger PHP endpoints (`api/send-email.php`, `api/rate-limit.php`) for SMTP mail delivery and server-side IP/email rate limiting."*

### Q2: *"Isn't your Firebase API key visible on the frontend? Is that a security vulnerability?"*
> *"No—by Firebase's official security model, the web `apiKey` is a public project identifier, not a secret password (similar to a public database URL). Actual data security is enforced on Google's servers by `firestore.rules` and Firebase Auth JWT tokens. Even with the API key, an unauthenticated user cannot read `bookings`, `receipts`, `letters_of_intent`, `users`, or `activity_logs`, cannot approve reservations, and cannot escalate privileges. On top of that, our build wraps `firebaseConfig` inside an obfuscated IIFE bundle and restricts authorized domains in Firebase Console."*

### Q3: *"What stops someone from inspecting the JavaScript and bypassing your frontend validation or role checks?"*
> *"Frontend checks are only for user experience. Every critical security boundary is enforced server-side: (1) `firestore.rules` enforces `isSuperAdmin()` and `isFacilityInCharge()` directly against the server's `users/{uid}` document, validates booking field types/lengths/statuses, enforces atomic counter increments, and checks Philippine working hours using Google's `request.time` server clock; (2) `api/rate-limit.php` enforces per-email and per-IP rate limits on the Hostinger server with `flock()`; and (3) `api/send-email.php` verifies allowed origins, caps payload size at 4 MB, sanitizes headers, and rate-limits per IP."*

### Q4: *"How do you protect users' personal information (Data Privacy Act compliance) if the calendar is public?"*
> *"We separate private and public data at the database level. The `bookings` collection—containing names, emails, contact numbers, addresses, and purposes—is strictly `allow read: if isStaff();`. The public homepage calendar and conflict checker read only from a stripped `public_schedule` mirror containing just the facility, date, time, user type, and status. Even external receipt uploads never query `bookings` directly; they look up a one-way `SHA-256(ReferenceID|Email)` hash in `booking_lookup` where listing documents is disabled (`allow list: if false`)."*

### Q5: *"What happens if two users try to submit a booking at the exact same second—won't they get the same Reference ID or double-book a room?"*
> *"Two safeguards prevent that: first, `BookingModel.create()` uses a Firestore atomic transaction (`db.runTransaction`) to increment `settings/bookingId` and write the booking together, guaranteeing unique sequential IDs (`SIC-2026-001`, `002`, ...) even under concurrent requests. Second, even if two people submit for the same time slot, only an `Approved` booking blocks the schedule—and when the Facility-in-Charge clicks **Approve**, the system runs a live Firestore query (`getApprovedConflictsLive`) across all `Approved` bookings and **hard-blocks** approval with a warning modal if any facility, classroom, vehicle, or driver overlaps."*

### Q6: *"How do you prevent someone from spamming 50 fake booking requests in a minute?"*
> *"We implemented multi-layer rate limiting (tested under NFR-02): `api/rate-limit.php` enforces a server-side limit of **3 requests per 5 minutes per email** and **5 requests per 5 minutes per IP** using locked JSON buckets (`flock(LOCK_EX)`) and returns HTTP `429` with a countdown. The frontend mirrors this in `localStorage`, displays a clear banner with the remaining wait time, and uses an `isSubmitting` lock to prevent rapid double-clicks. On the server side, `api/send-email.php` also caps outgoing mail at 20 requests per 10 minutes per IP."*

### Q7: *"What if someone renames a malicious `.exe` or `.html` file to `letter.pdf` and uploads it as a Letter of Intent?"*
> *"We don't trust just the file extension or MIME type. `hasPdfMagicBytes()` in `booking-controller.js` reads the first 5 raw bytes of the file using `FileReader.readAsArrayBuffer` and verifies the binary `%PDF-` signature (`0x25 0x50 0x44 0x46 0x2D`), plus enforces a 700 KB size limit. On the server, `firestore.rules` enforces `mimeType == 'application/pdf'` and `< 1 MB`, and uploaded files are never executed on the server—they are stored as Firestore document data and opened safely via sanitized `Blob` URLs."*

### Q8: *"How do you prevent XSS (Cross-Site Scripting) attacks when requesters type `<script>` tags in the Purpose or Name fields?"*
> *"Every user-supplied string rendered into HTML tables, modals, toasts, calendar popups, and emails is escaped through `Utils.escapeHtml()` (and `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` in `api/send-email.php`). URLs and image/PDF sources pass through `Utils.sanitizeUrl()` to block `javascript:` URIs. As a second layer, all four pages enforce a strict `Content-Security-Policy` header and `.htaccess` sets `X-Content-Type-Options: nosniff` and `X-Frame-Options: SAMEORIGIN`."*

### Q9: *"Why do you have BOTH an Admin role and a Facility-in-Charge role?"*
> *"That follows the **Principle of Least Privilege**. The **Facility-in-Charge** is focused strictly on day-to-day booking operations—approving/denying reservations, assigning drivers, creating Special Bookings, updating PDF Signatories, and downloading tamper-evident print-only PDF reports (with SHA-256 verification codes logged in `activity_logs`)—without access to alter campus catalogs, booking ID counters, staff accounts, archives, or audit logs. The **True Administrator** holds full system oversight across all modules, can add additional Admins, archives past years non-destructively (only Denied bookings can ever be deleted, and they auto-delete after 30 days), and exports either PDF or Excel reports—with password re-authentication required before destructive or archival operations."*

### Q10: *"What if someone tries to open `/js/core/firebase-config.js` or `/firestore.rules` directly in the browser?"*
> *"Apache's `.htaccess` returns `403 Forbidden` for `/js/`, `/scripts/`, `/graphify-out/`, `/node_modules/`, `/.git/`, `firestore.rules`, `smtp-credentials.php`, `.md`, and `.map` files. The HTML pages only load the compiled, minified, and obfuscated bundles from `dist/*.min.js` and `dist/*.min.css`."*

### Q11: *"Wait—what if an IT expert asks if you used AI tools while building this?"*
> Be honest and professional! Never deny using modern tools if asked directly; instead, emphasize **engineering ownership**:
> *"Yes, we used AI coding assistance as a development productivity tool alongside our own design, testing, and iteration—similar to how professional engineers use copilots today. We defined the requirements for San Isidro College's actual reservation workflow, structured it in MVC, reviewed and tested every security rule, conflict check, PDF layout, rate limiter, and Hostinger PHP deployment ourselves, and verified each requirement through structured test cases."*
> Knowing the architecture in **Sections 2–4** above proves you genuinely understand and own your system.

---

## 6. Quick 5-Minute Pre-Testing Checklist

Before letting IT evaluators test `https://sicreservations.com`:

1. **Deploy Latest Build:** Confirm `npm run build` has been run and pushed (`git status` clean, pushed to Hostinger `master`).
2. **Verify `firestore.rules` Is Published:** Confirm the latest `firestore.rules` in this repo matches what is published in Firebase Console → Firestore Database → Rules.
3. **Check Testing Mode Toggle:** In `dashboard.html` (logged in as **True Admin**), verify whether **Testing / Backdate Mode** is ON (if testing outside 8 AM–5 PM PHT or booking dates fewer than 3 days away) or OFF (if evaluators are specifically testing the 3-day advance notice & working-hours restriction!).
4. **Verify Hostinger SMTP File:** Confirm `api/smtp-credentials.php` exists on Hostinger so confirmation, approval (with PDF attachment), and denial emails arrive reliably.
5. **Hard Refresh Browser (`Ctrl + Shift + R`):** Ensure the browser loads the latest `dist/*.min.js?v=28` and `dist/*.min.css?v=28` bundles.
6. **Have Test Accounts Ready:** Keep one **True Admin** login and one **Facility-in-Charge** login handy so you can quickly demonstrate role separation, password re-auth, approval conflict blocking, and denial reason emails.
