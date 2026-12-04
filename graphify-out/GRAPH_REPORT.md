# Graph Report - bookingsystem  (2026-12-04)

## Corpus Check
- 51 files · ~82,797 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 10 file(s) not represented in the graph (top: .css 7, (none) 2, .rules 1)

## Summary
- 674 nodes · 989 edges · 57 communities (41 shown, 16 thin omitted)
- Extraction: 81% EXTRACTED · 19% INFERRED · 0% AMBIGUOUS · INFERRED: 189 edges (avg confidence: 0.87)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `0feee339`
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
- Public Landing Page HTML
- Admin Dashboard Controller Logic
- Booking Form Input View
- Data Management & Export Controller
- Reservation Business Rules & Workflow
- Philippine Address Geolocation Service
- System Settings Data Model
- User & Role Data Model
- Facilities Showcase Vue Application
- Reservation Booking Page
- Activity Log Controller Logic
- Admin Resource Catalog Views
- Dashboard Table & Pagination Views
- MVC Architectural Rules
- Settings & Signatories Controller
- Activity Logs Management Section
- Session Idle Timeout Security
- 4. Complete Security Architecture (Defense-in-Depth)
- 5. IT Panelist / Technical Defense Q&A Cheat Sheet
- Department & Office Data Model
- Facility Firestore Data Model
- email-service.js
- FullCalendar Event Rendering View
- Data Cleanup & Backup Modals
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
- rate-limit-service.js
- calendar-controller.js

## God Nodes (most connected - your core abstractions)
1. `Dashboard Management Portal Page` - 75 edges
2. `Reservation Booking Page` - 19 edges
3. `init()` - 15 edges
4. `Public Landing Page HTML` - 15 edges
5. `FIC Operational Manual & System Overview` - 13 edges
6. `5. IT Panelist / Technical Defense Q&A Cheat Sheet` - 12 edges
7. `4. Complete Security Architecture (Defense-in-Depth)` - 11 edges
8. `buildStandardBookingPdf()` - 10 edges
9. `notify()` - 10 edges
10. `Sidebar Navigation Component` - 10 edges

## Surprising Connections (you probably didn't know these)
- `Zero Double-Bookings Automated Conflict Detection` --conceptually_related_to--> `hasScheduleConflict()`  [INFERRED]
  FACILITY_IN_CHARGE_MANUAL.md → js/models/booking-model.js
- `Q7: *"What if someone renames a malicious `.exe` or `.html` file to `letter.pdf` and uploads it as a Letter of Intent?"*` --references--> `hasPdfMagicBytes()`  [INFERRED]
  SYSTEM_TECHNICAL_GUIDE.md → js/controllers/booking-controller.js
- `1. Server-Side Role-Based Access Control (`firestore.rules`)` --references--> `isFacilityInCharge()`  [INFERRED]
  SYSTEM_TECHNICAL_GUIDE.md → js/core/session.js
- `Q3: *"What stops someone from inspecting the JavaScript and bypassing your frontend validation or role checks?"*` --references--> `isFacilityInCharge()`  [INFERRED]
  SYSTEM_TECHNICAL_GUIDE.md → js/core/session.js
- `3.5 Dual-Role Management Portal (`admin.html`, `dashboard.html`)` --references--> `getApprovedConflictsLive()`  [INFERRED]
  SYSTEM_TECHNICAL_GUIDE.md → js/models/booking-model.js

## Import Cycles
- None detected.

## Communities (57 total, 16 thin omitted)

### Community 0 - "Dashboard Page & Core Integrations"
Cohesion: 0.05
Nodes (40): Dashboard Management Portal Page, activity-log-model.js Data Model, admin-crud-view.js View Module, auth-model.js Data Model, Reservations Search & Filter Controls, booking-model.js Data Model, classroom-model.js Data Model, admin.css Stylesheet (+32 more)

