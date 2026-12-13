# Capstone Paper Revision Guide

## Digital Reservation System for Streamlined Access to Facilities and Equipment in San Isidro College

**Prepared for:** Group 3 Capstone Team (Christian Jay A. Panchacala, Rynn Frances P. Cabillon, Clarence Clyde Mantiza, Randolf Comonlay, John Paul D. Leones)  
**Source Manuscript Audited:** `G3-ReservationSystemFINAL.pdf` (135 pages, Defense Copy)  
**Target Revised System:** PHP Laravel 11 + MySQL Relational Database + Authenticated Requester Accounts (Zero Firebase)  
**Deployment Target:** San Isidro College Laravel School Domain / Hostinger + Local XAMPP (`http://localhost/bookingsystem/`)

---

## 1. Executive Summary of Panelist Revisions

During the capstone defense, the panelists issued **two major architectural and security directives** that directly affect both the system implementation and the capstone manuscript:

1. **Migrate from Firebase to PHP Laravel 11 + MySQL (Complete Firebase Removal):**
    - **Reason:** San Isidro College's official institutional domain runs on **PHP Laravel**, so the reservation system must match the school's Laravel + MySQL stack for native integration, institutional ownership, and zero third-party BaaS vendor lock-in.
    - **What changes in the system:** Remove Firebase Authentication, Cloud Firestore, `firestore.rules`, `firebase.json`, standalone `api/send-email.php` / `api/rate-limit.php`, and all `gstatic.com/firebasejs/*` scripts. Replace them with a **PHP Laravel 11 MVC** backend, **14 normalized 3NF MySQL (`InnoDB`) relational tables** with foreign keys, **Eloquent ORM**, **Blade templates**, **Laravel Session Authentication & RBAC Middleware**, **Laravel Storage** (private disk storage for LOI PDFs up to **5 MB** and payment receipts up to **5 MB**, symlink-free facility media streaming), **Laravel `RateLimiter`**, and **Laravel `Mail` (SMTP)**.
    - **What stays the same:** The visual design, Bootstrap 5 layout, Vue.js 3 interactive components, FullCalendar 6 live schedule, cascading Philippine PSGC addresses, official `jsPDF` 2-copy/4-copy forms, SheetJS Excel reports, conflict-detection engine, 30-day Denied auto-purge, and 30-minute idle auto-logout remain intact.

2. **Add Authenticated Requester Accounts (Security & Accountability Enhancement):**
    - **Reason:** Under the defended prototype, anyone could submit a reservation using only an email address (even with rate limiting). Panelists required that **requesters must create an account and sign in before submitting a booking** to ensure identity accountability, prevent anonymous spam/impersonation, and enable requesters to securely track their own requests and upload payment receipts.
    - **What changes in the system:**
        - **Public (No Login Required):** Anyone can still browse the Landing Page (`/`), Facilities Showcase, and Live Availability Calendar (`GET /api/public/schedule` — zero PII exposed).
        - **Requester Account Required (`role = 'requester'`):** Both **Internal** (`@sic.edu.ph` / `@gmail.com`) and **External** requesters register and sign in via Laravel's isolated **`requester` session guard** (`users` + 1:1 `requester_profiles` table, Bcrypt password hashing).
        - **Dedicated Requester Portal (`/portal`) & Express Repeat-Booking (`/booking`):** A smart **`Login` / `My Portal`** button in the navigation bar opens the dedicated **Requester Portal (`/portal`)**, where signed-in requesters track all their reservations with KPI status counters, browse an embedded **Live Calendar** (_All Campus Availability_ vs _My Bookings Only_), update their **Profile & Password**, upload External payment receipts via one-click deep-links, and download approved official PDFs. On `/booking`, returning requesters with complete saved profiles automatically get **Express Repeat-Booking Mode** (a compact saved-profile summary card with an _Edit Details_ toggle) so they can jump straight to selecting a facility, date, time, and equipment without re-entering personal information.
        - **Administrator Oversight:** True Administrators can view registered requester accounts and deactivate/reactivate abusive accounts in the Management Portal (triggering immediate mid-session revocation).

---

## 2. Team Task Assignment Quick Reference

| Team Member                     | Role            | Primary Manuscript Sections to Revise                                                                                                        |
| :------------------------------ | :-------------- | :------------------------------------------------------------------------------------------------------------------------------------------- |
| **Rynn Frances P. Cabillon**    | Documenter      | Front Matter (Approval Sheet, Abstract, Lists), Chapters 1, 2, 4, 5, References, Appendices F/H/I, Glossary                                  |
| **Clarence Clyde Mantiza**      | System Analyst  | Chapter 3 Diagrams & Models (Figures 2, 3, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 21), Tables 4, 8, 9, 10, 11, 14, 17                        |
| **Christian Jay A. Panchacala** | Programmer      | Verify Laravel + MySQL schema/API details, export phpMyAdmin ERD, retake system screenshots (Appendix D & Fig. 16), update CV (Appendix G)   |
| **Randolf Comonlay**            | Tester          | Re-execute Appendix C functional tests on Laravel + MySQL build, add `TC-26` to `TC-29` for Requester Accounts & RBAC, update Part C summary |
| **John Paul D. Leones**         | Project Manager | Track revision completion, cross-check figure/table numbering, coordinate adviser/panelist re-validation if required                         |

---

## 3. Master Section-by-Section Revision Guide

> **Page numbers below correspond to the manuscript page numbers** printed at the bottom of `G3-ReservationSystemFINAL.pdf` (Roman numerals `i–xii` for Front Matter, Arabic `1–123` for Chapters 1–5, References, Appendices, and Glossary).

---

### A. Front Matter (pp. ii – xii)

#### 1. Approval Sheet (`p. ii`)

- **Current Issue:** States that requesters submit reservations _"without creating an account; they provide their own email address"_.
- **Revision Action:** Replace the system description paragraph so it reflects authenticated requester accounts and the PHP Laravel + MySQL platform aligned with San Isidro College's Laravel domain.

#### 2. Abstract (`p. iv`)

- **Current Issue:** Explicitly mentions _"without creating an account"_, _"Firebase (Authentication and Cloud Firestore)"_, _"PHP email and rate-limiting services on Hostinger hosting at sicreservations.com"_, and lists `Firebase` as a keyword.
- **Ready-to-Use Replacement Draft (System & Architecture Sentences):**
    > _"The system is a web-based application built on the PHP Laravel 11 framework with a normalized MySQL relational database, aligned with San Isidro College's Laravel web domain, and powered on the client side by HTML5, CSS3, Bootstrap 5, JavaScript, Vue.js 3, FullCalendar, jsPDF, and SheetJS. Visitors may publicly inspect real-time campus facility availability on the landing calendar, while Internal and External requesters must register and sign in to an authenticated requester account before submitting reservation requests, tracking their booking status, or uploading External payment receipts. Staff roles (Administrator and Facility-In-Charge) authenticate via isolated Laravel session guards with server-enforced Role-Based Access Control (RBAC), Bcrypt password hashing, CSRF protection, automated conflict detection, private filesystem storage for Letters of Intent and payment receipts, server-side rate limiting, SMTP email delivery, and an immutable monthly activity log."_
