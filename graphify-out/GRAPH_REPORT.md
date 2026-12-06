# Graph Report - bookingsystem  (2026-12-06)

## Corpus Check
- 59 files · ~104,245 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 10 file(s) not represented in the graph (top: .css 7, (none) 2, .rules 1)

## Summary
- 817 nodes · 1236 edges · 68 communities (51 shown, 17 thin omitted)
- Extraction: 80% EXTRACTED · 20% INFERRED · 0% AMBIGUOUS · INFERRED: 253 edges (avg confidence: 0.89)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `06f63aa1`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- Dashboard Page & Core Integrations
- Excel Reports Vue Application
- Notification Service & Dropdown
- Shared Utilities & Helpers
- Public Booking Form Controller
- PDF Generation Service
- Booking Firestore Data Model
- Staff Portal Login Page
- Admin Dashboard Controller Logic
- Booking Form Input View
- Data Management & Export Controller
- Reservation Booking Page
- SIC Digital Reservation System — Complete Defense Study Guide
- System Settings Data Model
- User & Role Data Model
- Facilities Showcase Vue Application
- FIC Operational Manual & System Overview
- activity-log-controller.js
- Admin Resource Catalog Views
- Dashboard Table & Pagination Views
- test-admin-ux-improvements.js
- Settings & Signatories Controller
- Activity Logs Management Section
- idle-timeout.js
- Public Landing Page HTML
- session.js
- test-activity-logs-pagination.js
- Department & Office Data Model
- Facility Firestore Data Model
- email-service.js
- FullCalendar Event Rendering View
- Data Cleanup & Backup Modals
- equipment-model.js
- Activity Log Firestore Data Model
- Classroom Firestore Data Model
- Driver Roster Data Model
- Vehicle Fleet Data Model
- Special Booking & Notifications
- Facility Image & Amenity Controller
- Account Management & Modals
- Classroom & Facility Management
- Vehicle Fleet & Driver Management
- Staff Account Management Controller
- Reservation Management Table & Modals
- Department Management Section
- Excel Export Dependencies
- Web Interface Guidelines
- Branding Assets & Logo
- build-prod.js
- test-archive-before-delete.js
- calendar-controller.js
- test-special-booking-email.js
- 5. IT Panelist / Technical Defense Q&A Cheat Sheet
- 4. Complete Security Architecture (Defense-in-Depth)
- San Isidro College Digital Reservation System — Technical & Security Defense Guide
- logger.js
- Block 3: The 5 Core System Flows
- Extra 5: Complete File-by-File Dictionary (Every File in 1 Line)
- 3. How Every Major Feature Was Designed & Added

## God Nodes (most connected - your core abstractions)
1. `Dashboard Management Portal Page` - 75 edges
2. `Reservation Booking Page` - 19 edges
3. `init()` - 16 edges
4. `Block 4: "Show Me the Code" Pinpoint Map` - 16 edges
5. `Public Landing Page HTML` - 15 edges
6. `SIC Digital Reservation System — Complete Defense Study Guide` - 14 edges
7. `FIC Operational Manual & System Overview` - 13 edges
8. `5. IT Panelist / Technical Defense Q&A Cheat Sheet` - 12 edges
9. `formatDetailsSummary()` - 11 edges
10. `4. Complete Security Architecture (Defense-in-Depth)` - 11 edges

## Surprising Connections (you probably didn't know these)
- `File Structure` --references--> `formatDetailsSummary()`  [INFERRED]
  docs/superpowers/plans/2026-12-06-admin-ux-and-validation-improvements.md → js/controllers/activity-log-controller.js
- `Block 4: "Show Me the Code" Pinpoint Map` --references--> `exportToExcel()`  [INFERRED]
  DEFENSE_STUDY_GUIDE.md → js/vue-apps/reports-app.js
- `1. Server-Side Role-Based Access Control (`firestore.rules`)` --references--> `isFacilityInCharge()`  [INFERRED]
  SYSTEM_TECHNICAL_GUIDE.md → js/core/session.js