### Community 1 - "Excel Reports Vue Application"
Cohesion: 0.07
Nodes (12): buildAndDownloadExcelWorkbook(), exportToExcel(), filteredBookings(), formatEquipmentCell(), formatFacilityCell(), getBookingCategoryLabel(), getBookingFacilityColumnValue(), getBookingIsoDateStr() (+4 more)

### Community 2 - "Notification Service & Dropdown"
Cohesion: 0.19
Nodes (28): buildNotificationPayload(), clearHistory(), closeDropdown(), ensureAudioContext(), getBookingDateLabel(), getPermissionState(), getUnreadCount(), init() (+20 more)

### Community 3 - "Shared Utilities & Helpers"
Cohesion: 0.07
Nodes (14): escapeHtml(), formatExternalOrganization(), formatFacilityVisibilityLabel(), formatFilingDate(), formatTime12(), formatTimeRange12(), formatVehicleList(), getBookingLocation() (+6 more)

### Community 4 - "Public Booking Form Controller"
Cohesion: 0.10
Nodes (17): applyDateRangeMinConstraints(), applyPrefillFacilityIfNeeded(), checkConflictAndRender(), getCheckedEquipment(), handleExtLoiFileChange(), hasPdfMagicBytes(), isAllowedDate(), isPdfFile() (+9 more)

### Community 5 - "PDF Generation Service"
Cohesion: 0.12
Nodes (29): applySignatoriesData(), buildBookingPdfDoc(), buildBookingPdfDownloadUrl(), buildReportPdf(), buildStandardBookingPdf(), drawSection2Row(), computeReportVerificationCode(), decodeBookingPdfLinkPayload() (+21 more)

### Community 6 - "Booking Firestore Data Model"
Cohesion: 0.12
Nodes (17): bulkRemove(), computeLookupKey(), create(), fallbackSha256Hex(), findApprovedConflicts(), findByReferenceAndEmail(), findForReceipt(), getPublicScheduleConflicts() (+9 more)