- **Keywords Update (`p. iv`):** Replace `Firebase` with `Laravel, MySQL, Role-Based Access Control (RBAC)`.
- **Note on Evaluation Statistics in Abstract:** Keep the historical evaluation numbers accurate and transparent (see **Section 6: Research Integrity & Evaluation Data** below).

#### 3. List of Tables (`p. ix`)

- Rename `Table 9. Firestore collections (data dictionary)` → **`Table 9. MySQL database tables (data dictionary)`**.
- Verify page numbers of all tables after editing Chapters 1–5.

#### 4. List of Figures (`pp. xi – xii`)

- Fix informal caption on **Figure 25**: remove `(better pic)` from the caption and TOC entry!
- Add/update entries for new screenshots (Requester Sign-In/Registration modal or panel, "My Bookings" requester tracker, phpMyAdmin Relational ERD).
- Re-generate the Word/Google Docs automated List of Tables and List of Figures after all edits so every page number matches.

---

### B. Chapter 1: Introduction (`pp. 1 – 16`)

| Section & Page                                       | Current Text / Problem                                                                                                                                                              | Exact Revision Required                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| :--------------------------------------------------- | :---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | :----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **1.5.1 General Objective (`p. 5`)**                 | Says requesters submit requests _"without creating an account"_.                                                                                                                    | Change to: allow authenticated Internal and External requesters to register/sign in, check real-time availability, submit reservation requests, track approval status, and receive official PDF request forms on a PHP Laravel and MySQL platform integrated with SIC's web domain.                                                                                                                                                                                                                                                                                                              |
| **1.5.2 Specific Objectives (`pp. 5–6`)**            | Obj 1 omits requester authentication; Obj 5 describes two staff roles and omits Laravel/MySQL security controls.                                                                    | **Obj 1:** Add requester account registration/sign-in and personal booking tracking ("My Bookings") alongside public calendar viewing.<br>**Obj 5:** Update to enforce **three-role server-side RBAC** (Administrator, Facility-In-Charge, and Requester) using Laravel session authentication, Bcrypt password hashing, CSRF protection, rate limiting, private file storage, immutable activity logging, and MySQL backups.                                                                                                                                                                    |
| **1.6.1 Scope — User Management (`pp. 6–7`)**        | Lists only two authenticated staff roles and states requesters have no accounts.                                                                                                    | Update to **three authenticated user roles** sharing a unified Laravel authentication architecture with isolated session guards: (1) **Requester (Internal & External)** — self-registers and signs in to submit bookings, view personal booking status/history, download approved PDFs, and upload External payment receipts; (2) **Facility-In-Charge (FIC)** — reviews, approves/denies bookings, assigns drivers, manages signatories; (3) **Administrator** — full FIC rights plus staff & requester account management, catalog CRUD, system settings, archiving, backups, and audit logs. |
| **1.6.1 Scope — Technical Architecture (`pp. 7–8`)** | Describes _"hybrid serverless"_, Firebase Auth, Cloud Firestore, NoSQL justification, Firestore security rules, and standalone `api/send-email.php` / `api/rate-limit.php`.         | **Rewrite completely:** State that the system uses a unified **PHP Laravel 11 MVC** backend with **MySQL (InnoDB)** relational database (14 normalized 3NF tables with foreign keys), **Eloquent ORM**, **Blade templates**, **Laravel Middleware**, **Laravel Storage** (private disk storage for LOI PDFs up to **5 MB** and payment receipts up to **5 MB**), **Laravel RateLimiter**, and **Laravel Mail (SMTP)** — matching San Isidro College's Laravel institutional domain and deployable on XAMPP locally and Hostinger/SIC hosting in production.                                      |
| **1.6.2 Delimitations (`pp. 8–9`)**                  | States _"Requesters have no accounts"_ and _"Because requesters are identified only by the email address they provide..."_.                                                         | **Remove those sentences.** Replace with: _"While the public landing page and live availability calendar remain viewable without logging in, all Internal and External requesters must register and sign in to a verified requester account before submitting a reservation request or uploading payment receipts. Requester accounts are limited to managing their own submissions and cannot access staff administration views or other users' private records."_                                                                                                                              |
| **1.7 Significance of the Study (`pp. 9–10`)**       | Highlights _"Requesters do not create an account or log in"_ and _"low-cost, no-login reservation model"_.                                                                          | Replace with: **accountable, authenticated reservation workflow** built on an open-source **PHP Laravel and MySQL** stack aligned with SIC's existing institutional web infrastructure (eliminating third-party cloud BaaS dependency while strengthening identity accountability and security).                                                                                                                                                                                                                                                                                                 |
| **1.8.2 Process Flow & Figure 2 (`pp. 13–15`)**      | Internal & External flows go straight from calendar to form submission; Administrator step 1 says _"accounts are created only by an Administrator, and requesters never need one"_. | Update **Internal & External flows** to insert **"Register / Sign In to Requester Account"** before submitting a reservation, and add **"Track Status in My Bookings / Upload Receipt"**.<br>Update **Administrator Step 1** to clarify: Administrators create and manage **Staff accounts** (FIC & Admin) and can also inspect, deactivate, reactivate, or reset passwords for self-registered **Requester accounts**. Redraw **Figure 2**.                                                                                                                                                     |
| **1.9 Business Rules & Table 4 (`pp. 15–16`)**       | `BR-01` references Google's server clock; `BR-04` has no account requirement; `BR-06` limits LOI PDF to `700 KB` (Firestore limit); `BR-07` uses unauthenticated ref+email lookup.  | Update **Table 4** as shown below.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |

#### Ready-to-Use Updates for Table 4 (Business Rules, `pp. 15–16`)