- `5. Input Validation, XSS Prevention & Injection Protection` --references--> `cleanHeaderValue()`  [INFERRED]
  SYSTEM_TECHNICAL_GUIDE.md → api/send-email.php
- `Q3: *"What stops someone from inspecting the JavaScript and bypassing your frontend validation or role checks?"*` --references--> `isFacilityInCharge()`  [INFERRED]
  SYSTEM_TECHNICAL_GUIDE.md → js/core/session.js

## Import Cycles
- None detected.

## Communities (68 total, 17 thin omitted)

### Community 0 - "Dashboard Page & Core Integrations"
Cohesion: 0.05
Nodes (40): Dashboard Management Portal Page, activity-log-model.js Data Model, admin-crud-view.js View Module, auth-model.js Data Model, Reservations Search & Filter Controls, booking-model.js Data Model, classroom-model.js Data Model, admin.css Stylesheet (+32 more)

### Community 1 - "Excel Reports Vue Application"
Cohesion: 0.07
Nodes (13): 6. Vue.js 3 (Used in ONLY 3 Files!), buildAndDownloadExcelWorkbook(), exportToExcel(), filteredBookings(), formatEquipmentCell(), formatFacilityCell(), getBookingCategoryLabel(), getBookingFacilityColumnValue() (+5 more)

### Community 2 - "Notification Service & Dropdown"
Cohesion: 0.14
Nodes (35): Admin UX & Validation Improvements Implementation Plan, File Structure, Global Constraints, Review Focus, Task 5: Notifications "Read All" Button Alongside "Clear", Task 6: Production Build, Cache-Busting, Docs, Regression Suite & Graphify Sync, buildNotificationPayload(), clearHistory() (+27 more)

### Community 3 - "Shared Utilities & Helpers"
Cohesion: 0.07
Nodes (20): Task 2: Split Staff Account Names (Last, First, M.I. Default `N/A`) & PH Mobile Validation (`09XXXXXXXXX`), escapeHtml(), formatCombinedName(), formatExternalOrganization(), formatFacilityVisibilityLabel(), formatFilingDate(), formatSubmittedDateTime(), formatTime12() (+12 more)

### Community 4 - "Public Booking Form Controller"
Cohesion: 0.09
Nodes (17): applyDateRangeMinConstraints(), applyPrefillFacilityIfNeeded(), checkConflictAndRender(), getCheckedEquipment(), handleExtLoiFileChange(), hasPdfMagicBytes(), isAllowedDate(), isPdfFile() (+9 more)

### Community 5 - "PDF Generation Service"
Cohesion: 0.12
Nodes (30): Block 4: "Show Me the Code" Pinpoint Map, applySignatoriesData(), buildBookingPdfDoc(), buildBookingPdfDownloadUrl(), buildReportPdf(), buildStandardBookingPdf(), drawSection2Row(), computeReportVerificationCode() (+22 more)

### Community 6 - "Booking Firestore Data Model"
Cohesion: 0.09
Nodes (22): Flow 2: Submitting a Booking + External Receipt Upload (`booking.html`), buildConflictIndex(), bulkRemove(), computeLookupKey(), create(), fallbackSha256Hex(), findApprovedConflicts(), findByReferenceAndEmail() (+14 more)