### Community 7 - "Public Landing Page HTML"
Cohesion: 0.14
Nodes (14): Staff Portal Login Page, Staff Login Form (#loginForm), Vue 3 Login App Container (#loginApp), San Isidro College Campus Background Image, San Isidro College Logo, Availability Calendar Section (#calendar-section), Date Availability Modal (#dateAvailModal), Calendar Event Details Modal (#eventModal) (+6 more)

### Community 8 - "Admin Dashboard Controller Logic"
Cohesion: 0.15
Nodes (13): dataUrlToPdfBlobUrl(), downloadLetterOfIntentPdf(), getBookingDateBounds(), getCreatedAtMs(), getFilteredBookings(), getStatusFilteredBookings(), hasActiveSearchOrFilter(), listenBookings() (+5 more)

### Community 9 - "Booking Form Input View"
Cohesion: 0.16
Nodes (7): appendVehicleOption(), findVisibleField(), focusFirstError(), populateFacilitySelects(), setDepartmentsData(), showError(), updateIntDepartmentSchoolVisibility()

### Community 10 - "Data Management & Export Controller"
Cohesion: 0.25
Nodes (15): exportBookingsToExcel(), exportBookingsToJson(), formatEquipmentText(), getArchiveExpectedPhraseStr(), getArchiveYearMatchingBookings(), getBackupTargetBookings(), getBookingReservationDate(), getPastArchiveYears() (+7 more)

### Community 11 - "Reservation Business Rules & Workflow"
Cohesion: 0.13
Nodes (14): Schedule Conflict Warning Component, External User Reservation Form (#externalBookingForm), Internal User Reservation Form (#internalBookingForm), Letter of Intent PDF Upload Section (#extLoiGroup), Philippine Cascading Address Dropdowns (#extAddressBlock), Payment Receipt Upload Form (#receiptUploadForm), External Reservation Review Workflow, Internal Reservation Review Workflow (+6 more)

### Community 12 - "Philippine Address Geolocation Service"
Cohesion: 0.32
Nodes (12): byLabel(), collect(), enableManualAddress(), fillSelect(), init(), psgcFetch(), resetAddressBelow(), resolveDom() (+4 more)

### Community 14 - "User & Role Data Model"
Cohesion: 0.27
Nodes (6): createProfile(), getAll(), getProfile(), listenAll(), listenProfile(), normalizeProfile()

### Community 15 - "Facilities Showcase Vue Application"
Cohesion: 0.24
Nodes (3): closeFacilityDetailModal(), mounted(), openFacilityDetail()

### Community 16 - "Reservation Booking Page"
Cohesion: 0.40
Nodes (5): Reservation Booking Page, External Reservation Success Modal (#extSuccessModal), Internal Reservation Success Modal (#successModal), Receipt Upload Success Modal (#receiptSuccessModal), Reservation Mode Toggle (#userTypeToggle)

### Community 17 - "Activity Log Controller Logic"
Cohesion: 0.38
Nodes (8): filterByActor(), formatDetailsSummary(), formatLogTimestamp(), getFilteredLogs(), loadMonthLogs(), populateAccountFilterOptions(), renderStats(), renderTable()

### Community 18 - "Admin Resource Catalog Views"
Cohesion: 0.42
Nodes (7): canEditCatalog(), renderClassroomsTable(), renderDepartmentsTable(), renderDriversTable(), renderFacilitiesTable(), renderVehiclesTable(), viewOnlyLabelHtml()

### Community 19 - "Dashboard Table & Pagination Views"
Cohesion: 0.26
Nodes (8): buildPageNumbers(), formatBookingScheduleText(), getExternalOrgName(), isCollegeBooking(), isCollegeSchoolName(), populateFilterDropdowns(), renderApproveConflictModal(), renderBookingsTable()

### Community 20 - "MVC Architectural Rules"
Cohesion: 0.24
Nodes (7): getReasonMessage(), login(), mounted(), Debugging Guide (Symptom to File), Project Folder Structure, System Overview, Technology Stack & Frameworks

### Community 21 - "Settings & Signatories Controller"
Cohesion: 0.39
Nodes (8): listenBookingIdConfig(), listenSignatoriesConfig(), renderPreviewSignatorySlot(), syncBookingIdFormFromState(), syncSignatoriesFormFromState(), updateActiveBookingIdBadges(), updateBookingIdDraftPreview(), updateSignatoriesPreview()

### Community 22 - "Activity Logs Management Section"
Cohesion: 0.29
Nodes (8): activity-log-controller.js Controller, Staff Activity Logs Section, Delete Monthly Logs Confirmation Modal, Booking ID Settings Section, Reset Booking ID Confirmation Modal, settings-controller.js Controller, Sidebar Navigation Component, PDF Signatories Section

### Community 23 - "Session Idle Timeout Security"
Cohesion: 0.61
Nodes (7): evaluateIdleState(), hideWarningModal(), init(), recordActivity(), showWarningModal(), triggerIdleLogout(), updateCountdownDisplay()

### Community 24 - "4. Complete Security Architecture (Defense-in-Depth)"
Cohesion: 0.07
Nodes (23): cleanHeaderValue(), error(), formatPrefix(), info(), warn(), isAdmin(), isFacilityInCharge(), isStaff() (+15 more)

### Community 25 - "5. IT Panelist / Technical Defense Q&A Cheat Sheet"
Cohesion: 0.08
Nodes (24): getApprovedConflictsLive(), 1. 60-Second System Summary (How to Introduce It), 2.1 Technology Stack, 2.2 MVC Architectural Rules (Why the Code Is Structured This Way), 2.3 Cloud Firestore Data Architecture (14 Collections), 2. How the System Was Built (Architecture & Tech Stack), 3.1 Public Landing Page & Synchronized Availability Calendar (`index.html`), 3.2 Internal & External Reservation Forms (`booking.html`, `booking-controller.js`) (+16 more)

### Community 27 - "Department & Office Data Model"
Cohesion: 0.38
Nodes (3): getActive(), getActiveByCategory(), getAll()

### Community 29 - "email-service.js"
Cohesion: 0.40
Nodes (9): canSendPublicSubmissionEmail(), getHostingerEmailEndpoint(), init(), isAllowedOrigin(), resolveFicContactEmail(), sendStatusNotification(), sendSubmissionConfirmation(), sendViaEmailJsFallback() (+1 more)

### Community 30 - "FullCalendar Event Rendering View"
Cohesion: 0.28
Nodes (11): buildFacilityColorMap(), createCalendar(), generateOverflowColor(), getFacilityColor(), injectDayCellStyles(), normalizeFacilityKey(), renderApprovedEvents(), renderCalendarLegend() (+3 more)

### Community 31 - "Data Cleanup & Backup Modals"
Cohesion: 0.33
Nodes (6): data-management-controller.js Controller, Backup, Restore & Mass Cleanup Section, Danger Zone Monthly Data Cleanup, Administrator Password Re-authentication Modal, Confidential Public Schedule Sync, System Submission Mode Control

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
Cohesion: 0.70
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

### Community 56 - "rate-limit-service.js"
Cohesion: 0.57
Nodes (7): checkAndConsume(), evaluateLocalLimit(), formatWaitTime(), getServerEndpoint(), loadLocalState(), pruneAndSave(), recordLocalSubmission()

### Community 57 - "calendar-controller.js"
Cohesion: 0.32
Nodes (4): applyFacilitiesAndRefreshColors(), loadFacilities(), onDateClick(), openDateAvailability()

## Knowledge Gaps
- **62 isolated node(s):** `activity-log-model.js Data Model`, `admin-crud-view.js View Module`, `auth-model.js Data Model`, `Reservations Search & Filter Controls`, `booking-model.js Data Model` (+57 more)
  These have ≤1 connection - possible missing edges or undocumented components. (Counts symbols only; 271 node(s) total have ≤1 connection when file, concept and rationale nodes are included.)
- **16 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Reservation Booking Page` connect `Reservation Booking Page` to `Public Booking Form Controller`, `PDF Generation Service`, `Booking Firestore Data Model`, `Public Landing Page HTML`, `Reservation Business Rules & Workflow`, `Philippine Address Geolocation Service`, `MVC Architectural Rules`, `Facility Firestore Data Model`, `email-service.js`?**
  _High betweenness centrality (0.085) - this node is a cross-community bridge._
- **What connects `activity-log-model.js Data Model`, `admin-crud-view.js View Module`, `auth-model.js Data Model` to the rest of the system?**
  _62 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `Dashboard Page & Core Integrations` be split into smaller, more focused modules?**
  _Cohesion score 0.05128205128205128 - nodes in this community are weakly interconnected._
- **Why does `MVC Architectural Rules` connect `MVC Architectural Rules` to `Excel Reports Vue Application`, `Public Booking Form Controller`, `Booking Firestore Data Model`, `Public Landing Page HTML`, `Facilities Showcase Vue Application`, `Reservation Booking Page`?**
  _High betweenness centrality (0.057) - this node is a cross-community bridge._
- **Should `Excel Reports Vue Application` be split into smaller, more focused modules?**
  _Cohesion score 0.07142857142857142 - nodes in this community are weakly interconnected._
- **Why does `5. IT Panelist / Technical Defense Q&A Cheat Sheet` connect `5. IT Panelist / Technical Defense Q&A Cheat Sheet` to `4. Complete Security Architecture (Defense-in-Depth)`, `Public Booking Form Controller`?**
  _High betweenness centrality (0.044) - this node is a cross-community bridge._
- **Should `Shared Utilities & Helpers` be split into smaller, more focused modules?**
  _Cohesion score 0.07130124777183601 - nodes in this community are weakly interconnected._