- **BR-01 (Working Hours & Advance Notice):** Replace _"Google's server clock"_ with **"the Laravel PHP server clock configured to `Asia/Manila` (UTC+8)"**.
- **BR-04 (Requester Authentication & Email Validation — Revised):** _"Requesters must register and sign in with an active Requester account (Bcrypt-hashed password, minimum 8 characters with letters and digits) before submitting a reservation. Internal requester accounts require an `@sic.edu.ph` or `@gmail.com` email address (when production rules are active); External requester accounts require a valid email address. Submitted bookings are automatically bound to the authenticated requester's `requester_user_id` and verified account email."_
- **BR-06 (External Letter of Intent — Revised):** Raise the maximum PDF file size from **`700 KB`** to **`5 MB`** (validated by `%PDF-` magic bytes and stored securely in Laravel's private filesystem `storage/app/private/letters_of_intent/`, not Base64 inside the database).
- **BR-07 (External Payment Receipt Upload — Revised):** _"External requesters with a booking in `Pending Payment` status must be signed in to the owning Requester account (`bookings.requester_user_id === auth.id`) to upload a receipt image (JPEG/PNG/WebP, max 5 MB), stored in Laravel private disk storage (`storage/app/private/receipts/`), which transitions the booking to `Payment Under Review`."_

---

### C. Chapter 2: Review of Related Literature and Systems (`pp. 17 – 24`)

| Section & Page                                                      | Current Text / Problem                                                                                                                                             | Exact Revision Required                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| :------------------------------------------------------------------ | :----------------------------------------------------------------------------------------------------------------------------------------------------------------- | :---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **2.1 Related Terms and Technologies (`p. 17`)**                    | Defines Firebase Auth, Cloud Firestore, and standalone PHP email scripts.                                                                                          | Replace with definitions of **PHP Laravel Framework (MVC)**, **Eloquent ORM**, **MySQL Relational Database (3NF & Foreign Keys)**, **Laravel Session Authentication & Middleware RBAC**, **CSRF Protection**, and **Private Filesystem Storage**.                                                                                                                                                                                                                                                                                                                                                                                                                             |
| **2.2.2 Usability & Self-Service (`p. 18`)**                        | Says the design _"spares requesters from account creation"_.                                                                                                       | Revise to discuss **streamlined self-service requester registration and auto-filled booking profiles**, explaining how lightweight account registration paired with public calendar browsing balances usability with institutional security and accountability.                                                                                                                                                                                                                                                                                                                                                                                                               |
| **2.2.5 Security and Access Control (`p. 19`)**                     | States _"Requesters submit requests without an account, so no passwords are created, stored, or forgotten"_ and cites _"Firestore security rules"_.                | Rewrite to explain **three-role RBAC (Administrator, FIC, Requester)** enforced by **Laravel Middleware**, **Bcrypt password hashing**, **isolated Laravel session guards** (`web` for staff, `requester` for bookers), **CSRF tokens**, **per-account/IP rate limiting**, **ownership checks on bookings and receipts**, and **Data Privacy Act (RA 10173)** compliance (server-side PII stripping on public schedule feeds).                                                                                                                                                                                                                                                |
| **2.3.2 & 2.3.3 Table 5 (`pp. 20–22`)**                             | Table 5 lists your proposed system as `"Yes, no account needed"`; prose on `p. 22` repeats _"requesters book without an account"_.                                 | Update Table 5 cell to **`"Yes (registered requester accounts)"`** and update prose on `p. 22`. **Bonus strength:** Point out that the cited PHP + MySQL campus reservation literature (`[10]` BookIT, `[17]` UTHM, `[24]` Roomify) directly reinforces adopting Laravel + MySQL with registered user accounts!                                                                                                                                                                                                                                                                                                                                                               |
| **2.4.1 Theoretical Framework & Table 6 (`pp. 22–23`)**             | Mentions 2 roles; Table 6 says `"from Firestore"`; contains wrong table/section cross-references (`Table 19, 19A, 19B`, `Sections 2.1 to 2.6`, `Figures 3 and 4`). | Update RBAC to **3 roles**; change `"from Firestore"` to **`"Live availability feed from MySQL via Laravel JSON API"`**; fix cross-references (`Tables 22, 23, and 24`; correct section/figure numbers).                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| **2.4.2 Conceptual Framework / IPO Model & Figure 3 (`pp. 23–24`)** | Describes Firebase three-tier setup; Figure 3 omits requester credentials and lists Firestore.                                                                     | Rewrite three-tier architecture:<br>• **Presentation Tier:** Blade templates, HTML5, CSS3, Bootstrap 5, Vanilla JS MVC, Vue.js 3, FullCalendar 6, jsPDF, SheetJS.<br>• **Application Tier:** PHP 8.2 / Laravel 11 Controllers, FormRequests, Middleware (`staff.active`, `staff.admin`, `requester.active`), `ConflictDetectionService`, `RateLimiter`, `Mail`.<br>• **Data Tier:** MySQL 8 / MariaDB (`InnoDB`, 14 relational tables) + Laravel Private/Public Disk Storage.<br>Update **Figure 3** inputs (add _Requester & Staff Login/Registration Credentials_) and processes (add _Requester/Staff Session Authentication & RBAC_, _MySQL Atomic Transaction Locking_). |

---

### D. Chapter 3: Methodology (`pp. 25 – 56`)

This chapter requires the most substantial technical updates.

#### 1. System Architecture — Section 3.5.1, Figures 5 & 6 (`pp. 31–33`)

- **Figure 5 (System Architecture Diagram):** Remove the Google Firebase Cloud box (Firebase Auth, Cloud Firestore, Firestore Rules) and EmailJS. Replace with:
    - **Client Browser:** Blade HTML + CSS + JS Controllers/Views + Vue.js 3 + `ApiClient` (`fetch()` + CSRF + Polling) + FullCalendar 6 + jsPDF + SheetJS.
    - **Application Server (PHP 8.2 / Laravel 11 MVC):** `routes/web.php` → Middleware (`VerifyCsrfToken`, `requester.active`, `staff.active`, `staff.admin`) → Controllers & FormRequests → `ConflictDetectionService` → Eloquent ORM + Laravel `RateLimiter` + Laravel `Mail (SMTP)` + `MediaController`.
    - **Database & Storage Tier:** MySQL (`InnoDB`, 14 domain tables + Laravel `sessions`/`cache`) + Local Filesystem (`storage/app/private/letters_of_intent/`, `storage/app/private/receipts/`, `storage/app/public/facilities/`).
    - **External API:** Philippine Standard Geographic Code (PSGC) API (`psgc.gitlab.io`) for cascading addresses.
- **Figure 6 (Deployment Diagram):** Replace Firebase Cloud + standalone `api/*.php`/`smtp-credentials.php` with **SIC Laravel Web Server / Hostinger Hosting (Apache + PHP 8.2 Laravel 11 + MySQL Server + Disk Storage + SMTP)** and **Local XAMPP Development Environment**.
- **Code Structure Prose (`p. 32`):** Update folder dictionary to reflect Laravel's MVC structure (`app/Http/Controllers/`, `app/Http/Middleware/`, `app/Http/Requests/`, `app/Http/Resources/`, `app/Models/`, `app/Services/`, `app/Mail/`, `database/migrations/`, `database/seeders/`, `resources/views/`, `resources/js/`, `resources/css/`, `public/dist/`).
- **Security Architecture Prose (`p. 33`):** Replace Firestore security rules, `public_schedule`/`booking_lookup` workarounds, Google's server clock, and `smtp-credentials.php` with:
    - Laravel Middleware RBAC (`requester.active`, `staff.active`, `staff.admin`) with **dual isolated session guards** (`web` vs `requester`)
    - Bcrypt password hashing (`Hash::make` / `Hash::check`) and mid-session deactivation revocation (`403 account-inactive`)
    - Automatic CSRF token validation (`X-CSRF-TOKEN`) and `.env` credential isolation
    - Server-side PII stripping in `PublicBookingController::schedule()` (replacing `public_schedule`)
    - Ownership verification (`bookings.requester_user_id === $requester->id`) on requester booking history & receipt uploads
    - Server-side PHP `Asia/Manila` clock enforcement and `%PDF-` / image MIME magic-byte validation

#### 2. Network Architecture — Section 3.5.2 & Figure 7 (`pp. 34–35`)

- Redraw **Figure 7** removing Google Firebase Cloud & EmailJS. Show Client Devices (Internal/External Requesters, FIC, Admin) over HTTPS → SIC Laravel Web Server / Hostinger (Laravel 11 + MySQL + SMTP) + PSGC API.

#### 3. User Matrix — Section 3.5.3 & Table 8 (`p. 35`)

- Remove _"without an account"_ from the Requester columns.
- Add rows to **Table 8**:
    - `Browse Public Facilities & Live Availability Calendar` → Public Visitor (✓), Internal Requester (✓), External Requester (✓), FIC (✓), Admin (✓)
    - `Register & Sign In (Requester Account)` → Internal Requester (✓), External Requester (✓)
    - `View Own Booking History & Status ("My Bookings")` → Internal Requester (✓), External Requester (✓)
    - `Upload Payment Receipt (Own Pending Payment Booking)` → External Requester (✓)
    - `View / Deactivate / Reset Password for Requester Accounts` → Administrator (✓)

#### 4. Use Case Diagram — Section 3.5.4 & Figure 8 (`p. 36`)

- Add use cases **`Register Account`**, **`Sign In / Sign Out`**, **`Manage Profile`**, and **`View My Bookings`** connected to both **Internal Requester** and **External Requester** actors (with `<<include>>` relationship from `Submit Reservation` and `Upload Payment Receipt` to `Sign In`).
- Add **`Manage Requester Accounts`** connected to **Administrator**.

#### 5. ERD, Database Schema & Data Dictionary — Section 3.5.5, Figures 9 & 10, Table 9 (`pp. 37–39`)

- **Complete Rewrite Required:** Replace _"15 Firestore collections"_ and _"Requesters are not stored as accounts"_ with the **14 Normalized 3NF MySQL Relational Tables** (plus Laravel `sessions`, `cache`, `password_reset_tokens`).
- Explain clearly **why the 4 Firestore workaround collections were retired**:
    - `public_schedule` → retired because `GET /api/public/schedule` queries `bookings` in MySQL and projects only 10 non-PII fields server-side.
    - `booking_lookup` → retired because MySQL queries `bookings` securely server-side with `requester_user_id` ownership verification.
    - `letters_of_intent` & `receipts` → retired because storing Base64 files in database documents wastes space; files now live in `storage/app/private/` (up to **5 MB**) with relative paths stored on `bookings`.
- **Figure 9 (ERD) & Figure 10 (Database Schema):** Export clean relational diagrams directly from **XAMPP phpMyAdmin → Designer** once Task 8 runs `migrate:fresh --seed`, or draw matching Chen/Crow's Foot ERD showing all FK links (`users` ↔ `requester_profiles`, `users` → `bookings`, `facilities` → `facility_images`, `facilities`/`classrooms`/`departments`/`drivers` → `bookings`, `bookings` ↔ `booking_vehicles` ↔ `vehicles`, `bookings` ↔ `booking_equipments` ↔ `equipments`, `users` → `activity_logs`, `users` → `settings`).

#### Ready-to-Use Replacement for Table 9 (`MySQL Database Tables — Data Dictionary`, `pp. 38–39`)

| #   | Table Name                                                  | Primary Key  | Foreign Keys                                                                                                                                                                                                    | Purpose                                                                                                                                                                                                                                   |
| :-- | :---------------------------------------------------------- | :----------- | :-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | :---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | `users`                                                     | `id`         | `created_by_user_id` → `users.id`                                                                                                                                                                               | Unified auth & identity table for all 3 roles (`admin`, `facility_incharge`, `requester`), Bcrypt password, status (`Active`/`Inactive`), `last_login_at`.                                                                                |
| 2   | `requester_profiles`                                        | `id`         | `user_id` (UNIQUE) → `users.id` (`CASCADE`), `department_id` → `departments.id`                                                                                                                                 | 1:1 normalized profile for Internal & External requesters (`requester_type`, department/office/employee details, agency/PSGC address defaults for form auto-fill).                                                                        |
| 3   | `facilities`                                                | `id`         | —                                                                                                                                                                                                               | Campus venue catalog (`name`, `description`, `capacity`, `status`, `visibility`, `amenities` JSON, `thumbnail_path`, `sort_order`).                                                                                                       |
| 4   | `facility_images`                                           | `id`         | `facility_id` → `facilities.id` (`CASCADE`)                                                                                                                                                                     | Gallery image paths stored in `storage/app/public/facilities/` and streamed via `/media/facilities/{filename}`.                                                                                                                           |
| 5   | `classrooms`                                                | `id`         | —                                                                                                                                                                                                               | Selectable campus classrooms (`Room 101`, `Room 102`, `Room 201`, etc.) with capacity and status.                                                                                                                                         |
| 6   | `vehicles`                                                  | `id`         | —                                                                                                                                                                                                               | School vehicle fleet (`Toyota Grandia Van`, `KIA Utility Van`, etc.) with capacity and status.                                                                                                                                            |
| 7   | `drivers`                                                   | `id`         | —                                                                                                                                                                                                               | Assigned school drivers (`name`, `phone`, `status`) used during FIC/Admin vehicle booking approval.                                                                                                                                       |
| 8   | `departments`                                               | `id`         | —                                                                                                                                                                                                               | Institutional offices and College/IBED departments (`category`, `name`, `head_name`, `status`).                                                                                                                                           |
| 9   | `equipments`                                                | `id`         | —                                                                                                                                                                                                               | Borrowable equipment catalog (`name`, `visibility`, `max_qty`, `status`).                                                                                                                                                                 |
| 10  | `bookings`                                                  | `id`         | `requester_user_id` → `users.id`, `facility_id` → `facilities.id`, `classroom_id` → `classrooms.id`, `department_id` → `departments.id`, `assigned_driver_id` → `drivers.id`, `created_by_user_id` → `users.id` | Core reservation records with atomic `reference_id` (`SIC-YYYY-NNN`), requester snapshot, schedule dates/times, workflow `status`, `denial_reason`, `denied_at`, archiving flags, and private disk paths for LOI PDF and payment receipt. |
| 11  | `booking_vehicles`                                          | `id`         | `booking_id` → `bookings.id` (`CASCADE`), `vehicle_id` → `vehicles.id`                                                                                                                                          | Pivot table linking a booking to one or more reserved vehicles.                                                                                                                                                                           |
| 12  | `booking_equipments`                                        | `id`         | `booking_id` → `bookings.id` (`CASCADE`), `equipment_id` → `equipments.id`                                                                                                                                      | Pivot table linking a booking to requested equipment items and quantities.                                                                                                                                                                |
| 13  | `activity_logs`                                             | `id`         | `actor_user_id` → `users.id`                                                                                                                                                                                    | Immutable append-only audit trail (`action`, `category`, `target_id`, `details` JSON, server-stamped `Asia/Manila` `month_key` and `created_at`).                                                                                         |
| 14  | `settings`                                                  | `key`        | `updated_by_user_id` → `users.id`                                                                                                                                                                               | Key-value JSON configuration (`bookingId` atomic counter, `signatories`, `system` testing mode).                                                                                                                                          |
| —   | `sessions`, `cache`, `cache_locks`, `password_reset_tokens` | Laravel std. | `sessions.user_id`                                                                                                                                                                                              | Standard Laravel database-backed session, rate-limiter cache, and password reset infrastructure (requires zero Redis/external cache service).                                                                                             |

#### 6. Data Flow Diagrams (DFD) — Section 3.5.6, Figures 11 & 12 (`pp. 40–41`)

- **Figure 11 (Context Diagram):** Show **Requester Registration/Login Credentials** flowing into the system and **Session Confirmation / My Bookings Status** flowing back to Internal & External Requesters.
- **Figure 12 (Level 0 DFD):** Add Process **`P0 Authenticate & Manage Requester/Staff Accounts`**; replace the `"public schedule"` data store with MySQL data stores: `D1 Bookings & Pivots`, `D2 Catalogs (Facilities, Classrooms, Vehicles, Drivers, Departments, Equipments)`, `D3 Users, Requester Profiles, Settings & Activity Logs`, and `D4 Private Document Storage (LOI PDFs & Receipts)`.

#### 7. Sequence Diagrams — Section 3.5.7, Figures 13 & 14 (`pp. 42–43`)

- Replace lifelines `Firestore` and `Email (PHP)` with **`Laravel Controller & Middleware`**, **`MySQL Database`**, **`Laravel Storage`**, and **`Laravel Mail (SMTP)`**.
- In **Figure 13 (Booking Submission Sequence):** Start with `Requester` → `Register / Sign In` → `RequesterAuthController` (`requester` guard) before `POST /api/public/bookings` → `DB::transaction() + lockForUpdate()` → `ConflictDetectionService` → `MySQL INSERT`.
- **Cross-Reference Fix (`p. 42`):** Text currently says `"Figures 20 and 21"` — fix to **`Figures 13 and 14`**.

#### 8. Activity Diagram — Section 3.5.8 & Figure 15 (`pp. 43–44`)

- In the **Requester** swimlane, add decision node **`Has Requester Account?`** → (`No`: Register Account; `Yes`: Sign In) before filling out the Internal/External form; include **`View My Bookings`** branch.
- **Cross-Reference Fix (`p. 43`):** Fix broken references (`Figures 15 and 16`, `Figure 17`, `Figure 22`) to point to the actual figure numbers.

#### 9. UI Design — Section 3.5.9, Figures 16–20 (`pp. 45–47`)

- **Prose (`p. 45`):** Remove _"never show a login or registration prompt"_. Explain that the Landing Page and Calendar are open to public visitors alongside a smart **`Login` / `My Portal`** button in the navigation bar, while a dedicated **Requester Portal (`/portal`)** provides Sign-In/Registration, KPI counters, **My Reservations**, an embedded **Live Calendar** (_All Campus Availability_ vs _My Bookings Only_), and **Profile & Password** management; on `/booking`, returning requesters see **Express Repeat-Booking Mode** (collapsed saved-profile summary card) alongside **"Upload Receipt"** and inline **"My Bookings"**.
- **Figure 16 (Landing Page Screenshot):** Retake screenshot after removing `"— no account required"` from the hero lead text and adding the navbar `Login` button!
- **Add UI Figures:** Add screenshots of the **Dedicated Requester Portal (`/portal` — Auth Gate, My Reservations + KPI Strip, Embedded Live Calendar, Profile & Password)** and **Express Repeat-Booking Mode** on `/booking` (and update **Figure 17–20** numbering — fix broken text refs `"Figure 15"` → `Figure 16` and `"Figures 23–26"` → `Figures 17–20`).

#### 10. Functional & Non-Functional Requirements — Sections 3.6.1 & 3.6.2, Tables 10 & 11 (`pp. 47–49`)

- **Table 10 (Functional Requirements):**
    - **Add `FR-01A` (or revise `FR-02`):** _Requester Account Registration, Authentication & Profile Management_ — Internal (`@sic.edu.ph`/`@gmail.com`) and External users must register and sign in via Laravel session authentication before submitting a booking; profile details auto-fill booking forms.
    - **Add `FR-08A` (or expand `FR-08`):** _Requester Booking History ("My Bookings")_ — Authenticated requesters can view all of their own bookings, track live statuses (`Pending`, `Pending Payment`, `Payment Under Review`, `Approved`, `Rejected`), upload receipts for their own `Pending Payment` requests, and download approved official PDFs.
    - **Revise `FR-03`:** Update External LOI PDF upload limit from `700 KB` to **`5 MB`** stored in Laravel private disk storage.
    - **Revise `FR-08`:** Receipt upload restricted to the authenticated requester owning the booking (`requester_user_id === auth.id`) in `Pending Payment` status.
    - **Revise `FR-09` & `FR-16`:** Update RBAC to **3 roles** (`Administrator`, `Facility-In-Charge`, `Requester`), single-step MySQL staff account creation, direct Admin password reset (re-authenticated), and Admin ability to view/deactivate/reactivate Requester accounts.
- **Table 11 (Non-Functional Requirements — Security Row):**
    - Remove _"Firestore security rules"_ and _"stores no passwords for requesters"_.
    - Replace with: **Laravel server-side Middleware RBAC (`requester.active`, `staff.active`, `staff.admin`), isolated session guards, Bcrypt password hashing for all Staff and Requester accounts, CSRF token verification, per-email/IP rate limiting, `%PDF-`/MIME magic-byte validation, private non-public disk storage for LOIs and receipts, immediate mid-session deactivation revocation, and immutable audit logs.**

#### 11. Functional Decomposition — Section 3.6.3 & Figure 21 (`pp. 49–50`)

- Redraw **Figure 21**: Change `"Requester (no account)"` branch to **`"Requester (Registered Account)"`** with child nodes: _Register / Sign In_, _Browse Public Calendar_, _Submit Internal/External Booking_, _View My Bookings_, _Upload Payment Receipt_, and _Download Approved PDF_. Under Administrator, add _Manage Requester Accounts_.

#### 12. Technologies & Hardware/Software — Section 3.6.4, Tables 12 & 13 (`pp. 50–51`)

Replace Firebase/Firestore/EmailJS/standalone PHP entries in **Tables 12 & 13** with:

| Layer                        | Revised Technology                                                                     | Purpose in System                                                                                                            |
| :--------------------------- | :------------------------------------------------------------------------------------- | :--------------------------------------------------------------------------------------------------------------------------- |
| **Backend Framework**        | **PHP 8.2 & Laravel 11 (MVC)**                                                         | Routing, Controllers, FormRequest validation, RBAC Middleware, Eloquent ORM, Session Auth, `RateLimiter`, `Mail`, `Storage`. |
| **Database**                 | **MySQL 8 / MariaDB (`InnoDB`)**                                                       | 14 normalized 3NF relational tables with foreign keys, atomic row locking (`lockForUpdate()`), ACID transactions.            |
| **Frontend Templating & UI** | **Laravel Blade, HTML5, CSS3, Bootstrap 5, Vanilla JS (MVC), Vue.js 3.5**              | Responsive layouts, CSRF meta injection, interactive booking forms, requester portal, admin dashboard.                       |
| **Scheduling, PDF & Export** | **FullCalendar 6, jsPDF 2.5, SheetJS 0.20**                                            | Live availability calendar, official 2-copy/4-copy SIC PDF forms, Excel/JSON reporting & backups.                            |
| **Build & Dependency Tools** | **Composer 2, Node.js (Terser, Clean-CSS), PHPUnit 11**                                | PHP dependency management, frontend asset minification into `public/dist/`, automated backend feature test suite.            |
| **Hosting & Local Dev**      | **XAMPP (Apache + PHP 8.2 + MySQL + phpMyAdmin)** & **SIC Laravel Domain / Hostinger** | Native local development & live ERD inspection; production web hosting compatible with SIC's Laravel infrastructure.         |

#### 13. Development, Testing & Deployment — Sections 3.7.1, 3.7.2 (`Table 14`), 3.7.5 (`pp. 51–54`)

- Replace all mentions of Firestore, Firebase Auth, Firebase Console, and EmailJS.
- **Table 14 (Development Modules & Milestones):** Add **Requester Authentication & My Bookings Module**, **MySQL Schema Migrations & Seeders**, **Laravel `lockForUpdate()` Atomic Conflict & Sequence Engine**, and **PHPUnit Automated Feature Test Suite**.
- **Section 3.7.5 (Deployment Strategy):** Rewrite to cover MySQL database creation (`sic_bookingsystem`), `.env` configuration (`APP_ENV=production`, `DB_*`, `MAIL_*`), `composer install --no-dev`, `npm run build`, `php artisan migrate --seed --force` (or phpMyAdmin `.sql` import), and deployment onto SIC's Laravel school domain / Hostinger.

#### 14. Technical Feasibility & Risk Table — Section 3.8.1 & Table 17 (`pp. 55–56`)

- **Remove** the Firebase free-tier rationale and the Kot & Smołka `[12]` Cloud Firestore justification paragraph.
- **Replace with** Laravel + MySQL technical feasibility: aligns directly with San Isidro College's Laravel school domain, uses zero-licensing open-source PHP/MySQL infrastructure already supported by campus IT and Hostinger, eliminates third-party cloud vendor lock-in and NoSQL document-size bottlenecks (`700 KB` → `5 MB`), and addresses panelist security requirements through authenticated requester accounts.
- **Table 17 (Risks & Mitigations):** Remove Firebase quota/rules rows; add:
    - _Unauthorized or spam booking submissions_ → Mitigated by mandatory Requester account registration/login, Laravel session authentication, per-email/IP `RateLimiter`, and Admin account deactivation.
    - _MySQL data loss or accidental deletion_ → Mitigated by foreign-key integrity, soft-archiving workflow, JSON/Excel exports, and scheduled MySQL `.sql` backups.
    - _Concurrent double-booking race conditions_ → Mitigated by MySQL `InnoDB` transactions with `SELECT ... FOR UPDATE` (`lockForUpdate()`) locking.

---

### E. Chapter 4: Results and Discussion (`pp. 57 – 66`)

| Section & Page                                 | Revision Required                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| :--------------------------------------------- | :---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **4.2 Delivered Modules — Table 19 (`p. 58`)** | Update every module row mentioning Firebase/Firestore/no-account booking: add **Requester Registration, Login & My Bookings Module**; update Backend/DB to **Laravel 11 MVC + 14-table MySQL**; update LOI limit to **5 MB** private disk storage; update Admin Account Management to single-step MySQL creation, direct password reset, and Requester account oversight.                                                                                                                             |
| **4.5 Testing & Reliability (`pp. 63–64`)**    | Replace _"Firebase's managed database"_ with **MySQL `InnoDB` ACID transactions, foreign-key constraints, Laravel Middleware RBAC, and automated PHPUnit feature tests** alongside re-executed manual functional test cases (`TC-01` through `TC-29`).                                                                                                                                                                                                                                                |
| **4.1, 4.3, 4.4, 4.6–4.9 (`pp. 57–66`)**       | **See Section 6 (Research Integrity) below** on preserving empirical ratings honestly while documenting post-defense Laravel + MySQL + Requester Account revisions. Notably, highlight in **Section 4.4 (ISO/IEC 25010)** that the lowest original IT Expert score — **Portability (`3.67`) / Installability (`3.00`, Neutral)** — is directly improved by migrating to standard PHP Laravel + MySQL with automated `artisan migrate --seed` and `.sql` deployment aligned with SIC's Laravel domain! |
| **Cross-References & Grammar Fixes**           | Fix broken references (`Table 19, 19A, 19B` → actual table numbers `22, 23, 24`); fix typos: `"not measure"` → `"not measured"`, `"responses supports"` → `"responses support"`, `"Fifth, Fifth,"` → `"Fifth,"`.                                                                                                                                                                                                                                                                                      |

---

### F. Chapter 5: Summary, Conclusions, and Recommendations (`pp. 67 – 69`)

- **5.1 Summary (`p. 67`):** Update the system overview from Firebase / _"without an account"_ to **PHP Laravel 11 + MySQL relational database + authenticated Requester Accounts** integrated with SIC's Laravel web domain.
- **5.3 Objective Alignment — Table 26 (`p. 68`):** Update Objective 1 & Objective 5 fulfillment descriptions for Laravel + MySQL + Requester Accounts, and fix broken table references (`Table 18/19/19A/19B`).
- **5.4 Recommendations (`p. 69`):**
    - **Update Item 9:** Currently recommends _"study how email-only identification affects reliability and misuse"_ — **replace this**, because the post-defense revision already solved email-only identification by requiring authenticated Requester Accounts! Recommend instead: _"Add automated email verification (OTP/verification link) and self-service password recovery for Requester accounts once integrated with San Isidro College's production SMTP/SSO mail server."_

---

### G. References (`pp. 70 – 72`)

- **Retire/Replace `[12]`:** Kot & Smołka (2023) Firebase Cloud Firestore performance comparison is no longer used once Firebase is removed.
- **Add Authoritative Laravel, MySQL & Security References (IEEE/APA format matching your manuscript):**
    - Laravel LLC, _"Laravel 11.x Documentation — MVC Architecture, Authentication, Eloquent ORM, and Security,"_ 2024–2026. `https://laravel.com/docs/11.x`
    - Oracle Corporation, _"MySQL 8.0 Reference Manual — InnoDB Storage Engine and Transactions,"_ 2024–2026. `https://dev.mysql.com/doc/refman/8.0/en/`
    - OWASP Foundation, _"OWASP Top Ten Web Application Security Risks / Authentication Cheat Sheet,"_ 2021–2025. `https://owasp.org/`

---

### H. Appendices & Glossary (`pp. 73 – 123`)

#### 1. Appendix C — Functional Test Cases (`pp. 79 – 98`)

Re-execute all 25 test cases on the completed Laravel + MySQL build, update modified expectations, and add **4 new test cases (`TC-26` to `TC-29`)** proving the new Requester Account security requirement:

| Test Case                    | Update Required                                                                                                                                                                                                                                                             |
| :--------------------------- | :-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **TC-01**                    | Update to reflect authenticated requester booking flow on Laravel + MySQL (while public calendar remains viewable without login).                                                                                                                                           |
| **TC-08**                    | Verify conflict detection executes inside Laravel `ConflictDetectionService` + MySQL `DB::transaction()`.                                                                                                                                                                   |
| **TC-11**                    | Update External LOI PDF limit from `700 KB` to **`5 MB`**, `%PDF-` magic-byte verified, stored in `storage/app/private/letters_of_intent/`.                                                                                                                                 |
| **TC-12**                    | Verify receipt upload requires the signed-in owning Requester account (`requester_user_id === auth.id`) + `Pending Payment` status.                                                                                                                                         |
| **TC-20**                    | Update Account Management test to single-step MySQL user creation and **Direct Admin Password Reset** (remove _"Register Existing Login"_ / Firebase password reset email).                                                                                                 |
| **TC-21**                    | **CRITICAL:** Remove the `firestore.rules` screenshot on **`p. 94`**! Replace with Laravel Middleware (`EnsureActiveStaff`, `EnsureTrueAdmin`, `EnsureActiveRequester`) + `routes/web.php` RBAC screenshot and HTTP `401`/`403` verification.                               |
| **NEW `TC-26`**              | **Requester Registration & Login:** Register Internal & External requester accounts; verify Bcrypt hash in MySQL `users` + `requester_profiles`, password policy enforcement, and profile auto-fill on `booking.html`.                                                      |
| **NEW `TC-27`**              | **Unauthenticated Booking Rejection:** Attempt `POST /api/public/bookings` without signing in; verify HTTP `401 Unauthenticated` and zero rows inserted in MySQL `bookings`.                                                                                                |
| **NEW `TC-28`**              | **Requester Ownership Isolation & My Bookings:** Sign in as Requester A and confirm `"My Bookings"` shows only Requester A's bookings; attempt to upload a receipt to Requester B's booking and verify HTTP `403 Forbidden`.                                                |
| **NEW `TC-29`**              | **Role Isolation & Mid-Session Revocation:** Sign in as Requester and attempt `GET /api/bookings` (staff endpoint) → verify `401`/`403`; deactivate a logged-in Requester/FIC via Admin dashboard → verify next request returns `403 account-inactive` and revokes session. |
| **Part C Summary (`p. 98`)** | Update total test count from `25` → **`29`** (or final count) and attach summary of automated **PHPUnit** test suite pass results.                                                                                                                                          |

#### 2. Appendix D — System Screenshots (`pp. 100 – 104`)

- Retake screenshots from the live Laravel + MySQL build:
    - Replace **Figure 33 (`p. 103`)** — currently shows `"Existing bookings in Firestore"`! Replace with **XAMPP phpMyAdmin MySQL tables / Designer ERD** screenshot.
    - Fix **Figure 25** caption — remove `(better pic)` and insert a crisp high-resolution screenshot.
    - Replace Landing Page screenshot (**Figure 16 / Appendix D**) removing `"— no account required"`.
    - Replace Manage Accounts screenshot (removing _"Register Existing Login"_ button and showing the **Requester Accounts** tab & **Reset Password** modal).
    - Replace Data Management screenshot (removing _"Sync Public Schedule"_ card).
    - **Add screenshots of:** (1) Dedicated Requester Portal (`/portal` Auth Gate, My Reservations + KPI strip, Embedded Live Calendar, Profile & Password), (2) Express Repeat-Booking Mode on `/booking`, and (3) **phpMyAdmin Relational ERD** showing all 14 tables & foreign keys.

#### 3. Appendix F — User Manual (`pp. 112 – 114`)

- **`F.1` (Requester Guide):** Change heading from `(no account needed)` to **`(Requester Account & Portal Guide)`**. Document: (1) Checking the public availability calendar and clicking **`Login`** in the navigation bar, (2) Registering / Signing In on **`/portal`**, (3) Using the **Requester Portal** (_My Reservations_, _Live Calendar_ toggle between _All Campus Availability_ and _My Bookings Only_, and _Profile & Password_ editor), (4) Submitting an Internal or External request in **Express Repeat-Booking Mode** on `/booking` (noting **5 MB** LOI PDF limit), and (5) Uploading External payment receipts and downloading approved official PDFs.
- **`F.3` (Administrator Guide):** Update Account Creation (single-step MySQL creation), Account Recovery (Direct Admin Password Reset modal), and add **Managing Requester Accounts** (viewing & activating/deactivating accounts).
- **Formatting Fix (`p. 113`):** Remove the stray duplicate `"User guide for admin"` header.

#### 4. Appendix G — Curriculum Vitae (`p. 115`)

- Update **Christian Jay A. Panchacala's** capstone project entry and technical skills list: replace `Firebase` with **`PHP, Laravel, MySQL`**.

#### 5. Appendix H & I (`pp. 120 – 121`)

- **Appendix H (`p. 120`):** Change the red-colored `"Researchers"` text to standard black font matching the rest of the letter.
- **Appendix I (`p. 121`):** Insert the signed **Plagiarism / Grammarly / Turnitin Certificate** before final binding.

#### 6. Glossary (`pp. 122 – 123`)

- **Delete:** `Firebase`, `Firestore`, `Public schedule`.
- **Update:**
    - `PHP` — Server-side scripting language powering the Laravel 11 MVC backend.
    - `Requester` — An authenticated Internal (SIC faculty/staff/department) or External user who registers and signs in to submit and track facility, classroom, vehicle, or equipment reservations.
    - `RBAC` — Role-Based Access Control enforced server-side via Laravel Middleware across three roles: Administrator, Facility-In-Charge, and Requester.
- **Add:**
    - `Laravel` — Open-source PHP MVC web application framework used for routing, controllers, authentication, validation, ORM, mail, and security middleware.
    - `MySQL` — Relational Database Management System (RDBMS) storing the system's 14 normalized `InnoDB` tables with ACID transactions and foreign-key integrity.
    - `Eloquent ORM` — Laravel's ActiveRecord object-relational mapper connecting PHP model classes to MySQL tables and relationships.
    - `Blade` — Laravel's server-side templating engine used to render the application's views and inject CSRF tokens securely.
    - `Middleware` — HTTP request filtering layers in Laravel that enforce session authentication, account status checks, and role authorization before requests reach controllers.
    - `CSRF (Cross-Site Request Forgery)` — Attack vector mitigated by Laravel's automatic synchronizer token (`X-CSRF-TOKEN`) verification on state-changing requests.
    - `Database Migration` — Version-controlled PHP schema definitions in Laravel that reproducibly create and update MySQL tables and foreign keys.

---

## 4. Complete Diagram & Screenshot Replacement Checklist

Check off each visual asset once updated and inserted into the final manuscript:

- [ ] **Figure 2 (`p. 14`):** Process Flow — add Requester Register/Sign In & My Bookings; update Admin account oversight
- [ ] **Figure 3 (`p. 24`):** Conceptual Framework (IPO) — replace Firebase with Laravel 11 + MySQL + Requester Auth
- [ ] **Figure 5 (`p. 32`):** System Architecture — replace Firebase/Firestore/EmailJS with Laravel 11 MVC + MySQL + Disk Storage
- [ ] **Figure 6 (`p. 33`):** Deployment Diagram — replace Google Firebase Cloud with SIC Laravel Domain / Hostinger + XAMPP
- [ ] **Figure 7 (`p. 34`):** Network Architecture — remove Firebase Cloud & EmailJS; show Hosted Laravel/MySQL Server + PSGC API
- [ ] **Figure 8 (`p. 36`):** Use Case Diagram — add `Register Account`, `Sign In`, `View My Bookings`, `Manage Requester Accounts`
- [ ] **Figure 9 (`p. 37`):** Entity-Relationship Diagram (ERD) — 14-table 3NF MySQL relational ERD
- [ ] **Figure 10 (`p. 38`):** Database Schema — export from XAMPP phpMyAdmin Designer showing all PK/FK relationships
- [ ] **Figure 11 (`p. 40`):** Context DFD — add Requester authentication & personal booking status flows
- [ ] **Figure 12 (`p. 41`):** Level 0 DFD — replace Firestore / `public_schedule` with MySQL stores + `P0 Auth`
- [ ] **Figure 13 (`p. 42`):** Sequence Diagram (Booking Submission) — add Requester login + Laravel Controller + MySQL `lockForUpdate()`
- [ ] **Figure 14 (`p. 43`):** Sequence Diagram (Approval / Receipt) — replace Firestore/standalone PHP with Laravel + MySQL + Laravel Mail
- [ ] **Figure 15 (`p. 44`):** Activity Diagram — add `Has Requester Account?` Register/Sign In decision in Requester swimlane
- [ ] **Figure 16 (`p. 45`):** Landing Page Screenshot — remove `"— no account required"` copy
- [ ] **NEW UI Figures (Chapter 3.5.9 / Appendix D):** Dedicated Requester Portal (`/portal` — Auth Gate, My Reservations, Embedded Live Calendar, Profile & Password) + Express Repeat-Booking Mode on `/booking`
- [ ] **Figure 21 (`p. 50`):** Functional Decomposition — change `"Requester (no account)"` to `"Requester (Registered Account)"`
- [ ] **Appendix C `p. 94` (`TC-21`):** Replace `firestore.rules` screenshot with Laravel RBAC Middleware screenshot
- [ ] **Figure 25 (`p. xi` / Appendix D):** Replace blurry screenshot and remove `(better pic)` caption text
- [ ] **Figure 33 (`p. 103`):** Replace `"Existing bookings in Firestore"` screenshot with MySQL phpMyAdmin `bookings` table & Designer ERD
- [ ] **Appendix D Admin Screenshots:** Retake Manage Accounts (no _"Register Existing Login"_, shows Requester Accounts + Reset Password) and Data Management (no _"Sync Public Schedule"_)

---

## 5. Bonus Manuscript Polish Checklist (Typos & Broken Cross-References Found in Audit)

Fix these pre-existing manuscript errors during your revision pass so the final bound copy is spotless:

- [ ] **Chapter 2 (`p. 23`) & Chapter 4 / 5 (`p. 68`):** Fix wrong table references `Table 19, 19A, 19B` and `Table 18` to match actual numbered tables (`Tables 22, 23, 24`, etc.).
- [ ] **Chapter 2 (`p. 23`):** Fix broken internal text references (`Sections 2.1 to 2.6`, `Figures 3 and 4`).
- [ ] **Chapter 3.5.7 (`p. 42`):** Fix `"Figures 20 and 21"` → **`Figures 13 and 14`**.
- [ ] **Chapter 3.5.8 (`p. 43`):** Fix broken figure refs (`Figures 15 and 16`, `Figure 17`, `Figure 22`) → **`Figure 15`**.
- [ ] **Chapter 3.5.9 (`p. 45`):** Fix `"Figure 15"` → **`Figure 16`** and `"Figures 23–26"` → **`Figures 17–20`**.
- [ ] **List of Figures (`p. xi`) & Appendix D:** Remove informal `(better pic)` from Figure 25 caption.
- [ ] **Chapter 4:** Fix grammar typos: `"not measure"` → `"not measured"`, `"responses supports"` → `"responses support"`, `"Fifth, Fifth,"` → `"Fifth,"`.
- [ ] **Appendix F (`p. 113`):** Remove stray duplicate `"User guide for admin"` header.
- [ ] **Appendix H (`p. 120`):** Change red-colored `"Researchers"` text to black.
- [ ] **Appendix I (`p. 121`):** Attach final Plagiarism Certificate.

---

## 6. Research Integrity Note for Chapters 3, 4 & 5 (Important!)

Your defended paper reports real empirical data collected prior to the defense:

- Needs analysis (`n = 10` SIC personnel: `3.94`, `4.72`, `4.85`)
- Usability evaluation (`N = 22` end-users: 20 Internal Requesters `4.72`, 1 FIC `4.30`, 1 Admin `4.00`)
- ISO/IEC 25010 technical evaluation (`4` IT Experts: overall `3.99`; Portability `3.67`, Installability `3.00`)

**Do NOT alter or fabricate these historical survey scores.** Instead, follow standard capstone revision best practice (confirming with your adviser **Chadnie D. Ampalaya** / Program Chair **Engr. Sharon A. Ordoyo**):

1. **Clearly document the post-defense revision note** at the end of Chapter 3 (Methodology) and start of Chapter 4 (Results and Discussion): explain that the pre-defense usability and ISO/IEC 25010 evaluation established baseline user acceptance on the initial prototype, and following the defense panel's recommendations, the team migrated the backend to **PHP Laravel 11 + MySQL** (matching SIC's domain and addressing the IT Experts' lower Installability/Portability rating) and introduced **Requester Accounts** (strengthening authentication and accountability).
2. **Re-execute and verify all functional test cases (`TC-01` through `TC-29`)** plus automated **PHPUnit** tests on the revised Laravel + MySQL build, and update Appendix C and Section 4.5 with fresh screenshots and actual observed pass/fail results.
3. **Ask your adviser** whether a brief post-revision re-evaluation (e.g., 4 IT Experts re-checking Portability/Security or a small group of requesters testing the new Register/Sign-In flow) is desired as a short addendum table in Chapter 4 — if yes, include it transparently as _"Post-Revision Validation"_ alongside the original baseline tables.