### Community 7 - "Staff Portal Login Page"
Cohesion: 0.24
Nodes (7): Staff Portal Login Page, Staff Login Form (#loginForm), Vue 3 Login App Container (#loginApp), San Isidro College Logo, getReasonMessage(), login(), mounted()

### Community 8 - "Admin Dashboard Controller Logic"
Cohesion: 0.15
Nodes (13): dataUrlToPdfBlobUrl(), downloadLetterOfIntentPdf(), getBookingDateBounds(), getCreatedAtMs(), getFilteredBookings(), getStatusFilteredBookings(), hasActiveSearchOrFilter(), listenBookings() (+5 more)

### Community 9 - "Booking Form Input View"
Cohesion: 0.14
Nodes (9): appendVehicleOption(), findVisibleField(), focusFirstError(), populateEquipmentCheckboxes(), populateFacilitySelects(), renderEquipmentGrid(), setDepartmentsData(), showError() (+1 more)

### Community 10 - "Data Management & Export Controller"
Cohesion: 0.25
Nodes (15): exportBookingsToExcel(), exportBookingsToJson(), formatEquipmentText(), getArchiveExpectedPhraseStr(), getArchiveYearMatchingBookings(), getBackupTargetBookings(), getBookingReservationDate(), getPastArchiveYears() (+7 more)

### Community 11 - "Reservation Booking Page"
Cohesion: 0.18
Nodes (13): Reservation Booking Page, Schedule Conflict Warning Component, External User Reservation Form (#externalBookingForm), External Reservation Success Modal (#extSuccessModal), Internal User Reservation Form (#internalBookingForm), Internal Reservation Success Modal (#successModal), Letter of Intent PDF Upload Section (#extLoiGroup), Philippine Cascading Address Dropdowns (#extAddressBlock) (+5 more)

### Community 12 - "SIC Digital Reservation System — Complete Defense Study Guide"
Cohesion: 0.08
Nodes (33): 1. The "Private Bubble" Wrapper — IIFE, 2. Waiting for the Internet — `async / await` + `try / catch`, 30-Second System Intro (Memorize This First), 3. Grabbing HTML & Listening for Clicks — DOM Events, 4. Talking to Firestore (Cloud Database), 5. Calling Your PHP Backend — `fetch()`, 5-Minute Pre-Defense Setup, Block 1: The 6 JS Patterns Used Everywhere (+25 more)

### Community 14 - "User & Role Data Model"
Cohesion: 0.15
Nodes (11): Models Layer (`js/models/`) — *ONLY layer touching Firestore / Auth*, createLoginWithSecondaryApp(), reauthenticate(), createProfile(), getAll(), getProfile(), listenAll(), listenProfile() (+3 more)

### Community 15 - "Facilities Showcase Vue Application"
Cohesion: 0.24
Nodes (3): closeFacilityDetailModal(), mounted(), openFacilityDetail()

### Community 16 - "FIC Operational Manual & System Overview"
Cohesion: 0.25
Nodes (6): Audit Reports & Excel Export, Campus Resource Management, FIC Session Security & Idle Timeout Guard, FIC Operational Manual & System Overview, Booking ID Format & PDF Signatories Configuration, Role-Based Access Control (RBAC)

### Community 17 - "activity-log-controller.js"
Cohesion: 0.23
Nodes (16): Task 4: Plain-English Activity Logs Details Formatter (UI Table & Excel Export), buildPageNumbers(), filterByActor(), formatDetailsSummary(), formatLogTimestamp(), formatRoleName(), formatScheduleRange(), formatVisibilityFriendly() (+8 more)

### Community 18 - "Admin Resource Catalog Views"
Cohesion: 0.40
Nodes (8): canEditCatalog(), renderClassroomsTable(), renderDepartmentsTable(), renderDriversTable(), renderEquipmentsTable(), renderFacilitiesTable(), renderVehiclesTable(), viewOnlyLabelHtml()

### Community 19 - "Dashboard Table & Pagination Views"
Cohesion: 0.26
Nodes (8): buildPageNumbers(), formatBookingScheduleText(), getExternalOrgName(), isCollegeBooking(), isCollegeSchoolName(), populateFilterDropdowns(), renderApproveConflictModal(), renderBookingsTable()

### Community 20 - "test-admin-ux-improvements.js"
Cohesion: 0.21
Nodes (13): Task 1: Require All Facility Fields Except Photos (Add & Edit), Task 3: Rename "Admin Portal" Links & Login Subtitle to "FIC and Admin Portal", assert, fs, loadIntoSandbox(), makeElement(), path, testAccountNamesAndPhone() (+5 more)

### Community 21 - "Settings & Signatories Controller"
Cohesion: 0.39
Nodes (8): listenBookingIdConfig(), listenSignatoriesConfig(), renderPreviewSignatorySlot(), syncBookingIdFormFromState(), syncSignatoriesFormFromState(), updateActiveBookingIdBadges(), updateBookingIdDraftPreview(), updateSignatoriesPreview()

### Community 22 - "Activity Logs Management Section"
Cohesion: 0.29
Nodes (8): activity-log-controller.js Controller, Staff Activity Logs Section, Delete Monthly Logs Confirmation Modal, Booking ID Settings Section, Reset Booking ID Confirmation Modal, settings-controller.js Controller, Sidebar Navigation Component, PDF Signatories Section

### Community 23 - "idle-timeout.js"
Cohesion: 0.28
Nodes (14): evaluateIdleState(), hideWarningModal(), init(), recordActivity(), showWarningModal(), triggerIdleLogout(), updateCountdownDisplay(), checkAndConsume() (+6 more)

### Community 24 - "Public Landing Page HTML"
Cohesion: 0.18
Nodes (10): San Isidro College Campus Background Image, Availability Calendar Section (#calendar-section), Date Availability Modal (#dateAvailModal), Calendar Event Details Modal (#eventModal), Vue 3 Facilities Showcase Container (#facilitiesApp), Facility Detail Gallery Modal (#facilityDetailModal), Landing Hero Section (#hero), Public Landing Page HTML (+2 more)

### Community 25 - "session.js"
Cohesion: 0.22
Nodes (10): Core Layer (`js/core/`), isAdmin(), isFacilityInCharge(), isStaff(), requireAdmin(), requireFic(), requireStaff(), sanitizeUrl() (+2 more)

### Community 26 - "test-activity-logs-pagination.js"
Cohesion: 0.13
Nodes (6): assert, fs, path, set(), vm, wirePaginationButtons()

### Community 27 - "Department & Office Data Model"
Cohesion: 0.38
Nodes (3): getActive(), getActiveByCategory(), getAll()

### Community 29 - "email-service.js"
Cohesion: 0.25
Nodes (13): canSendPublicSubmissionEmail(), getHostingerEmailEndpoint(), init(), isAllowedOrigin(), resolveFicContactEmail(), sendStatusNotification(), sendSubmissionConfirmation(), sendViaEmailJsFallback() (+5 more)

### Community 30 - "FullCalendar Event Rendering View"
Cohesion: 0.28
Nodes (11): buildFacilityColorMap(), createCalendar(), generateOverflowColor(), getFacilityColor(), injectDayCellStyles(), normalizeFacilityKey(), renderApprovedEvents(), renderCalendarLegend() (+3 more)

### Community 31 - "Data Cleanup & Backup Modals"
Cohesion: 0.33
Nodes (6): data-management-controller.js Controller, Backup, Restore & Mass Cleanup Section, Danger Zone Monthly Data Cleanup, Administrator Password Re-authentication Modal, Confidential Public Schedule Sync, System Submission Mode Control

### Community 32 - "equipment-model.js"
Cohesion: 0.43
Nodes (4): getActive(), getAll(), listenAll(), normalizeEquipment()

### Community 33 - "Activity Log Firestore Data Model"
Cohesion: 0.53
Nodes (4): getCurrentMonthKey(), listByMonth(), log(), toMillis()

### Community 37 - "Special Booking & Notifications"
Cohesion: 0.40
Nodes (5): Notification Bell & Alert Dropdown, notification-service.js Service, special-booking-controller.js Controller, Special Booking Form Modal, Dashboard Topbar Component

### Community 39 - "Account Management & Modals"
Cohesion: 0.50
Nodes (4): account-controller.js Controller, Add/Edit Staff Account Modal, Manage Facility-In-Charge Accounts Section, Register Existing Firebase Login Modal

### Community 40 - "Classroom & Facility Management"
Cohesion: 0.50
Nodes (4): Add/Edit Classroom Modal, Manage Facilities & Classrooms Section, facility-controller.js Controller, Add/Edit Facility Modal

### Community 41 - "Vehicle Fleet & Driver Management"
Cohesion: 0.50
Nodes (4): Add/Edit Driver Modal, vehicle-controller.js Controller, Add/Edit Vehicle Modal, Manage Vehicles & Drivers Section

### Community 42 - "Staff Account Management Controller"
Cohesion: 0.43
Nodes (4): countActiveAdmins(), formatTimestamp(), renderAccountsTable(), startListening()

### Community 45 - "Reservation Management Table & Modals"
Cohesion: 0.67
Nodes (3): Reservation Details Modal, Reservations Table & Pagination, dashboard-controller.js Controller

### Community 46 - "Department Management Section"
Cohesion: 0.67
Nodes (3): department-controller.js Controller, Add/Edit Office/School Modal, Manage Departments & Offices Section

### Community 47 - "Excel Export Dependencies"
Cohesion: 0.67
Nodes (3): reports-app.js Vue 3 Application, Reports Generation Section (Vue 3), SheetJS XLSX Library 0.20.3

### Community 53 - "build-prod.js"
Cohesion: 0.09
Nodes (27): description, devDependencies, clean-css@^5.3.3, javascript-obfuscator@^4.1.1, terser@^5.36.0, name, private, scripts (+19 more)

### Community 56 - "test-archive-before-delete.js"
Cohesion: 0.13
Nodes (4): assert, fs, path, vm

### Community 57 - "calendar-controller.js"
Cohesion: 0.32
Nodes (4): applyFacilitiesAndRefreshColors(), loadFacilities(), onDateClick(), openDateAvailability()

### Community 59 - "test-special-booking-email.js"
Cohesion: 0.12
Nodes (6): assert, createElement(), fs, makeEl(), path, vm

### Community 60 - "5. IT Panelist / Technical Defense Q&A Cheat Sheet"
Cohesion: 0.22
Nodes (9): 5. IT Panelist / Technical Defense Q&A Cheat Sheet, Q10: *"What if someone tries to open `/js/core/firebase-config.js` or `/firestore.rules` directly in the browser?"*, Q11: *"Wait—what if an IT expert asks if you used AI tools while building this?"*, Q1: *"Why did you use Firebase Firestore instead of a traditional MySQL database?"*, Q2: *"Isn't your Firebase API key visible on the frontend? Is that a security vulnerability?"*, Q4: *"How do you protect users' personal information (Data Privacy Act compliance) if the calendar is public?"*, Q6: *"How do you prevent someone from spamming 50 fake booking requests in a minute?"*, Q8: *"How do you prevent XSS (Cross-Site Scripting) attacks when requesters type `<script>` tags in the Purpose or Name fields?"* (+1 more)

### Community 61 - "4. Complete Security Architecture (Defense-in-Depth)"
Cohesion: 0.22
Nodes (9): 10. Source Code & Credential Protection, 2. Zero-PII Public Data Isolation & Cryptographic Receipt Lookup, 3. Authentication & Session Hardening, 4. Anti-Spam Rate Limiting & Abuse Controls (NFR-02), 4. Complete Security Architecture (Defense-in-Depth), 6. File Upload Security (Magic-Byte Verification), 7. HTTP Security Headers & Content Security Policy (CSP), 8. Immutable Audit Trail (`activity_logs`) (+1 more)

### Community 62 - "San Isidro College Digital Reservation System — Technical & Security Defense Guide"
Cohesion: 0.25
Nodes (7): 1. 60-Second System Summary (How to Introduce It), 2.1 Technology Stack, 2.2 MVC Architectural Rules (Why the Code Is Structured This Way), 2.3 Cloud Firestore Data Architecture (14 Collections), 2. How the System Was Built (Architecture & Tech Stack), 6. Quick 5-Minute Pre-Testing Checklist, San Isidro College Digital Reservation System — Technical & Security Defense Guide

### Community 63 - "logger.js"
Cohesion: 0.53
Nodes (4): error(), formatPrefix(), info(), warn()

### Community 65 - "Block 3: The 5 Core System Flows"
Cohesion: 0.29
Nodes (7): cleanHeaderValue(), Block 3: The 5 Core System Flows, Flow 1: Public Homepage & Calendar (`index.html`), Flow 3: Staff Login, Role Separation & Live Revocation (`admin.html` → `dashboard.html`), Flow 4: Approving & Denying Bookings (`dashboard.html`), Flow 5: The Security Wall (Server-Side Defense-in-Depth), 5. Input Validation, XSS Prevention & Injection Protection

### Community 66 - "Extra 5: Complete File-by-File Dictionary (Every File in 1 Line)"
Cohesion: 0.29
Nodes (7): Build & Compiled Output (`scripts/`, `dist/`, `css/`), Controllers Layer (`js/controllers/`), Extra 5: Complete File-by-File Dictionary (Every File in 1 Line), PHP Backend (`api/`), Root Files, Services Layer (`js/services/`), Views & Vue Apps (`js/views/`, `js/vue-apps/`)

### Community 67 - "3. How Every Major Feature Was Designed & Added"
Cohesion: 0.40
Nodes (5): 3.1 Public Landing Page & Synchronized Availability Calendar (`index.html`), 3.2 Internal & External Reservation Forms (`booking.html`, `booking-controller.js`), 3.3 Official PDF Form Generator (`pdf-service.js`), 3.4 Native Hostinger PHP Email System (`api/send-email.php`, `email-service.js`), 3. How Every Major Feature Was Designed & Added

## Knowledge Gaps
- **62 isolated node(s):** `activity-log-model.js Data Model`, `admin-crud-view.js View Module`, `auth-model.js Data Model`, `Reservations Search & Filter Controls`, `booking-model.js Data Model` (+57 more)
  These have ≤1 connection - possible missing edges or undocumented components. (Counts symbols only; 346 node(s) total have ≤1 connection when file, concept and rationale nodes are included.)
- **17 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Task 2: Split Staff Account Names (Last, First, M.I. Default `N/A`) & PH Mobile Validation (`09XXXXXXXXX`)` connect `Shared Utilities & Helpers` to `Notification Service & Dropdown`, `test-admin-ux-improvements.js`, `User & Role Data Model`?**
  _High betweenness centrality (0.178) - this node is a cross-community bridge._
- **Are the 15 inferred relationships involving `Block 4: "Show Me the Code" Pinpoint Map` (e.g. with `cleanHeaderValue()` and `hasPdfMagicBytes()`) actually correct?**
  _`Block 4: "Show Me the Code" Pinpoint Map` has 15 INFERRED edges - model-reasoned connections that need verification._
- **What connects `activity-log-model.js Data Model`, `admin-crud-view.js View Module`, `auth-model.js Data Model` to the rest of the system?**
  _62 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `Dashboard Page & Core Integrations` be split into smaller, more focused modules?**
  _Cohesion score 0.05128205128205128 - nodes in this community are weakly interconnected._
- **Why does `Block 4: "Show Me the Code" Pinpoint Map` connect `PDF Generation Service` to `Block 3: The 5 Core System Flows`, `Excel Reports Vue Application`, `Shared Utilities & Helpers`, `Public Booking Form Controller`, `Booking Firestore Data Model`, `SIC Digital Reservation System — Complete Defense Study Guide`, `User & Role Data Model`, `idle-timeout.js`, `session.js`?**
  _High betweenness centrality (0.156) - this node is a cross-community bridge._
- **Should `Excel Reports Vue Application` be split into smaller, more focused modules?**
  _Cohesion score 0.06906906906906907 - nodes in this community are weakly interconnected._
- **Why does `testAccountNamesAndPhone()` connect `test-admin-ux-improvements.js` to `Shared Utilities & Helpers`?**
  _High betweenness centrality (0.107) - this node is a cross-community bridge._