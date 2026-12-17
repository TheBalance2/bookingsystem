<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="app-base-url" content="{{ rtrim(url('/'), '/') }}">
  <meta name="theme-color" content="#f7f6f2">
  <meta name="referrer" content="strict-origin-when-cross-origin">
  <meta http-equiv="Content-Security-Policy" content="default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://cdn.sheetjs.com; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com; font-src 'self' data: https://fonts.gstatic.com; img-src 'self' data: blob: https:; connect-src 'self' https://psgc.gitlab.io https://cdn.jsdelivr.net; frame-src 'self' blob: data:; object-src 'self' blob: data:; base-uri 'self'; form-action 'self';">
  <meta name="description" content="Admin & Facility-In-Charge Dashboard — Manage facility and equipment reservations at San Isidro College.">
  <title>Management Portal — San Isidro College</title>
  <link rel="icon" type="image/png" href="{{ asset('images/sic-header-logo.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <!-- Bootstrap 5 Grid & Utilities -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap-grid.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap-utilities.min.css">
  <link rel="stylesheet" href="{{ asset('dist/dashboard.min.css?v=38') }}">
</head>
<body>
  <a href="#dashboardMain" class="skip-link">Skip to dashboard content</a>

  <!-- ============================================================
       DASHBOARD LAYOUT
       ============================================================ -->
  <div class="dashboard-layout">

    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar" aria-label="Portal Navigation">
      <div class="sidebar-brand">
        <img src="{{ asset('images/sic-header-logo.png') }}" alt="San Isidro College Seal" width="38" height="38" class="sidebar-logo">
        <div class="sidebar-brand-text">
          <h2>San Isidro College</h2>
          <span>Management Portal</span>
        </div>
      </div>

      <nav class="sidebar-nav" aria-label="Main Menu">
        <div class="sidebar-section-label">Reservations</div>
        <button type="button" class="sidebar-link active" data-filter="all">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
          Dashboard
        </button>
        <button type="button" class="sidebar-link" data-filter="Pending">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
          Pending Requests
        </button>
        <button type="button" class="sidebar-link" data-filter="Payment Under Review">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
          Payment Review
        </button>
        <button type="button" class="sidebar-link" data-filter="Approved">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
          Approved
        </button>
        <button type="button" class="sidebar-link" data-filter="Rejected">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
          Denied
        </button>
        <button type="button" class="sidebar-link" data-filter="Archived">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="21 8 21 21 3 21 3 8"/><rect x="1" y="3" width="22" height="5"/><line x1="10" y1="12" x2="14" y2="12"/></svg>
          Archived
        </button>
        <button type="button" class="sidebar-link" data-filter="Conflicts">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
          Schedule Conflicts
        </button>

        <div class="sidebar-nav-group">
          <div class="sidebar-section-label">Resources &amp; Config</div>
          <button type="button" class="sidebar-link admin-only" id="sidebarFacilities" data-view="facilities">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
            Manage Facilities
          </button>
          <button type="button" class="sidebar-link admin-only" id="sidebarVehicles" data-view="vehicles">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 17h14M5 17a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h4l2 2h4a2 2 0 0 1 2 2v1M5 17l-1 4h16l-1-4"/><circle cx="7.5" cy="17" r="1.5"/><circle cx="16.5" cy="17" r="1.5"/></svg>
            Manage Vehicles
          </button>
          <button type="button" class="sidebar-link admin-only" id="sidebarDepartments" data-view="departments">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            Manage Departments
          </button>
          <button type="button" class="sidebar-link admin-only" id="sidebarEquipments" data-view="equipments">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
            Manage Equipments
          </button>
          <button type="button" class="sidebar-link" id="sidebarReports" data-view="reports">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
            Reports
          </button>
          <button type="button" class="sidebar-link admin-only" id="sidebarIdSettings" data-view="idSettings">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="4" y1="9" x2="20" y2="9"/><line x1="4" y1="15" x2="20" y2="15"/><line x1="10" y1="3" x2="8" y2="21"/><line x1="16" y1="3" x2="14" y2="21"/></svg>
            Booking ID Settings
          </button>
          <button type="button" class="sidebar-link" id="sidebarSignatories" data-view="signatories">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
            PDF Signatories
          </button>
        </div>

        <!-- True Admin Only Navigation -->
        <div class="admin-only sidebar-nav-group">
          <div class="sidebar-section-label">Administration</div>
          <button type="button" class="sidebar-link" id="sidebarAccounts" data-view="accounts">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>
            Manage Accounts
          </button>
          <button type="button" class="sidebar-link" id="sidebarActivityLogs" data-view="activityLogs">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
            Activity Logs
          </button>
          <button type="button" class="sidebar-link" id="sidebarDataManagement" data-view="dataManagement">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>
            Backup &amp; Cleanup
          </button>
        </div>
      </nav>

      <div class="sidebar-footer">
        <a href="{{ url('/') }}" class="sidebar-link">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
          Back to Site
        </a>
        <button type="button" class="sidebar-link" id="logoutBtn">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
          Sign Out
        </button>
      </div>
    </aside>
    <div class="sidebar-backdrop" id="sidebarBackdrop" aria-hidden="true"></div>

    <!-- Main Content -->
    <main class="dashboard-main" id="dashboardMain">

      <!-- Topbar -->
      <div class="dashboard-topbar d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center" style="gap: var(--space-md);">
          <button type="button" id="mobileMenuBtn" class="mobile-menu-btn" aria-label="Toggle navigation menu" aria-expanded="false" aria-controls="sidebar">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
          </button>
          <div>
            <h1>Dashboard</h1>
            <p class="topbar-subtitle">Manage facility &amp; vehicle reservations</p>
          </div>
        </div>
        <div class="admin-info d-flex align-items-center">
          <button type="button" class="btn-topbar-id-settings admin-only" id="openIdSettingsBtn" title="Customize or reset sequential Booking IDs">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="4" y1="9" x2="20" y2="9"/><line x1="4" y1="15" x2="20" y2="15"/><line x1="10" y1="3" x2="8" y2="21"/><line x1="16" y1="3" x2="14" y2="21"/></svg>
            <span class="id-btn-label">Next ID:</span>
            <strong id="topbarNextBookingId">SIC-2026-001</strong>
          </button>

          <button type="button" class="btn btn-sm btn-special-booking" id="specialBookingBtn">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Special Booking
          </button>

          <!-- Notification Bell & Dropdown -->
          <div class="notif-wrapper" id="notifWrapper">
            <button type="button" class="notif-bell-btn" id="notifBellBtn" aria-label="Booking notifications" aria-haspopup="true" aria-expanded="false">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
              </svg>
              <span class="notif-status-dot" id="notifStatusDot" aria-hidden="true"></span>
              <span class="notif-badge" id="notifBadge" style="display:none;">0</span>
            </button>

            <div class="notif-dropdown" id="notifDropdown" role="region" aria-label="Recent booking notifications">
              <div class="notif-dropdown-header">
                <h3>Notifications</h3>
                <div class="notif-dropdown-actions">
                  <button type="button" class="notif-action-btn" id="notifMuteBtn" aria-pressed="false"></button>
                  <button type="button" class="notif-action-btn read-all" id="notifReadAllBtn" style="display:none;">Read All</button>
                  <button type="button" class="notif-action-btn clear" id="notifClearBtn" style="display:none;">Clear</button>
                </div>
              </div>

              <div class="notif-perm-banner" id="notifPermBanner" style="display:none;"></div>

              <div class="notif-list" id="notifList"></div>

              <div class="notif-dropdown-footer">
                Tip: Keep this tab open (or pinned) and exclude this site from browser Sleeping Tabs / Memory Saver for uninterrupted background alerts.
              </div>
            </div>
          </div>

          <div class="admin-user-pill">
            <span id="adminRoleBadge" class="role-badge" style="display:none;"></span>
            <span id="adminEmail">admin</span>
            <div class="admin-avatar" id="adminAvatar">A</div>
          </div>
        </div>
      </div>

      <!-- Stats (Bootstrap 5 Responsive Grid) -->
      <div class="stats-grid row g-3">
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="stat-card h-100">
            <div class="stat-icon pending" aria-hidden="true">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            </div>
            <div class="stat-info">
              <h3 id="statPending">0</h3>
              <p>Pending</p>
            </div>
          </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="stat-card h-100">
            <div class="stat-icon approved" aria-hidden="true">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            </div>
            <div class="stat-info">
              <h3 id="statApproved">0</h3>
              <p>Approved</p>
            </div>
          </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="stat-card h-100">
            <div class="stat-icon rejected" aria-hidden="true">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
            </div>
            <div class="stat-info">
              <h3 id="statRejected">0</h3>
              <p>Denied</p>
            </div>
          </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="stat-card h-100">
            <div class="stat-icon total" aria-hidden="true">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
            </div>
            <div class="stat-info">
              <h3 id="statTotal">0</h3>
              <p>Total</p>
            </div>
          </div>
        </div>
      </div>

      <!-- Filter Tabs -->
      <div class="filter-tabs" id="filterTabs">
        <button type="button" class="filter-tab active" data-filter="all">
          All <span class="count" id="countAll">0</span>
        </button>
        <button type="button" class="filter-tab" data-filter="Pending">
          Pending <span class="count" id="countPending">0</span>
        </button>
        <button type="button" class="filter-tab" data-filter="Payment Under Review">
          Payment Review <span class="count" id="countReview">0</span>
        </button>
        <button type="button" class="filter-tab" data-filter="Approved">
          Approved <span class="count" id="countApproved">0</span>
        </button>
        <button type="button" class="filter-tab" data-filter="Rejected">
          Denied <span class="count" id="countRejected">0</span>
        </button>
        <button type="button" class="filter-tab" data-filter="Archived">
          Archived <span class="count" id="countArchived">0</span>
        </button>
        <button type="button" class="filter-tab filter-tab-conflicts" data-filter="Conflicts">
          &#9888; Conflicts <span class="count" id="countConflicts">0</span>
        </button>
      </div>

      <!-- Search & Filter Bar -->
      <div class="booking-filters-card" id="bookingFilters">
        <div class="booking-filters-top">
          <div class="booking-search-box">
            <svg class="booking-search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <circle cx="11" cy="11" r="8"/>
              <line x1="21" y1="21" x2="16.65" y2="16.65"/>
            </svg>
            <input type="text" id="bookingSearchInput" placeholder="Search ref no., requester name, email, purpose&hellip;" autocomplete="off" spellcheck="false" aria-label="Search reservations">
            <button type="button" class="booking-search-clear" id="bookingSearchClearBtn" aria-label="Clear search" style="display:none;">&times;</button>
          </div>
          <div class="booking-filters-meta">
            <span class="booking-results-summary" id="bookingResultsSummary">Showing 0 of 0 reservations</span>
            <button type="button" class="btn-clear-filters" id="clearBookingFiltersBtn" disabled>
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <line x1="18" y1="6" x2="6" y2="18"/>
                <line x1="6" y1="6" x2="18" y2="18"/>
              </svg>
              Clear
            </button>
          </div>
        </div>

        <div class="booking-filters-grid">
          <div class="booking-filter-group">
            <label for="filterFacilityVehicle">Facility / Vehicle</label>
            <select id="filterFacilityVehicle">
              <option value="">All Facilities &amp; Vehicles</option>
            </select>
          </div>

          <div class="booking-filter-group">
            <label for="filterUserType">User Type</label>
            <select id="filterUserType">
              <option value="">All Types</option>
              <option value="Internal">Internal</option>
              <option value="External">External</option>
            </select>
          </div>

          <div class="booking-filter-group">
            <label for="filterDeptOrg">Department / Org</label>
            <select id="filterDeptOrg">
              <option value="">All Departments / Orgs</option>
            </select>
          </div>

          <div class="booking-filter-group">
            <label for="filterDateFrom">Event From</label>
            <input type="date" id="filterDateFrom">
          </div>

          <div class="booking-filter-group">
            <label for="filterDateTo">Event To</label>
            <input type="date" id="filterDateTo">
          </div>

          <div class="booking-filter-group">
            <label for="filterSort">Sort By</label>
            <select id="filterSort">
              <option value="submitted_desc">Newest Submitted</option>
              <option value="submitted_asc">Oldest Submitted</option>
              <option value="event_asc">Upcoming Event Date</option>
              <option value="event_desc">Latest Event Date</option>
              <option value="ref_asc">Booking ID (001 &rarr; 999)</option>
              <option value="ref_desc">Booking ID (999 &rarr; 001)</option>
            </select>
          </div>
        </div>
      </div>

      <!-- Table -->
      <div class="table-card">
        <div class="table-responsive">
          <table class="bookings-table">
            <thead>
              <tr>
                <th>Reference</th>
                <th>Requester</th>
                <th>Type</th>
                <th>Facility</th>
                <th>Event Schedule</th>
                <th>Submitted</th>
                <th>Purpose</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody id="bookingsTableBody">
              <!-- Rows inserted dynamically -->
            </tbody>
          </table>
        </div>

        <!-- Empty state -->
        <div class="empty-state" id="emptyState" style="display:none;">
          <h3 id="emptyStateTitle">No reservations found</h3>
          <p id="emptyStateText">There are no reservations matching the current filter.</p>
        </div>

        <!-- Pagination (10 bookings per page) -->
        <div class="table-pagination" id="bookingsPagination" style="display:none;" role="navigation" aria-label="Reservations pagination"></div>
      </div>

      <!-- ============================================================
           FACILITY & CLASSROOM MANAGEMENT SECTION (hidden by default)
           ============================================================ -->
      <div id="facilitiesSection" style="display:none;">
        <div class="facility-mgmt-header">
          <div>
            <h2 class="facility-mgmt-title">Manage Facilities</h2>
            <p style="color:var(--gray-400); font-size:0.9rem; margin-top:2px;">Add, edit, or remove facilities and configure which booking forms they appear in</p>
          </div>
          <button class="btn btn-primary btn-sm admin-only" id="addFacilityBtn">
            Add Facility
          </button>
        </div>

        <div class="table-card">
          <div class="table-responsive">
            <table class="bookings-table" id="facilitiesTable">
              <thead>
                <tr>
                  <th>Name</th>
                  <th>Description</th>
                  <th>Capacity</th>
                  <th>Shown In</th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody id="facilitiesTableBody">
                <!-- Rows inserted dynamically -->
              </tbody>
            </table>
          </div>

          <div class="empty-state" id="facilitiesEmptyState" style="display:none;">
            <h3>No facilities yet</h3>
            <p>Click "Add Facility" to create your first facility.</p>
          </div>
        </div>

        <!-- Manage Classrooms (Option A — inside Manage Facilities page) -->
        <div class="facility-mgmt-header" style="margin-top:var(--space-2xl);">
          <div>
            <h2 class="facility-mgmt-title">Manage Classrooms</h2>
            <p style="color:var(--gray-400); font-size:0.9rem; margin-top:2px;">Add, edit, or remove classrooms shown in the dropdown when a user selects "Classroom"</p>
          </div>
          <button class="btn btn-primary btn-sm admin-only" id="addClassroomBtn">
            Add Classroom
          </button>
        </div>

        <div class="table-card">
          <div class="table-responsive">
            <table class="bookings-table" id="classroomsTable">
              <thead>
                <tr>
                  <th>Classroom Name / Room No.</th>
                  <th>Capacity</th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody id="classroomsTableBody">
                <!-- Rows inserted dynamically -->
              </tbody>
            </table>
          </div>

          <div class="empty-state" id="classroomsEmptyState" style="display:none;">
            <h3>No classrooms yet</h3>
            <p>Click "Add Classroom" to add a classroom to the list.</p>
          </div>
        </div>
      </div>

      <!-- ============================================================
           VEHICLE & DRIVER MANAGEMENT SECTION (hidden by default)
           ============================================================ -->
      <div id="vehiclesSection" style="display:none;">
        <div class="facility-mgmt-header">
          <div>
            <h2 class="facility-mgmt-title">Manage Vehicles</h2>
            <p style="color:var(--gray-400); font-size:0.9rem; margin-top:2px;">Add, edit, or remove campus vehicles available for reservation</p>
          </div>
          <button class="btn btn-primary btn-sm admin-only" id="addVehicleBtn">
            Add Vehicle
          </button>
        </div>

        <div class="table-card">
          <div class="table-responsive">
            <table class="bookings-table" id="vehiclesTable">
              <thead>
                <tr>
                  <th>Vehicle Name</th>
                  <th>Description</th>
                  <th>Capacity</th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody id="vehiclesTableBody">
                <!-- Rows inserted dynamically -->
              </tbody>
            </table>
          </div>

          <div class="empty-state" id="vehiclesEmptyState" style="display:none;">
            <h3>No vehicles yet</h3>
            <p>Click "Add Vehicle" to create your first vehicle profile.</p>
          </div>
        </div>

        <!-- Manage Drivers (inside Manage Vehicles page) -->
        <div class="facility-mgmt-header" style="margin-top:var(--space-2xl);">
          <div>
            <h2 class="facility-mgmt-title">Manage Drivers</h2>
            <p style="color:var(--gray-400); font-size:0.9rem; margin-top:2px;">Add, edit, or remove drivers and their contact numbers for vehicle booking assignments</p>
          </div>
          <button class="btn btn-primary btn-sm admin-only" id="addDriverBtn">
            Add Driver
          </button>
        </div>

        <div class="table-card">
          <div class="table-responsive">
            <table class="bookings-table" id="driversTable">
              <thead>
                <tr>
                  <th>Driver Name</th>
                  <th>Phone Number</th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody id="driversTableBody">
                <!-- Rows inserted dynamically -->
              </tbody>
            </table>
          </div>

          <div class="empty-state" id="driversEmptyState" style="display:none;">
            <h3>No drivers yet</h3>
            <p>Click "Add Driver" to add your first driver profile.</p>
          </div>
        </div>
      </div>

      <!-- ============================================================
           DEPARTMENTS & OFFICES MANAGEMENT SECTION (hidden by default)
           ============================================================ -->
      <div id="departmentsSection" style="display:none;">
        <div class="facility-mgmt-header">
          <div>
            <h2 class="facility-mgmt-title">Manage Departments &amp; Offices</h2>
            <p style="color:var(--gray-400); font-size:0.9rem; margin-top:2px;">Manage Internal Schools &amp; Offices under College, IBED, Non-teaching Personnel, and Administration, plus their Dean / Principal / Office Head for automatic PDF signatories</p>
          </div>
          <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
            <select id="deptCategoryFilter" style="padding:0.48rem 0.85rem; border:1.5px solid var(--gray-200); border-radius:var(--radius-sm); font-size:0.88rem; color:var(--navy); background:var(--white);">
              <option value="all">All Categories</option>
              <option value="College">College</option>
              <option value="IBED">IBED</option>
              <option value="Non-teaching Personnel">Non-teaching Personnel</option>
              <option value="Administration">Administration</option>
            </select>
            <button class="btn btn-primary btn-sm admin-only" id="addDepartmentBtn">
              Add Office / School
            </button>
          </div>
        </div>

        <div class="table-card">
          <div class="table-responsive">
            <table class="bookings-table" id="departmentsTable">
              <thead>
                <tr>
                  <th>Department Category</th>
                  <th>Office / School Name</th>
                  <th>Dean / Principal / Office Head</th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody id="departmentsTableBody">
                <!-- Rows inserted dynamically -->
              </tbody>
            </table>
          </div>

          <div class="empty-state" id="departmentsEmptyState" style="display:none;">
            <h3>No offices or schools found</h3>
            <p>Click "Add Office / School" to add an office or school and its Dean / Principal / Office Head.</p>
          </div>
        </div>
      </div>

      <!-- ============================================================
           EQUIPMENTS MANAGEMENT SECTION (Admin Only — hidden by default)
           ============================================================ -->
      <div id="equipmentsSection" style="display:none;">
        <div class="facility-mgmt-header">
          <div>
            <h2 class="facility-mgmt-title">Manage Equipments</h2>
            <p style="color:var(--gray-400); font-size:0.9rem; margin-top:2px;">Add, edit, or remove reservable campus equipment items shown on Internal, External, and Special Booking forms</p>
          </div>
          <button class="btn btn-primary btn-sm admin-only" id="addEquipmentBtn">
            Add Equipment
          </button>
        </div>

        <div class="table-card">
          <div class="table-responsive">
            <table class="bookings-table" id="equipmentsTable">
              <thead>
                <tr>
                  <th>Equipment Name</th>
                  <th>Shown In</th>
                  <th>Max Qty</th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody id="equipmentsTableBody">
                <!-- Rows inserted dynamically -->
              </tbody>
            </table>
          </div>

          <div class="empty-state" id="equipmentsEmptyState" style="display:none;">
            <h3>No equipment items found</h3>
            <p>Click "Add Equipment" to add your first reservable equipment item.</p>
          </div>
        </div>
      </div>

      <!-- ============================================================
           REPORTS SECTION (Vue.js 3 Reactive App — hidden by default)
           ============================================================ -->
      <div id="reportsSection" style="display:none;" v-cloak>
        <div class="facility-mgmt-header d-flex align-items-center justify-content-between">
          <div>
            <h2 class="facility-mgmt-title">Generate Reports</h2>
            <p style="color:var(--gray-400); font-size:0.9rem; margin-top:2px;">Filter and export reservation records as a protected print-only PDF report (or Excel spreadsheet for Administrators)</p>
          </div>
        </div>

        <!-- Report Filters -->
        <div class="report-filters-card">
          <div class="report-filters-grid">
            <div class="report-filter-group">
              <label for="reportStatus">Booking Status</label>
              <select id="reportStatus" v-model="selectedStatus">
                <option value="Approved">Approved Only</option>
                <option value="all">All Statuses</option>
                <option value="Pending">Pending &amp; Under Review</option>
                <option value="Rejected">Denied Only</option>
              </select>
            </div>
            <div class="report-filter-group">
              <label for="reportUserType">User Type</label>
              <select id="reportUserType" v-model="selectedUserType">
                <option value="all">All User Types</option>
                <option value="Internal">Internal Users</option>
                <option value="External">External Users</option>
              </select>
            </div>
            <div class="report-filter-group">
              <label for="reportFacility">Facility / Vehicle</label>
              <select id="reportFacility" v-model="selectedFacility">
                <option value="all">All Facilities &amp; Vehicles</option>
                <option value="Vehicle">All Vehicles (Transportation)</option>
                <optgroup label="Campus Facilities" v-if="facilities.length > 0">
                  <option v-for="f in facilities" :key="f.id" :value="'fac:' + f.name">@{{ f.name }}</option>
                </optgroup>
                <optgroup label="Campus Vehicles" v-if="vehicles.length > 0">
                  <option v-for="v in vehicles" :key="v.id" :value="'veh:' + v.name">@{{ v.name }}</option>
                </optgroup>
              </select>
            </div>
            <div class="report-filter-group">
              <label for="reportMonth">Month</label>
              <select id="reportMonth" v-model.number="selectedMonth">
                <option :value="-1">Entire Year (All Months)</option>
                <option v-for="(m, idx) in MONTHS" :key="idx" :value="idx">@{{ m }}</option>
              </select>
            </div>
            <div class="report-filter-group">
              <label for="reportYear">Year</label>
              <select id="reportYear" v-model.number="selectedYear">
                <option v-for="y in years" :key="y" :value="y">@{{ y }}</option>
              </select>
            </div>
            <div class="report-filter-group report-filter-action report-export-actions">
              <button type="button" class="btn btn-primary btn-sm" id="generatePdfReportBtn" @click="exportToPdf">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" style="vertical-align: middle; margin-right: 6px;">
                  <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                  <polyline points="14 2 14 8 20 8"/>
                  <line x1="16" y1="13" x2="8" y2="13"/>
                  <line x1="16" y1="17" x2="8" y2="17"/>
                </svg>
                Download PDF Report
              </button>
              <button type="button" class="btn btn-outline btn-sm" id="generateReportBtn" v-if="isAdmin" @click="exportToExcel">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" style="vertical-align: middle; margin-right: 6px;">
                  <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                  <polyline points="7 10 12 15 17 10"/>
                  <line x1="12" y1="15" x2="12" y2="3"/>
                </svg>
                Download Excel Report
              </button>
            </div>
          </div>
        </div>

        <!-- Report Preview -->
        <div class="table-card" id="reportPreviewCard">
          <div class="report-preview-header d-flex align-items-center justify-content-between">
            <h3 id="reportPreviewTitle">@{{ previewTitle }}</h3>
            <span class="report-record-count" id="reportRecordCount">@{{ recordCountText }}</span>
          </div>
          <div class="table-responsive" v-if="filteredBookings.length > 0">
            <table class="bookings-table" id="reportPreviewTable">
              <thead>
                <tr>
                  <th>Reference</th>
                  <th>Date &amp; Time</th>
                  <th>Facility / Vehicle</th>
                  <th>Requester</th>
                  <th>Type</th>
                  <th>Dept / Org</th>
                  <th>Purpose</th>
                  <th>Persons</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody id="reportPreviewBody">
                <tr v-for="b in paginatedBookings" :key="b.id">
                  <td><strong style="color:var(--navy);">@{{ b.referenceId || b.id }}</strong></td>
                  <td>
                    @{{ formatDateCell(b) }}<br>
                    <small style="color:var(--gray-400);">@{{ formatTimeCell(b) }}</small>
                  </td>
                  <td>
                    <strong>@{{ formatFacilityCell(b) }}</strong>
                    <div v-if="b.assignedDriverName" style="font-size:0.76rem; color:var(--gray-400);">Driver: @{{ b.assignedDriverName }}</div>
                  </td>
                  <td>@{{ formatRequesterName(b) }}</td>
                  <td><span class="user-badge" :class="(b.userType || 'Internal').toLowerCase()">@{{ b.userType || 'Internal' }}</span></td>
                  <td>@{{ formatDeptOrg(b) }}</td>
                  <td style="max-width:200px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" :title="b.purpose || ''">@{{ b.purpose || '—' }}</td>
                  <td style="font-variant-numeric:tabular-nums;">@{{ b.numPersons || '—' }}</td>
                  <td><span class="status-badge" :class="formatStatusClass(b.status)"><span class="status-dot"></span> @{{ formatStatusLabel(b.status) }}</span></td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="empty-state" id="reportEmptyState" v-else>
            <h3>No matching bookings found</h3>
            <p>There are no reservations matching the selected report filters.</p>
          </div>

          <!-- Reports Pagination (10 per page) -->
          <div class="table-pagination" v-if="filteredBookings.length > 0" role="navigation" aria-label="Report preview pagination">
            <div class="pagination-info">
              Showing <strong>@{{ pageStart }}&ndash;@{{ pageEnd }}</strong> of <strong>@{{ filteredBookings.length }}</strong> @{{ filteredBookings.length === 1 ? 'record' : 'records' }}
              <span class="pagination-page-indicator">(Page @{{ currentPage }} of @{{ totalPages }})</span>
            </div>
            <div class="pagination-controls">
              <button type="button" class="pagination-btn pagination-nav-btn" @click="goToPage(currentPage - 1)" :disabled="currentPage <= 1" aria-label="Previous report page">
                &larr; Previous
              </button>
              <button
                v-for="p in visiblePageNumbers"
                :key="p"
                type="button"
                class="pagination-btn"
                :class="{ active: p === currentPage, 'pagination-ellipsis': p === '...' }"
                :disabled="p === '...'"
                @click="p !== '...' && goToPage(p)"
              >
                @{{ p }}
              </button>
              <button type="button" class="pagination-btn pagination-nav-btn" @click="goToPage(currentPage + 1)" :disabled="currentPage >= totalPages" aria-label="Next report page">
                Next &rarr;
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- ============================================================
           BOOKING ID SETTINGS SECTION (hidden by default)
           ============================================================ -->
      <div id="idSettingsSection" style="display:none;">
        <div class="facility-mgmt-header">
          <div>
            <h2 class="facility-mgmt-title">Booking ID Settings</h2>
            <p style="color:var(--gray-400); font-size:0.9rem; margin-top:2px;">Customize the sequential reservation ID format or reset the counter back to 001</p>
          </div>
          <button type="button" class="btn btn-outline btn-sm" onclick="switchToBookingsView()">
            &larr; Back to Bookings
          </button>
        </div>

        <!-- Live Next ID Banner -->
        <div class="id-settings-banner">
          <div class="id-settings-banner-main">
            <span class="id-settings-eyebrow">Active Next Booking ID</span>
            <div class="id-settings-current-code" id="activeNextBookingIdDisplay">SIC-2026-001</div>
            <p class="id-settings-banner-sub">
              Assigned sequentially across all new <strong>Internal</strong>, <strong>External</strong>, and <strong>Special</strong> bookings (001, 002, 003&hellip;). Downloadable PDF <em>Control Numbers</em> automatically match this ID.
            </p>
          </div>
          <div class="id-settings-banner-preview" id="draftPreviewBox">
            <span class="id-settings-preview-label">Form Preview (Next 3 IDs)</span>
            <div class="id-settings-sequence-pills" id="idSequencePreviewPills">
              <span class="id-seq-pill primary">SIC-2026-001</span>
              <span class="id-seq-arrow">&rarr;</span>
              <span class="id-seq-pill">SIC-2026-002</span>
              <span class="id-seq-arrow">&rarr;</span>
              <span class="id-seq-pill">SIC-2026-003</span>
            </div>
          </div>
        </div>

        <!-- Two-Column Settings Cards -->
        <div class="id-settings-grid">
          <!-- Card 1: Customize Prefix, Year & Sequence -->
          <div class="id-settings-card">
            <div class="id-settings-card-header">
              <h3>Customize ID Format</h3>
              <p>Update the prefix, year (e.g., for 2027), or starting number for upcoming reservations.</p>
            </div>

            <form id="bookingIdConfigForm" novalidate>
              <div class="form-grid" style="gap:var(--space-md);">
                <div class="form-group">
                  <label for="idConfigPrefix">ID Prefix <span class="required">*</span></label>
                  <input type="text" id="idConfigPrefix" class="input-uppercase" autocapitalize="characters" maxlength="12" placeholder="e.g. SIC" value="SIC" required>
                  <small class="id-field-hint">Uppercase letters/numbers before the year (default: SIC)</small>
                </div>

                <div class="form-group">
                  <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                    <label for="idConfigYear" style="margin-bottom:0;">Year / Segment <span class="required">*</span></label>
                    <button type="button" class="id-inline-link-btn" id="useCurrentYearBtn">Use Current Year</button>
                  </div>
                  <input type="text" id="idConfigYear" maxlength="10" placeholder="e.g. 2026" value="2026" required>
                  <small class="id-field-hint">Change this when transitioning to a new year (e.g., 2027)</small>
                </div>

                <div class="form-group full-width">
                  <label for="idConfigNextSeq">Next Sequence Number <span class="required">*</span></label>
                  <input type="number" id="idConfigNextSeq" min="1" step="1" placeholder="e.g. 1" value="1" required>
                  <small class="id-field-hint">Numbers from 1–999 are zero-padded to 3 digits (1 &rarr; 001, 2 &rarr; 002). Existing bookings keep their already-issued IDs.</small>
                </div>
              </div>

              <div class="form-actions admin-only" style="margin-top:var(--space-lg); display:flex; gap:10px; flex-wrap:wrap;">
                <button type="submit" class="btn btn-primary btn-sm" id="saveIdConfigBtn">
                  Save ID Settings
                </button>
                <button type="button" class="btn btn-outline btn-sm" id="revertIdConfigBtn">
                  Revert Edits
                </button>
              </div>
            </form>
          </div>

          <!-- Card 2: Quick Reset to 001 -->
          <div class="id-settings-card id-reset-card">
            <div class="id-settings-card-header">
              <h3>Reset Counter to 001</h3>
              <p>Start numbering back from the first booking (<strong>001</strong>) at any time.</p>
            </div>

            <div class="id-reset-info-box">
              <ul class="id-reset-list">
                <li>Resets the next booking number back to <strong>001</strong> using the Prefix and Year in the form (<strong id="resetCardTargetPreview">SIC-2026-001</strong>).</li>
                <li>Existing bookings in MySQL keep their already-issued Reference IDs untouched.</li>
                <li>All subsequent Internal, External, and Special bookings will continue from <strong>001</strong>, <strong>002</strong>, <strong>003</strong>, and so on.</li>
              </ul>
            </div>

            <div class="id-reset-actions admin-only">
              <button type="button" class="btn btn-danger btn-sm" id="resetCounterToOneBtn">
                Reset Counter to 001
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- ============================================================
           PDF SIGNATORIES SECTION (hidden by default)
           ============================================================ -->
      <div id="signatoriesSection" style="display:none;">
        <div class="facility-mgmt-header">
          <div>
            <h2 class="facility-mgmt-title">PDF Signatories</h2>
            <p style="color:var(--gray-400); font-size:0.9rem; margin-top:2px;">Set the printed names for the Standard Facility Request PDF (Facility In-charge, Comptroller, General Admin Service Coordinator for Internal, and VP for Administration &amp; Finance for External)</p>
          </div>
          <button type="button" class="btn btn-outline btn-sm" onclick="switchToBookingsView()">
            &larr; Back to Bookings
          </button>
        </div>

        <div class="id-settings-grid">
          <!-- Card 1: Edit Signatories Form -->
          <div class="id-settings-card">
            <div class="id-settings-card-header">
              <h3>Signatory Names</h3>
              <p>Names entered below are automatically printed above their respective signature lines on the Request for the Use of Facilities PDF based on booking type (Internal vs. External).</p>
            </div>

            <form id="signatoriesForm" novalidate>
              <div class="form-grid" style="grid-template-columns: 1fr; gap:var(--space-md);">
                <div class="form-group">
                  <label for="sigFacilitiesInCharge">Noted by: Facility In-charge</label>
                  <input type="text" id="sigFacilitiesInCharge" maxlength="80" placeholder="e.g. ENGR. JUAN P. DELA CRUZ">
                  <small class="id-field-hint">Printed above the <strong>Facility In-charge</strong> (Noted by) line on both Internal &amp; External PDFs</small>
                </div>

                <div class="form-group">
                  <label for="sigComptroller">Verified by: Comptroller</label>
                  <input type="text" id="sigComptroller" maxlength="80" placeholder="e.g. MARIA C. SANTOS, CPA">
                  <small class="id-field-hint">Printed above the <strong>Comptroller</strong> (Verified by) line on both Internal &amp; External PDFs</small>
                </div>

                <div class="form-group">
                  <label for="sigGeneralAdmin">Approved by (Internal): General Admin Service Coordinator</label>
                  <input type="text" id="sigGeneralAdmin" maxlength="80" placeholder="e.g. PEDRO R. REYES, MBA">
                  <small class="id-field-hint">Printed above the <strong>General Admin Service Coordinator</strong> (Approved by) line on <strong>Internal</strong> booking PDFs</small>
                </div>

                <div class="form-group">
                  <label for="sigVpAdminFinance">Approved by (External): Vice President for Administration &amp; Finance</label>
                  <input type="text" id="sigVpAdminFinance" maxlength="80" placeholder="e.g. REV. FR. JOSE M. SANTOS, PhD">
                  <small class="id-field-hint">Printed above the <strong>Vice President for Administration &amp; Finance</strong> (Approved by) line on <strong>External</strong> booking PDFs</small>
                </div>

                <div class="form-group" style="padding-top:var(--space-sm); border-top:1px solid var(--gray-100);">
                  <label for="sigFicContactEmail">Facility-In-Charge Contact Email (Shown in All Emails)</label>
                  <input type="email" id="sigFicContactEmail" maxlength="120" value="rgantalao@sic.edu.ph" placeholder="rgantalao@sic.edu.ph">
                  <small class="id-field-hint">Displayed in every outgoing reservation email (Submitted, Approved, and Denied) for questions or clarifications, and used as the email <strong>Reply-To</strong> address.</small>
                </div>
              </div>

              <div class="id-reset-info-box" style="margin-top:var(--space-lg); margin-bottom:0;">
                <ul class="id-reset-list">
                  <li>Capitalization is kept exactly as typed (supports titles like <em>Engr.</em>, <em>Dr.</em>, <em>CPA</em>, <em>MBA</em>, or <em>ALL CAPS</em>).</li>
                  <li><strong>Requesting Personnel</strong> is automatically filled with the requester's submitted name.</li>
                  <li><strong>Dean / Principal / Office Head</strong> is automatically filled for Internal bookings from the selected Office/School in <strong>Manage Departments</strong> (blank for External bookings).</li>
                  <li><strong>Internal PDFs</strong> do not include the VP for Administration &amp; Finance; <strong>Approved by</strong> is on the <strong>General Admin Service Coordinator</strong>.</li>
                  <li><strong>External PDFs</strong> do not include the General Admin Service Coordinator; <strong>Approved by</strong> is on the <strong>Vice President for Administration &amp; Finance</strong>.</li>
                </ul>
              </div>

              <div class="form-actions" style="margin-top:var(--space-lg); display:flex; gap:10px; flex-wrap:wrap;">
                <button type="submit" class="btn btn-primary btn-sm" id="saveSignatoriesBtn">
                  Save Signatories
                </button>
                <button type="button" class="btn btn-outline btn-sm" id="revertSignatoriesBtn">
                  Revert Edits
                </button>
                <button type="button" class="btn btn-outline btn-sm" id="clearSignatoriesBtn">
                  Clear Fields
                </button>
              </div>
            </form>
          </div>

          <!-- Card 2: Live PDF Signature Section Previews (Internal & External) -->
          <div class="id-settings-card">
            <div class="id-settings-card-header">
              <h3>Live Standard PDF Signatory Previews</h3>
              <p>Separate live previews of the Section IV signature block for Internal and External Request Forms.</p>
            </div>

            <!-- Preview 1: Internal Booking PDF -->
            <div style="margin-bottom:var(--space-md);">
              <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:6px;">
                <span style="font-size:0.8rem; font-weight:700; color:var(--navy); text-transform:uppercase; letter-spacing:0.04em;">Internal Booking PDF Preview</span>
                <span class="role-badge role-badge-fic" style="font-size:0.65rem;">Approved by: General Admin Service Coordinator</span>
              </div>
              <div class="sig-pdf-preview-sheet" aria-label="Internal PDF signature block preview">
                <!-- Row 1: Requesting Personnel (Auto), Dean/Principal/Office Head (Auto Internal), Facility In-charge -->
                <div class="sig-preview-row" style="grid-template-columns: repeat(3, 1fr); gap: 10px;">
                  <div class="sig-preview-block">
                    <div class="sig-preview-line-wrap">
                      <div class="sig-preview-name" style="color:var(--info); font-size:0.74rem;">(Auto: Requester Name)</div>
                      <div class="sig-preview-line"></div>
                      <div class="sig-preview-role">Signature over Printed Name of Requesting Personnel</div>
                    </div>
                  </div>

                  <div class="sig-preview-block">
                    <div class="sig-preview-line-wrap">
                      <div class="sig-preview-name" style="color:var(--info); font-size:0.74rem;">(Auto: Office Head / Dean)</div>
                      <div class="sig-preview-line"></div>
                      <div class="sig-preview-role">Dean / Principal / Office Head</div>
                    </div>
                  </div>

                  <div class="sig-preview-block is-editable">
                    <span class="sig-preview-prefix">Noted by:</span>
                    <div class="sig-preview-line-wrap">
                      <div class="sig-preview-name" id="previewSigFacilitiesInCharge"></div>
                      <div class="sig-preview-line"></div>
                      <div class="sig-preview-role">Facility In-charge</div>
                    </div>
                  </div>
                </div>

                <!-- Row 2 (Internal): Comptroller (left), General Admin Service Coordinator (right, under Facility In-charge) -->
                <div class="sig-preview-row" style="grid-template-columns: repeat(3, 1fr); gap: 10px;">
                  <div class="sig-preview-block is-editable">
                    <span class="sig-preview-prefix">Verified by:</span>
                    <div class="sig-preview-line-wrap">
                      <div class="sig-preview-name" id="previewSigComptroller"></div>
                      <div class="sig-preview-line"></div>
                      <div class="sig-preview-role">Comptroller</div>
                    </div>
                  </div>

                  <div class="sig-preview-block" aria-hidden="true"></div>

                  <div class="sig-preview-block is-editable">
                    <span class="sig-preview-prefix">Approved by:</span>
                    <div class="sig-preview-line-wrap">
                      <div class="sig-preview-name" id="previewSigGeneralAdmin"></div>
                      <div class="sig-preview-line"></div>
                      <div class="sig-preview-role">General Admin Service Coordinator</div>
                    </div>
                  </div>
                </div>

                <div class="sig-preview-note">
                  Internal Users: Print 2 copies (Requesting Person, Facility In-Charge)
                </div>
              </div>
            </div>

            <!-- Preview 2: External Booking PDF -->
            <div>
              <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:6px;">
                <span style="font-size:0.8rem; font-weight:700; color:var(--navy); text-transform:uppercase; letter-spacing:0.04em;">External Booking PDF Preview</span>
                <span class="role-badge role-badge-admin" style="font-size:0.65rem;">Approved by: VP for Admin &amp; Finance</span>
              </div>
              <div class="sig-pdf-preview-sheet" aria-label="External PDF signature block preview">
                <!-- Row 1: Requesting Personnel (Auto), Dean/Principal/Office Head (Blank), Facility In-charge -->
                <div class="sig-preview-row" style="grid-template-columns: repeat(3, 1fr); gap: 10px;">
                  <div class="sig-preview-block">
                    <div class="sig-preview-line-wrap">
                      <div class="sig-preview-name" style="color:var(--info); font-size:0.74rem;">(Auto: Requester Name)</div>
                      <div class="sig-preview-line"></div>
                      <div class="sig-preview-role">Signature over Printed Name of Requesting Personnel</div>
                    </div>
                  </div>

                  <div class="sig-preview-block">
                    <div class="sig-preview-line-wrap">
                      <div class="sig-preview-name is-placeholder">(Blank line)</div>
                      <div class="sig-preview-line"></div>
                      <div class="sig-preview-role">Dean / Principal / Office Head</div>
                    </div>
                  </div>

                  <div class="sig-preview-block is-editable">
                    <span class="sig-preview-prefix">Noted by:</span>
                    <div class="sig-preview-line-wrap">
                      <div class="sig-preview-name" id="previewSigExtFacilitiesInCharge"></div>
                      <div class="sig-preview-line"></div>
                      <div class="sig-preview-role">Facility In-charge</div>
                    </div>
                  </div>
                </div>

                <!-- Row 2 (External): Comptroller (left), VP for Administration & Finance (right, under Facility In-charge) -->
                <div class="sig-preview-row" style="grid-template-columns: repeat(3, 1fr); gap: 10px;">
                  <div class="sig-preview-block is-editable">
                    <span class="sig-preview-prefix">Verified by:</span>
                    <div class="sig-preview-line-wrap">
                      <div class="sig-preview-name" id="previewSigExtComptroller"></div>
                      <div class="sig-preview-line"></div>
                      <div class="sig-preview-role">Comptroller</div>
                    </div>
                  </div>

                  <div class="sig-preview-block" aria-hidden="true"></div>

                  <div class="sig-preview-block is-editable">
                    <span class="sig-preview-prefix">Approved by:</span>
                    <div class="sig-preview-line-wrap">
                      <div class="sig-preview-name" id="previewSigVpAdminFinance"></div>
                      <div class="sig-preview-line"></div>
                      <div class="sig-preview-role">Vice President for Administration &amp; Finance</div>
                    </div>
                  </div>
                </div>

                <div class="sig-preview-note">
                  External Users: Print 4 copies &amp; attach original Letter of Intent
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- ============================================================
           MANAGE ACCOUNTS SECTION (True Admin Only — hidden by default)
           ============================================================ -->
      <div id="accountsSection" style="display:none;">
        <div class="facility-mgmt-header">
          <div>
            <h2 class="facility-mgmt-title">Manage Accounts</h2>
            <p style="color:var(--gray-400); font-size:0.9rem; margin-top:2px;">Create, edit, activate/deactivate, reset passwords, or remove Staff/Admin and Requester accounts</p>
          </div>
          <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
            <button type="button" class="btn btn-primary btn-sm" id="addAccountBtn">
              + Add Staff / Admin
            </button>
          </div>
        </div>

        <div class="filter-tabs" id="accountRoleTabs" style="margin-bottom:var(--space-lg);">
          <button type="button" class="filter-tab active" data-account-tab="staff" id="tabStaffAccounts">
            Staff &amp; Admin Accounts <span class="count" id="countStaffAccounts">0</span>
          </button>
          <button type="button" class="filter-tab" data-account-tab="requester" id="tabRequesterAccounts">
            Requester Accounts <span class="count" id="countRequesterAccounts">0</span>
          </button>
        </div>

        <div class="table-card" id="staffAccountsCard">
          <div class="table-responsive">
            <table class="bookings-table" id="accountsTable">
              <thead>
                <tr>
                  <th>Full Name / ID</th>
                  <th>Email Address</th>
                  <th>Position &amp; Contact</th>
                  <th>Role</th>
                  <th>Status</th>
                  <th>Last Login</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody id="accountsTableBody">
                <!-- Rows inserted dynamically -->
              </tbody>
            </table>
          </div>

          <div class="empty-state" id="accountsEmptyState" style="display:none;">
            <h3>No staff accounts found</h3>
            <p>Click "+ Add Staff / Admin" to create a new Administrator or Facility-In-Charge account.</p>
          </div>
        </div>

        <div class="table-card" id="requesterAccountsCard" style="display:none;">
          <div class="table-responsive">
            <table class="bookings-table" id="requesterAccountsTable">
              <thead>
                <tr>
                  <th>Full Name / ID</th>
                  <th>Email Address</th>
                  <th>Type &amp; Affiliation</th>
                  <th>Contact</th>
                  <th>Status</th>
                  <th>Last Login</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody id="requesterAccountsTableBody">
                <!-- Rows inserted dynamically -->
              </tbody>
            </table>
          </div>

          <div class="empty-state" id="requesterAccountsEmptyState" style="display:none;">
            <h3>No requester accounts found</h3>
            <p>Registered Internal and External requester accounts will appear here automatically.</p>
          </div>
        </div>
      </div>

      <!-- ============================================================
           ACTIVITY LOGS SECTION (True Admin Only — hidden by default)
           ============================================================ -->
      <div id="activityLogsSection" style="display:none;">
        <div class="facility-mgmt-header">
          <div>
            <h2 class="facility-mgmt-title">Staff Activity Logs</h2>
            <p style="color:var(--gray-400); font-size:0.9rem; margin-top:2px;">Tamper-proof audit trail of all Facility-In-Charge and Administrator actions by month</p>
          </div>
          <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
            <button type="button" class="btn btn-outline btn-sm" id="refreshLogsBtn">Refresh</button>
            <button type="button" class="btn btn-primary btn-sm" id="exportLogsExcelBtn">Export Month to Excel</button>
            <button type="button" class="btn btn-danger btn-sm" id="openDeleteLogsModalBtn">Delete Month Logs</button>
          </div>
        </div>

        <!-- Monthly Log Stats -->
        <div class="row g-3" style="margin-bottom:var(--space-lg);">
          <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card h-100">
              <div class="stat-icon total" aria-hidden="true">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
              </div>
              <div class="stat-info">
                <h3 id="logStatTotal">0</h3>
                <p>Total Actions (Month)</p>
              </div>
            </div>
          </div>
          <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card h-100">
              <div class="stat-icon approved" aria-hidden="true">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
              </div>
              <div class="stat-info">
                <h3 id="logStatApprovals">0</h3>
                <p>Bookings Approved</p>
              </div>
            </div>
          </div>
          <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card h-100">
              <div class="stat-icon rejected" aria-hidden="true">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
              </div>
              <div class="stat-info">
                <h3 id="logStatRejections">0</h3>
                <p>Bookings Denied</p>
              </div>
            </div>
          </div>
          <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card h-100">
              <div class="stat-icon pending" aria-hidden="true">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
              </div>
              <div class="stat-info">
                <h3 id="logStatTopActor" style="font-size:0.98rem; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">—</h3>
                <p>Most Active Account</p>
              </div>
            </div>
          </div>
        </div>

        <!-- Activity Log Filters -->
        <div class="booking-filters-card" style="margin-bottom:var(--space-lg);">
          <div class="booking-filters-grid booking-filters-grid-4">
            <div class="booking-filter-group">
              <label for="logMonthFilter">Month</label>
              <input type="month" id="logMonthFilter">
            </div>
            <div class="booking-filter-group">
              <label for="logAccountFilter">Account</label>
              <select id="logAccountFilter">
                <option value="all">All Accounts</option>
              </select>
            </div>
            <div class="booking-filter-group">
              <label for="logCategoryFilter">Category</label>
              <select id="logCategoryFilter">
                <option value="all">All Categories</option>
                <option value="Booking">Booking Actions</option>
                <option value="Facility">Facilities</option>
                <option value="Classroom">Classrooms</option>
                <option value="Vehicle">Vehicles</option>
                <option value="Driver">Drivers</option>
                <option value="Department">Departments</option>
                <option value="Settings">Settings</option>
                <option value="Account">Accounts</option>
                <option value="Auth">Sign In / Out</option>
                <option value="Data">Backup &amp; Cleanup</option>
              </select>
            </div>
            <div class="booking-filter-group">
              <label for="logSearchInput">Search Target / Details</label>
              <input type="text" id="logSearchInput" placeholder="e.g. SIC-2026-001 or driver name">
            </div>
          </div>
        </div>

        <div class="table-card">
          <div class="table-responsive">
            <table class="bookings-table" id="activityLogsTable">
              <thead>
                <tr>
                  <th>Date &amp; Time</th>
                  <th>Staff Account</th>
                  <th>Category</th>
                  <th>Action</th>
                  <th>Target</th>
                  <th>Details</th>
                </tr>
              </thead>
              <tbody id="activityLogsTableBody">
                <!-- Rows inserted dynamically -->
              </tbody>
            </table>
          </div>

          <div class="empty-state" id="activityLogsEmptyState" style="display:none;">
            <h3>No activity logs for this month</h3>
            <p>Actions performed by Facility-In-Charge and Admin accounts will appear here automatically.</p>
          </div>

          <!-- Pagination (10 activity logs per page) -->
          <div class="table-pagination" id="activityLogsPagination" style="display:none;" role="navigation" aria-label="Activity logs pagination"></div>
        </div>
      </div>

      <!-- ============================================================
           BACKUP & CLEANUP SECTION (True Admin Only — hidden by default)
           ============================================================ -->
      <div id="dataManagementSection" style="display:none;">
        <div class="dm-page-header">
          <div class="dm-page-title-group">
            <span class="dm-eyebrow">Administration &bull; Data Governance</span>
            <h2 class="facility-mgmt-title">Backup, Restore &amp; Mass Cleanup</h2>
            <p class="dm-page-subtitle">Manage public booking scheduling policies, export or restore reservation backups, and perform yearly archiving and denied-booking cleanup.</p>
          </div>
        </div>

        <!-- Group 1: Scheduling & Booking Policy Controls -->
        <div class="dm-section-block">
          <div class="dm-section-heading">
            <span class="dm-section-num">01</span>
            <div>
              <h3>Scheduling &amp; Booking Policy Controls</h3>
              <p>Independently manage working hours, 3-day advance notice, and backdate booking rules for public reservations.</p>
            </div>
          </div>

          <section class="dm-card dm-card-full" id="bookingPolicyCard" aria-labelledby="dmTitleBookingPolicy">
            <div class="dm-card-head">
              <div class="dm-card-title-row">
                <div class="dm-card-icon dm-icon-amber" aria-hidden="true">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                </div>
                <div class="dm-card-title-wrap">
                  <div class="dm-title-badge-flex">
                    <h4 id="dmTitleBookingPolicy">Booking Policy Controls</h4>
                    <span class="status-badge pending" id="bookingPolicySummaryBadge" aria-live="polite"><span class="status-dot"></span> Loading&hellip;</span>
                  </div>
                  <p>Applied immediately to the public booking form, availability calendars, and server validation. Staff Special Bookings always bypass these rules.</p>
                </div>
              </div>
            </div>

            <div class="dm-card-body">
              <div class="dm-policy-list">
                <!-- Rule 1: Working Hours Rule -->
                <div class="dm-policy-row" data-policy-row="enforceWorkingHours">
                  <div class="dm-policy-info">
                    <div class="dm-policy-heading">
                      <h5 id="policyWorkingHoursLabel">Working Hours Rule (8:00 AM &ndash; 5:00 PM PHT)</h5>
                      <span class="status-badge approved" id="workingHoursStatusBadge" aria-live="polite"><span class="status-dot"></span> Enforced</span>
                    </div>
                    <p id="workingHoursDescText">Active: Public submissions are restricted to 8:00 AM &ndash; 5:00 PM (Asia/Manila). Turn OFF to allow 24/7 booking.</p>
                  </div>
                  <div class="dm-policy-control">
                    <button type="button" class="dm-switch" id="toggleWorkingHoursRule" role="switch" aria-checked="true" aria-labelledby="policyWorkingHoursLabel" data-policy-key="enforceWorkingHours">
                      <span class="dm-switch-track" aria-hidden="true"><span class="dm-switch-thumb"></span></span>
                      <span class="dm-switch-label">ON</span>
                    </button>
                  </div>
                </div>

                <!-- Rule 2: 3-Day Advance Notice Rule -->
                <div class="dm-policy-row" data-policy-row="enforceAdvanceNotice">
                  <div class="dm-policy-info">
                    <div class="dm-policy-heading">
                      <h5 id="policyAdvanceNoticeLabel">3-Day Advance Notice Rule</h5>
                      <span class="status-badge approved" id="advanceNoticeStatusBadge" aria-live="polite"><span class="status-dot"></span> Enforced</span>
                    </div>
                    <p id="advanceNoticeDescText">Active: Public reservations must be scheduled at least 3 days in advance. Turn OFF to allow same-day or short-notice dates.</p>
                  </div>
                  <div class="dm-policy-control">
                    <button type="button" class="dm-switch" id="toggleAdvanceNoticeRule" role="switch" aria-checked="true" aria-labelledby="policyAdvanceNoticeLabel" data-policy-key="enforceAdvanceNotice">
                      <span class="dm-switch-track" aria-hidden="true"><span class="dm-switch-thumb"></span></span>
                      <span class="dm-switch-label">ON</span>
                    </button>
                  </div>
                </div>

                <!-- Rule 3: Backdate Booking -->
                <div class="dm-policy-row" data-policy-row="allowBackdateBooking">
                  <div class="dm-policy-info">
                    <div class="dm-policy-heading">
                      <h5 id="policyBackdateLabel">Backdate Booking (Past Dates)</h5>
                      <span class="status-badge approved" id="backdateBookingStatusBadge" aria-live="polite"><span class="status-dot"></span> Blocked</span>
                    </div>
                    <p id="backdateBookingDescText">Protected: Past dates before today cannot be selected on public booking forms or calendars. Turn ON only when allowing past-dated entries.</p>
                  </div>
                  <div class="dm-policy-control">
                    <button type="button" class="dm-switch dm-switch-caution" id="toggleBackdateBooking" role="switch" aria-checked="false" aria-labelledby="policyBackdateLabel" data-policy-key="allowBackdateBooking">
                      <span class="dm-switch-track" aria-hidden="true"><span class="dm-switch-thumb"></span></span>
                      <span class="dm-switch-label">OFF</span>
                    </button>
                  </div>
                </div>
              </div>
            </div>

            <div class="dm-card-footer">
              <span class="dm-footer-hint">Changes save immediately and apply across all active clients</span>
              <span class="dm-footer-hint">Internal <code>@sic.edu.ph</code> / <code>@gmail.com</code> email validation remains always enforced</span>
            </div>
          </section>
        </div>

        <!-- Group 2: Database Backup & Recovery -->
        <div class="dm-section-block">
          <div class="dm-section-heading">
            <span class="dm-section-num">02</span>
            <div>
              <h3>Database Backup &amp; Recovery</h3>
              <p>Configure automatic full-system backups (all tables and uploaded files), restore verified snapshots, or export period booking reports.</p>
            </div>
          </div>

          <!-- Card A: Full-System & Automatic Backup -->
          <section class="dm-card dm-card-full" aria-labelledby="dmTitleSystemBackup">
            <div class="dm-card-head dm-card-head-split">
              <div class="dm-card-title-row">
                <div class="dm-card-icon dm-icon-blue" aria-hidden="true">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>
                </div>
                <div class="dm-card-title-wrap">
                  <div class="dm-title-badge-flex">
                    <h4 id="dmTitleSystemBackup">Full-System &amp; Automatic Backup</h4>
                    <span class="status-badge pending" id="sysBackupStatusBadge" aria-live="polite"><span class="status-dot"></span> Loading&hellip;</span>
                  </div>
                  <p>Backs up <strong>all 14 tables</strong> (accounts, requester profiles, facilities, classrooms, vehicles, drivers, departments, equipment, bookings, settings, activity logs) plus <strong>uploaded facility photos, receipts, and letters of intent</strong> into private <code>.zip</code> archives.</p>
                </div>
              </div>
              <div class="dm-card-head-actions">
                <button type="button" class="btn btn-primary btn-sm" id="runSystemBackupNowBtn">
                  Run Full Backup Now
                </button>
              </div>
            </div>

            <div class="dm-card-body">
              <div class="dm-backup-schedule-grid">
                <div class="form-group">
                  <label for="sysBackupEnabledSelect">Automatic Backup</label>
                  <select id="sysBackupEnabledSelect">
                    <option value="1">Enabled</option>
                    <option value="0">Paused</option>
                  </select>
                </div>

                <div class="form-group">
                  <label for="sysBackupFrequencySelect">Frequency</label>
                  <select id="sysBackupFrequencySelect">
                    <option value="daily">Daily</option>
                    <option value="weekly">Weekly (Sundays)</option>
                  </select>
                </div>

                <div class="form-group">
                  <label for="sysBackupHourSelect">Run Time (PHT)</label>
                  <select id="sysBackupHourSelect">
                    @for ($hour = 0; $hour < 24; $hour++)
                      <option value="{{ $hour }}" {{ $hour === 2 ? 'selected' : '' }}>{{ $hour === 0 ? '12:00 AM' : ($hour < 12 ? $hour . ':00 AM' : ($hour === 12 ? '12:00 PM' : ($hour - 12) . ':00 PM')) }}</option>
                    @endfor
                  </select>
                </div>

                <div class="form-group">
                  <label for="sysBackupRetentionInput">Keep Auto Backups</label>
                  <input type="number" id="sysBackupRetentionInput" min="1" max="90" step="1" value="14">
                </div>

                <div class="dm-backup-schedule-actions">
                  <button type="button" class="btn btn-outline btn-sm" id="saveSystemBackupSettingsBtn">
                    Save Schedule
                  </button>
                </div>
              </div>

              <div class="dm-callout dm-callout-neutral" id="sysBackupMetaStrip" aria-live="polite">
                Loading full-system backup status&hellip;
              </div>

              <div class="dm-preview-table-wrap">
                <div class="dm-preview-table-header dm-preview-table-header-flex">
                  <span>Saved Full-System Backups (Private Server Storage)</span>
                  <span class="dm-code-pill" id="sysBackupCountBadge" aria-live="polite">0 archives</span>
                </div>
                <div class="table-responsive" style="max-height:280px; overflow-y:auto;">
                  <table class="bookings-table" style="margin-bottom:0;">
                    <thead>
                      <tr>
                        <th>Backup File &amp; Created</th>
                        <th>Type</th>
                        <th>Contents</th>
                        <th>Size</th>
                        <th>Actions</th>
                      </tr>
                    </thead>
                    <tbody id="systemBackupsTableBody"></tbody>
                  </table>
                </div>
              </div>
            </div>

            <div class="dm-card-footer">
              <span class="dm-footer-hint">Automatic backups run via Laravel Scheduler (<code>php artisan schedule:run</code>) and dashboard overdue fallback. <code>Manual</code> and <code>Pre-Restore</code> snapshots are never auto-pruned.</span>
            </div>
          </section>

          <div class="dm-grid">
            <!-- Card B: Restore from Backup File (.zip or Legacy .json) -->
            <section class="dm-card" aria-labelledby="dmTitleRestoreBackup">
              <div class="dm-card-head">
                <div class="dm-card-title-row">
                  <div class="dm-card-icon dm-icon-navy" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                  </div>
                  <div class="dm-card-title-wrap">
                    <h4 id="dmTitleRestoreBackup">Restore from Backup File (<code>.zip</code> or Legacy <code>.json</code>)</h4>
                    <p>Upload a full-system <code>.zip</code> snapshot to restore all tables &amp; files, or a legacy <code>SIC_Bookings_Backup_*.json</code> file to merge deleted booking records.</p>
                  </div>
                </div>
              </div>

              <div class="dm-card-body">
                <div class="form-group" style="margin-bottom:0;">
                  <label for="restoreJsonFileInput">Backup Archive File (<code>.zip</code> or legacy <code>.json</code>, <span id="restoreMaxUploadHint">max 50 MB</span>)</label>
                  <label for="restoreJsonFileInput" class="dm-file-dropzone" id="restoreJsonDropzone">
                    <input type="file" id="restoreJsonFileInput" accept=".zip,.json,application/zip,application/json" class="dm-file-input">
                    <div class="dm-file-dropzone-content">
                      <span class="dm-file-btn-badge">Choose .zip / .json File</span>
                      <span class="dm-file-name-label" id="restoreJsonFileNameLabel">No backup file selected</span>
                    </div>
                  </label>
                </div>

                <div class="dm-callout dm-callout-neutral" id="restorePreviewBox" style="display:none;" aria-live="polite"></div>
              </div>

              <div class="dm-card-footer">
                <span class="dm-footer-hint">Requires admin password confirmation</span>
                <button type="button" class="btn btn-primary btn-sm" id="confirmRestoreJsonBtn" disabled>
                  Restore Bookings
                </button>
              </div>
            </section>

            <!-- Card C: Export Bookings Report (Month or Year) -->
            <section class="dm-card" aria-labelledby="dmTitleExportBackup">
              <div class="dm-card-head">
                <div class="dm-card-title-row">
                  <div class="dm-card-icon dm-icon-green" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                  </div>
                  <div class="dm-card-title-wrap">
                    <h4 id="dmTitleExportBackup">Export Bookings Report (Month or Year)</h4>
                    <p>Download a multi-sheet Excel (<code>.xlsx</code>) report or a portable JSON (<code>.json</code>) archive for any period.</p>
                  </div>
                </div>
              </div>

              <div class="dm-card-body">
                <div class="dm-form-row">
                  <div class="form-group">
                    <label for="backupScopeType">Backup Period Type</label>
                    <select id="backupScopeType">
                      <option value="month">Specific Month</option>
                      <option value="year">Specific Year</option>
                    </select>
                  </div>

                  <div class="form-group" id="backupMonthGroup">
                    <label for="backupMonthInput">Select Month</label>
                    <input type="month" id="backupMonthInput">
                  </div>

                  <div class="form-group" id="backupYearGroup" style="display:none;">
                    <label for="backupYearSelect">Select Year</label>
                    <select id="backupYearSelect"></select>
                  </div>
                </div>

                <div class="dm-callout dm-callout-neutral" aria-live="polite">
                  <div id="backupPreviewText" class="dm-summary-text">Loading booking summary&hellip;</div>
                </div>
              </div>

              <div class="dm-card-footer">
                <span class="dm-footer-hint">Includes facilities &amp; vehicles</span>
                <div class="dm-btn-group">
                  <button type="button" class="btn btn-outline btn-sm" id="downloadBackupJsonBtn">
                    Download JSON (.json)
                  </button>
                  <button type="button" class="btn btn-primary btn-sm" id="downloadBackupExcelBtn">
                    Download Excel (.xlsx)
                  </button>
                </div>
              </div>
            </section>
          </div>
        </div>

        <!-- Group 3: Yearly Archiving & Denied Retention -->
        <div class="dm-section-block" style="margin-bottom:var(--space-xl);">
          <div class="dm-section-heading">
            <span class="dm-section-num">03</span>
            <div>
              <h3>Yearly Archiving &amp; Restore</h3>
              <p>Archive past-year reservations into the read-only <strong>Archived</strong> tab without permanently deleting records. Only <strong>Denied</strong> bookings can ever be deleted.</p>
            </div>
          </div>

          <section class="dm-card" aria-labelledby="dmTitleArchiveYear">
            <div class="dm-card-head">
              <div class="dm-card-title-row">
                <div class="dm-card-icon" aria-hidden="true">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="21 8 21 21 3 21 3 8"/><rect x="1" y="3" width="22" height="5"/><line x1="10" y1="12" x2="14" y2="12"/></svg>
                </div>
                <div class="dm-card-title-wrap">
                  <div class="dm-title-badge-flex">
                    <h4 id="dmTitleArchiveYear">Archive Bookings by Year (Past Years Only)</h4>
                    <span class="status-badge pending" id="archiveYearCountBadge" aria-live="polite">0 matching booking(s)</span>
                  </div>
                  <p>Moves all active bookings from a completed past year to the <strong>Archived</strong> tab. Archived records remain viewable and can be restored anytime.</p>
                </div>
              </div>
            </div>

            <div class="dm-card-body">
              <div class="dm-danger-controls-grid">
                <div class="form-group">
                  <label for="archiveYearSelect">Target Past Year <span class="required">*</span></label>
                  <select id="archiveYearSelect"></select>
                </div>
                <div class="form-group">
                  <label for="archiveYearConfirmInput">
                    Type <code class="dm-confirm-phrase" id="archiveYearExpectedPhrase">ARCHIVE 2025</code> to unlock:
                  </label>
                  <input type="text" id="archiveYearConfirmInput" class="input-uppercase" placeholder="Type confirmation phrase here…" autocomplete="off" spellcheck="false">
                </div>
                <div class="form-group">
                  <label for="restoreArchiveYearSelect">Restore Archived Year</label>
                  <div style="display:flex; gap:8px; align-items:center;">
                    <select id="restoreArchiveYearSelect" style="flex:1;"></select>
                    <button type="button" class="btn btn-outline btn-sm" id="executeRestoreYearBtn">Restore Year</button>
                  </div>
                </div>
              </div>

              <!-- Preview Table of Matching Bookings to Archive -->
              <div class="dm-preview-table-wrap">
                <div class="dm-preview-table-header">
                  <span>Active Reservations in Selected Past Year (Up to 15 shown)</span>
                </div>
                <div class="table-responsive" style="max-height:220px; overflow-y:auto;">
                  <table class="bookings-table" style="margin-bottom:0;">
                    <thead>
                      <tr>
                        <th>Reference ID</th>
                        <th>Requester</th>
                        <th>Facility / Vehicle</th>
                        <th>Reservation Date</th>
                        <th>Status</th>
                      </tr>
                    </thead>
                    <tbody id="archiveYearPreviewBody"></tbody>
                  </table>
                </div>
              </div>

              <div id="archiveYearProgressWrap" class="dm-progress-box" style="display:none;" aria-live="polite">
                <small id="archiveYearProgressText" style="color:var(--navy); font-weight:600;">Archiving bookings&hellip;</small>
                <div class="progress-track">
                  <div class="progress-fill" id="archiveYearProgressBar"></div>
                </div>
              </div>
            </div>

            <div class="dm-card-footer">
              <button type="button" class="btn btn-outline btn-sm" id="archiveYearBackupFirstBtn">
                Download Backup First (Excel + JSON)
              </button>
              <button type="button" class="btn btn-primary btn-sm" id="executeArchiveYearBtn">
                Archive Selected Year
              </button>
            </div>
          </section>
        </div>

        <!-- Group 4: Denied Requests 30-Day Auto-Deletion Retention -->
        <div class="dm-section-block" style="margin-bottom:0;">
          <div class="dm-section-heading">
            <span class="dm-section-num dm-num-danger">04</span>
            <div>
              <h3 style="color:var(--danger);">Denied Requests Retention (30-Day Auto-Delete)</h3>
              <p>Denied reservations are automatically deleted <strong>30 days after denial</strong>. Approved and pending records are never deleted.</p>
            </div>
          </div>

          <section class="dm-card dm-danger-card" aria-labelledby="dmTitleDeniedRetention">
            <div class="dm-card-head">
              <div class="dm-card-title-row">
                <div class="dm-card-icon dm-icon-danger" aria-hidden="true">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                </div>
                <div class="dm-card-title-wrap">
                  <div class="dm-title-badge-flex">
                    <h4 id="dmTitleDeniedRetention" style="color:var(--danger);">Denied Bookings Scheduled for Auto-Deletion</h4>
                    <span class="status-badge rejected" id="deniedRetentionBadge" aria-live="polite">0 denied booking(s)</span>
                  </div>
                  <p>Runs automatically once per day when any staff member opens the portal. Administrators can also delete individual Denied bookings from the Reservations table.</p>
                </div>
              </div>
            </div>

            <div class="dm-card-body">
              <div class="dm-preview-table-wrap">
                <div class="dm-preview-table-header">
                  <span>Denied Reservations Countdown</span>
                </div>
                <div class="table-responsive" style="max-height:220px; overflow-y:auto;">
                  <table class="bookings-table" style="margin-bottom:0;">
                    <thead>
                      <tr>
                        <th>Reference ID</th>
                        <th>Requester</th>
                        <th>Facility / Vehicle</th>
                        <th>Denied Date</th>
                        <th>Auto-Delete In</th>
                      </tr>
                    </thead>
                    <tbody id="deniedRetentionBody"></tbody>
                  </table>
                </div>
              </div>
            </div>

            <div class="dm-card-footer dm-danger-footer">
              <button type="button" class="btn btn-danger btn-sm" id="runDeniedPurgeNowBtn">
                Purge Expired Denied Requests Now
              </button>
            </div>
          </section>
        </div>
      </div>

    </main>
  </div>

  <!-- ============================================================
       SPECIAL BOOKING MODAL
       ============================================================ -->
  <div class="modal-overlay" id="specialBookingModal">
    <div class="modal" style="max-width:680px; text-align:left; max-height:90vh; overflow-y:auto;">
      <h2>Special Booking</h2>
      <p style="color:var(--gray-400); font-size:0.9rem; margin-bottom:var(--space-md);">Bypass workhours and 3-day notice rules.</p>
      
      <form id="specialBookingForm" novalidate>
        <div class="form-grid">
          <!-- I & II.1 Name of Requesting Personnel -->
          <div class="form-group full-width">
            <label class="form-section-title">Name of Requesting Personnel</label>
            <div class="name-grid">
              <div class="form-group">
                <label for="sbFirstName">First Name <span class="required">*</span></label>
                <input type="text" id="sbFirstName" name="firstName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. JUAN" required>
              </div>
              <div class="form-group">
                <label for="sbLastName">Last Name <span class="required">*</span></label>
                <input type="text" id="sbLastName" name="lastName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. DELA CRUZ" required>
              </div>
              <div class="form-group">
                <label for="sbMiddleInitial">Middle Initial</label>
                <input type="text" id="sbMiddleInitial" name="middleInitial" class="input-uppercase" autocapitalize="characters" placeholder="Optional (defaults to N/A)" maxlength="5">
              </div>
            </div>
          </div>

          <!-- II.2 Department -->
          <div class="form-group">
            <label for="sbDepartment">Department <span class="required">*</span></label>
            <select id="sbDepartment" name="department" required>
              <option value="">Select Department</option>
              <option value="College">College</option>
              <option value="IBED">IBED</option>
              <option value="Non-teaching Personnel">Non-teaching Personnel</option>
              <option value="Administration">Administration</option>
            </select>
          </div>

          <!-- Conditional Office / School -->
          <div class="form-group" id="sbCollegeSchoolGroup" style="display: none;">
            <label for="sbCollegeSchool">Office / School <span class="required">*</span></label>
            <select id="sbCollegeSchool" name="collegeSchool">
              <option value="">Select Office / School</option>
            </select>
          </div>

          <!-- II.3 Position / Designation -->
          <div class="form-group">
            <label for="sbPosition">Position / Designation <span class="required">*</span></label>
            <input type="text" id="sbPosition" name="position" class="input-uppercase" autocapitalize="characters" placeholder="e.g. Faculty / Dean / Office Staff" required>
          </div>

          <!-- II.4 Contact Number -->
          <div class="form-group">
            <label for="sbContact">Contact Number <span class="required">*</span></label>
            <input type="tel" id="sbContact" name="contactNumber" inputmode="numeric" pattern="09\d{9}" maxlength="11" placeholder="e.g. 09171234567" required>
          </div>

          <!-- II.5 Email Address -->
          <div class="form-group">
            <label for="sbEmail">Email Address <span class="required">*</span></label>
            <input type="email" id="sbEmail" name="email" placeholder="e.g. jdelacruz@sic.edu.ph or @gmail.com" required>
          </div>

          <!-- II.6 Office / Organization Address (Auto-filled for Internal) -->
          <div class="form-group">
            <label for="sbAddress">Office / Organization Address</label>
            <input type="text" id="sbAddress" name="address" value="San Isidro College Impalambong Malaybalay City Bukidnon" readonly style="background:var(--off-white); color:var(--gray-500); cursor:not-allowed;">
          </div>

          <!-- III.1 & III.2 Facility / Vehicle Requested -->
          <div class="form-group">
            <label for="sbFacility">Facility / Vehicle Requested <span class="required">*</span></label>
            <select id="sbFacility" name="facility" required>
              <option value="">Select Facility or Vehicle</option>
              <option value="Vehicle">Vehicle</option>
            </select>
          </div>

          <!-- Conditional Classroom Selection -->
          <div class="form-group" id="sbClassroomGroup" style="display:none;">
            <label for="sbClassroom">Select Classroom <span class="required">*</span></label>
            <select id="sbClassroom" name="classroom">
              <option value="">Select Classroom</option>
            </select>
          </div>

          <!-- Vehicle (shown only when "Vehicle" is chosen in Facility dropdown) -->
          <div class="form-group full-width vehicle-field" id="sbVehicleGroup" style="display:none;">
            <label>Vehicle Requested <span class="required">*</span></label>
            <p class="form-subtitle" style="margin-bottom:var(--space-sm);">Select one or more vehicles.</p>
            <div class="equipment-grid" id="sbVehicleOptions">
              <!-- Vehicles are loaded dynamically -->
            </div>
          </div>
          
          <!-- Vehicle Destination -->
          <div class="form-group full-width vehicle-field" id="sbDestinationGroup" style="display:none;">
            <label for="sbDestination">Destination <span class="required">*</span></label>
            <input type="text" id="sbDestination" name="destination" placeholder="e.g. Cagayan de Oro City">
          </div>

          <!-- III.3 Purpose and Schedule -->
          <div class="form-group full-width">
            <label for="sbPurpose">Purpose of Activity <span class="required">*</span></label>
            <textarea id="sbPurpose" name="purpose" placeholder="Describe the purpose of activity..." required></textarea>
          </div>

          <!-- Start Date -->
          <div class="form-group">
            <label for="sbStartDate">Start Date <span class="required">*</span></label>
            <input type="date" id="sbStartDate" required>
          </div>

          <!-- End Date -->
          <div class="form-group">
            <label for="sbEndDate">End Date <span class="required">*</span></label>
            <input type="date" id="sbEndDate" required>
          </div>

          <!-- Start Time -->
          <div class="form-group">
            <label for="sbStartTime">Start Time <span class="required">*</span></label>
            <input type="time" id="sbStartTime" required>
          </div>

          <!-- End Time -->
          <div class="form-group">
            <label for="sbEndTime">End Time <span class="required">*</span></label>
            <input type="time" id="sbEndTime" required>
          </div>

          <!-- Number of Participants -->
          <div class="form-group">
            <label for="sbNumPersons">Number of Participants <span class="required">*</span></label>
            <input type="text" id="sbNumPersons" name="numPersons" class="digits-only" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="off" placeholder="e.g. 50" required>
          </div>
          
          <!-- Equipment -->
          <div class="form-group full-width">
            <label>Equipment Needed (optional)</label>
            <div class="equipment-grid" id="sbEquipmentOptions">
              <!-- Equipments are loaded dynamically -->
            </div>
          </div>

          <!-- Other Considerations -->
          <div class="form-group full-width">
            <label for="sbConsiderations">Other Considerations</label>
            <textarea id="sbConsiderations" name="considerations" placeholder="Any other details or requests..."></textarea>
          </div>
        </div>

        <div class="form-actions" style="margin-top:var(--space-lg); display:flex; gap:12px; align-items:center;">
          <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('specialBookingModal').classList.remove('visible')">Cancel</button>
          <button type="submit" class="btn btn-primary btn-sm" id="sbSubmitBtn">Submit Special Booking</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ============================================================
       BOOKING DETAILS MODAL
       ============================================================ -->
  <div class="modal-overlay" id="detailsModal">
    <div class="modal" style="max-width:580px; max-height:90vh; overflow-y:auto;">
      <h2>Reservation Details</h2>
      <div class="modal-details" id="detailsContent"></div>
      <div style="margin-top:var(--space-lg); display:flex; gap:var(--space-sm); justify-content:center; flex-wrap:wrap;">
        <button class="btn btn-success btn-sm" id="modalApproveBtn" style="display:none;">Approve</button>
        <button class="btn btn-danger btn-sm" id="modalRejectBtn" style="display:none;">Deny</button>
        <button class="btn btn-outline btn-sm" onclick="closeDetailsModal()">Close</button>
        <button class="btn btn-danger btn-sm" id="modalDeleteBookingBtn" style="opacity:0.8;">Delete</button>
      </div>
    </div>
  </div>

  <!-- ============================================================
       DENY RESERVATION REASON MODAL (Facility-In-Charge)
       ============================================================ -->
  <div class="modal-overlay" id="denyBookingModal" role="dialog" aria-modal="true" aria-labelledby="denyBookingModalTitle">
    <div class="modal" style="max-width:540px; text-align:left; max-height:90vh; overflow-y:auto;">
      <h2 id="denyBookingModalTitle" style="color:var(--danger); text-align:left;">Deny Reservation</h2>
      <p style="text-align:left; margin-bottom:var(--space-md);">Provide a clear reason for denying this reservation. This reason will be included in the email notification sent to the requester.</p>

      <div id="denyBookingSummary" class="modal-details" style="margin-bottom:var(--space-md);"></div>

      <div class="form-group" style="margin-bottom:var(--space-sm);">
        <label style="display:block; font-size:0.78rem; font-weight:600; color:var(--gray-400); text-transform:uppercase; letter-spacing:0.04em; margin-bottom:6px;">Quick-Fill Common Reasons</label>
        <div class="deny-reason-chips" id="denyReasonChips">
          <button type="button" class="deny-reason-chip" data-reason="Schedule conflict with an existing approved reservation.">Schedule conflict</button>
          <button type="button" class="deny-reason-chip" data-reason="The requested facility is scheduled for maintenance or an institutional event.">Facility maintenance / institutional event</button>
          <button type="button" class="deny-reason-chip" data-reason="Incomplete or unverified payment receipt or Letter of Intent.">Unverified receipt / LOI</button>
          <button type="button" class="deny-reason-chip" data-reason="The requested vehicle or an assigned driver is unavailable for the selected schedule.">Vehicle / driver unavailable</button>
        </div>
      </div>

      <div class="form-group" style="margin-bottom:var(--space-md);">
        <label for="denyReasonInput" style="display:block; font-weight:600; font-size:0.86rem; color:var(--navy); margin-bottom:6px;">Reason for Denial <span class="required">*</span></label>
        <textarea id="denyReasonInput" rows="4" maxlength="600" placeholder="Type the reason for denying this reservation..." style="width:100%; padding:10px 12px; border:1.5px solid var(--gray-200); border-radius:var(--radius-sm); font-size:0.9rem; color:var(--navy); resize:vertical;"></textarea>
        <div style="display:flex; justify-content:space-between; align-items:center; margin-top:4px;">
          <span id="denyReasonError" style="display:none; color:var(--danger); font-size:0.8rem; font-weight:600;">Please enter a reason for denying this reservation.</span>
          <small style="color:var(--gray-400); font-size:0.76rem; margin-left:auto;">Max 600 characters</small>
        </div>
      </div>

      <div style="display:flex; gap:var(--space-sm); justify-content:flex-end; flex-wrap:wrap; padding-top:var(--space-sm); border-top:1px solid var(--gray-100);">
        <button type="button" class="btn btn-outline btn-sm" id="cancelDenyBookingBtn">Cancel</button>
        <button type="button" class="btn btn-danger btn-sm" id="confirmDenyBookingBtn">Confirm Denial</button>
      </div>
    </div>
  </div>

  <!-- ============================================================
       SCHEDULE CONFLICT WARNING MODAL (Facility-In-Charge)
       ============================================================ -->
  <div class="modal-overlay" id="approveConflictModal" role="alertdialog" aria-modal="true" aria-labelledby="approveConflictModalTitle" aria-describedby="approveConflictMessage">
    <div class="modal conflict-modal" style="max-width:580px; text-align:left; max-height:90vh; overflow-y:auto;">
      <div class="conflict-warning-banner">
        <div class="conflict-warning-icon" aria-hidden="true">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        </div>
        <div>
          <h2 id="approveConflictModalTitle">Schedule Conflict Detected</h2>
          <p id="approveConflictMessage">This reservation overlaps in date and time with an existing approved booking. Approval is blocked to prevent double-booking.</p>
        </div>
      </div>

      <div class="conflict-section-title" id="approveConflictTargetTitle">Requested Reservation</div>
      <div id="approveConflictTarget" class="modal-details" style="margin-bottom:var(--space-md);"></div>

      <div class="conflict-section-title" id="approveConflictListTitle">Conflicting Approved Reservation(s)</div>
      <div id="approveConflictList" class="conflict-cards-list"></div>

      <div class="conflict-modal-footer">
        <button type="button" class="btn btn-outline btn-sm" id="cancelApproveConflictBtn">Cancel</button>
        <button type="button" class="btn btn-danger btn-sm" id="denyFromConflictBtn">Deny This Request</button>
      </div>
    </div>
  </div>

  <!-- ============================================================
       FACILITY ADD/EDIT MODAL
       ============================================================ -->
  <div class="modal-overlay" id="facilityModal">
    <div class="modal" style="max-width:600px; text-align:left; max-height:90vh; overflow-y:auto;">
      <h2 id="facilityModalTitle">Add Facility</h2>
      <form id="facilityForm" novalidate>
        <div class="form-grid" style="gap:var(--space-md);">
          <div class="form-group">
            <label for="facName">Facility Name <span class="required">*</span></label>
            <input type="text" id="facName" placeholder="e.g. Gymnasium" required>
          </div>
          <div class="form-group">
            <label for="facDescription">Description <span class="required">*</span></label>
            <textarea id="facDescription" placeholder="Brief description of the facility..." rows="3" required></textarea>
          </div>
          <div class="form-group">
            <label for="facCapacity">Capacity <span class="required">*</span></label>
            <input type="text" id="facCapacity" placeholder="e.g. 500 seats" required>
          </div>
          <div class="form-group">
            <label for="facStatus">Status <span class="required">*</span></label>
            <select id="facStatus" required>
              <option value="Active">Active</option>
              <option value="Inactive">Inactive</option>
            </select>
          </div>
          <div class="form-group full-width">
            <label for="facVisibility">Show in Booking Form <span class="required">*</span></label>
            <select id="facVisibility" required>
              <option value="both">Both (Internal &amp; External Forms)</option>
              <option value="internal">Internal Booking Form Only</option>
              <option value="external">External Booking Form Only</option>
            </select>
          </div>

          <!-- Amenities Tag Input -->
          <div class="form-group full-width">
            <label for="amenityInput">Amenities &amp; Features <span class="required">*</span></label>
            <p style="font-size:0.78rem; color:var(--gray-300); margin-bottom:var(--space-xs);">Type at least one amenity and press Enter to add (e.g. Aircon, TV, Projector)</p>
            <div class="amenities-input-wrapper" id="amenitiesWrapper">
              <input type="text" id="amenityInput" placeholder="Type and press Enter...">
            </div>
          </div>

          <!-- Facility Images Upload -->
          <div class="form-group full-width">
            <label>Facility Photos <span style="font-weight:400; color:var(--gray-400);">(Optional)</span></label>
            <p style="font-size:0.78rem; color:var(--gray-300); margin-bottom:var(--space-xs);">Upload photos of the facility (max 5 images, each under 2MB)</p>
            <div class="fac-images-upload" id="facImagesUpload" onclick="document.getElementById('facImageFileInput').click()">
              <div class="upload-icon" aria-hidden="true"></div>
              <div class="upload-hint">Click to upload or drag & drop images</div>
            </div>
            <input type="file" id="facImageFileInput" accept="image/*" multiple style="display:none;">
            <div class="fac-images-preview" id="facImagesPreview"></div>
          </div>
        </div>
        <div class="form-actions" style="margin-top:var(--space-lg);">
          <button type="button" class="btn btn-outline btn-sm" onclick="closeFacilityModal()">Cancel</button>
          <button type="submit" class="btn btn-primary btn-sm" id="facilitySubmitBtn">Save Facility</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ============================================================
       CONFIRM DELETE MODAL
       ============================================================ -->
  <div class="modal-overlay" id="deleteConfirmModal">
    <div class="modal" style="max-width:420px;">
      <h2>Delete Facility?</h2>
      <p>Are you sure you want to delete <strong id="deleteFacilityName"></strong>? This action cannot be undone.</p>
      <div style="display:flex; gap:var(--space-sm); justify-content:center;">
        <button class="btn btn-outline btn-sm" onclick="closeDeleteModal()">Cancel</button>
        <button class="btn btn-danger btn-sm" id="confirmDeleteBtn">Delete</button>
      </div>
    </div>
  </div>

  <!-- ============================================================
       CONFIRM ARCHIVE / PERMANENT DELETE BOOKING MODAL
       ============================================================ -->
  <div class="modal-overlay" id="deleteBookingModal">
    <div class="modal" style="max-width:440px;">
      <h2 id="deleteBookingModalTitle">Move Denied Booking to Archive?</h2>
      <p id="deleteBookingModalText">Booking <strong id="deleteBookingRef"></strong> will be moved to the Archived tab first so important records are protected. You can restore it or permanently delete it from Archived.</p>
      <div style="display:flex; gap:var(--space-sm); justify-content:center; margin-top:var(--space-md);">
        <button class="btn btn-outline btn-sm" onclick="closeDeleteBookingModal()">Cancel</button>
        <button class="btn btn-danger btn-sm" id="confirmDeleteBookingBtn">Move to Archive</button>
      </div>
    </div>
  </div>

  <!-- ============================================================
       VEHICLE ADD/EDIT MODAL
       ============================================================ -->
  <div class="modal-overlay" id="vehicleModal">
    <div class="modal" style="max-width:600px; text-align:left; max-height:90vh; overflow-y:auto;">
      <h2 id="vehicleModalTitle">Add Vehicle</h2>
      <form id="vehicleForm" novalidate>
        <div class="form-grid" style="gap:var(--space-md);">
          <div class="form-group">
            <label for="vehName">Vehicle Name <span class="required">*</span></label>
            <input type="text" id="vehName" placeholder="e.g. Toyota Hiace" required>
          </div>
          <div class="form-group full-width">
            <label for="vehDescription">Description</label>
            <textarea id="vehDescription" placeholder="Brief description of the vehicle..." rows="3"></textarea>
          </div>
          <div class="form-group">
            <label for="vehCapacity">Capacity</label>
            <input type="text" id="vehCapacity" placeholder="e.g. 15 seats">
          </div>
          <div class="form-group">
            <label for="vehStatus">Status</label>
            <select id="vehStatus">
              <option value="Active">Active</option>
              <option value="Inactive">Inactive</option>
            </select>
          </div>
        </div>
        <div class="form-actions" style="margin-top:var(--space-lg);">
          <button type="button" class="btn btn-outline btn-sm" onclick="closeVehicleModal()">Cancel</button>
          <button type="submit" class="btn btn-primary btn-sm" id="vehicleSubmitBtn">Save Vehicle</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ============================================================
       CONFIRM DELETE VEHICLE MODAL
       ============================================================ -->
  <div class="modal-overlay" id="deleteVehicleConfirmModal">
    <div class="modal" style="max-width:420px;">
      <h2>Delete Vehicle?</h2>
      <p>Are you sure you want to delete <strong id="deleteVehicleName"></strong>? This action cannot be undone.</p>
      <div style="display:flex; gap:var(--space-sm); justify-content:center;">
        <button class="btn btn-outline btn-sm" onclick="closeDeleteVehicleModal()">Cancel</button>
        <button class="btn btn-danger btn-sm" id="confirmDeleteVehicleBtn">Delete</button>
      </div>
    </div>
  </div>

  <!-- ============================================================
       CLASSROOM ADD/EDIT MODAL
       ============================================================ -->
  <div class="modal-overlay" id="classroomModal">
    <div class="modal" style="max-width:500px; text-align:left; max-height:90vh; overflow-y:auto;">
      <h2 id="classroomModalTitle">Add Classroom</h2>
      <form id="classroomForm" novalidate>
        <div class="form-grid" style="gap:var(--space-md);">
          <div class="form-group full-width">
            <label for="clsName">Classroom Name / Room No. <span class="required">*</span></label>
            <input type="text" id="clsName" placeholder="e.g. Room 101" required>
          </div>
          <div class="form-group">
            <label for="clsCapacity">Capacity</label>
            <input type="text" id="clsCapacity" placeholder="e.g. 40 seats">
          </div>
          <div class="form-group">
            <label for="clsStatus">Status</label>
            <select id="clsStatus">
              <option value="Active">Active</option>
              <option value="Inactive">Inactive</option>
            </select>
          </div>
        </div>
        <div class="form-actions" style="margin-top:var(--space-lg);">
          <button type="button" class="btn btn-outline btn-sm" onclick="closeClassroomModal()">Cancel</button>
          <button type="submit" class="btn btn-primary btn-sm" id="classroomSubmitBtn">Save Classroom</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ============================================================
       CONFIRM DELETE CLASSROOM MODAL
       ============================================================ -->
  <div class="modal-overlay" id="deleteClassroomConfirmModal">
    <div class="modal" style="max-width:420px;">
      <h2>Delete Classroom?</h2>
      <p>Are you sure you want to delete <strong id="deleteClassroomName"></strong>? This action cannot be undone.</p>
      <div style="display:flex; gap:var(--space-sm); justify-content:center;">
        <button class="btn btn-outline btn-sm" onclick="closeDeleteClassroomModal()">Cancel</button>
        <button class="btn btn-danger btn-sm" id="confirmDeleteClassroomBtn">Delete</button>
      </div>
    </div>
  </div>

  <!-- ============================================================
       DRIVER ADD/EDIT MODAL
       ============================================================ -->
  <div class="modal-overlay" id="driverModal">
    <div class="modal" style="max-width:500px; text-align:left; max-height:90vh; overflow-y:auto;">
      <h2 id="driverModalTitle">Add Driver</h2>
      <form id="driverForm" novalidate>
        <div class="form-grid" style="gap:var(--space-md);">
          <div class="form-group full-width">
            <label for="drvName">Driver Full Name <span class="required">*</span></label>
            <input type="text" id="drvName" placeholder="e.g. Juan Dela Cruz" required>
          </div>
          <div class="form-group">
            <label for="drvPhone">Phone Number <span class="required">*</span></label>
            <input type="tel" id="drvPhone" inputmode="numeric" pattern="[0-9]*" maxlength="15" placeholder="e.g. 09171234567" required>
          </div>
          <div class="form-group">
            <label for="drvStatus">Status</label>
            <select id="drvStatus">
              <option value="Active">Active</option>
              <option value="Inactive">Inactive</option>
            </select>
          </div>
        </div>
        <div class="form-actions" style="margin-top:var(--space-lg);">
          <button type="button" class="btn btn-outline btn-sm" onclick="closeDriverModal()">Cancel</button>
          <button type="submit" class="btn btn-primary btn-sm" id="driverSubmitBtn">Save Driver</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ============================================================
       CONFIRM DELETE DRIVER MODAL
       ============================================================ -->
  <div class="modal-overlay" id="deleteDriverConfirmModal">
    <div class="modal" style="max-width:420px;">
      <h2>Delete Driver?</h2>
      <p>Are you sure you want to delete <strong id="deleteDriverName"></strong>? This action cannot be undone.</p>
      <div style="display:flex; gap:var(--space-sm); justify-content:center;">
        <button class="btn btn-outline btn-sm" onclick="closeDeleteDriverModal()">Cancel</button>
        <button class="btn btn-danger btn-sm" id="confirmDeleteDriverBtn">Delete</button>
      </div>
    </div>
  </div>

  <!-- ============================================================
       DEPARTMENT OFFICE / SCHOOL ADD/EDIT MODAL
       ============================================================ -->
  <div class="modal-overlay" id="departmentModal">
    <div class="modal" style="max-width:520px; text-align:left; max-height:90vh; overflow-y:auto;">
      <h2 id="departmentModalTitle">Add Office / School</h2>
      <form id="departmentForm" novalidate>
        <div class="form-grid" style="gap:var(--space-md);">
          <div class="form-group">
            <label for="deptCategory">Department Category <span class="required">*</span></label>
            <select id="deptCategory" required>
              <option value="College">College</option>
              <option value="IBED">IBED</option>
              <option value="Non-teaching Personnel">Non-teaching Personnel</option>
              <option value="Administration">Administration</option>
            </select>
          </div>
          <div class="form-group">
            <label for="deptStatus">Status</label>
            <select id="deptStatus">
              <option value="Active">Active</option>
              <option value="Inactive">Inactive</option>
            </select>
          </div>
          <div class="form-group full-width">
            <label for="deptName">Office / School Name <span class="required">*</span></label>
            <input type="text" id="deptName" placeholder="e.g. School of Accountancy or Registrar's Office" required>
          </div>
          <div class="form-group full-width">
            <label for="deptHeadName">Dean / Principal / Office Head Name</label>
            <input type="text" id="deptHeadName" class="input-uppercase" autocapitalize="characters" maxlength="80" placeholder="e.g. DR. MARIA C. SANTOS, CPA">
            <small class="id-field-hint">Automatically converted to CAPITAL LETTERS and printed above <strong>Dean / Principal / Office Head</strong> on Internal PDFs</small>
          </div>
        </div>
        <div class="form-actions" style="margin-top:var(--space-lg);">
          <button type="button" class="btn btn-outline btn-sm" onclick="closeDepartmentModal()">Cancel</button>
          <button type="submit" class="btn btn-primary btn-sm" id="departmentSubmitBtn">Save Office / School</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ============================================================
       CONFIRM DELETE DEPARTMENT OFFICE MODAL
       ============================================================ -->
  <div class="modal-overlay" id="deleteDepartmentConfirmModal">
    <div class="modal" style="max-width:420px;">
      <h2>Delete Office / School?</h2>
      <p>Are you sure you want to delete <strong id="deleteDepartmentName"></strong>? This action cannot be undone.</p>
      <div style="display:flex; gap:var(--space-sm); justify-content:center;">
        <button class="btn btn-outline btn-sm" onclick="closeDeleteDepartmentModal()">Cancel</button>
        <button class="btn btn-danger btn-sm" id="confirmDeleteDepartmentBtn">Delete</button>
      </div>
    </div>
  </div>

  <!-- ============================================================
       EQUIPMENT ADD/EDIT MODAL (True Admin Only)
       ============================================================ -->
  <div class="modal-overlay" id="equipmentModal">
    <div class="modal" style="max-width:500px; text-align:left; max-height:90vh; overflow-y:auto;">
      <h2 id="equipmentModalTitle">Add Equipment</h2>
      <form id="equipmentForm" novalidate>
        <div class="form-grid" style="gap:var(--space-md);">
          <div class="form-group full-width">
            <label for="eqName">Equipment Name <span class="required">*</span></label>
            <input type="text" id="eqName" maxlength="80" placeholder="e.g. Projector, Extension Cord, Wireless Mic" required>
          </div>
          <div class="form-group">
            <label for="eqVisibility">Shown In Form</label>
            <select id="eqVisibility">
              <option value="both">Both Forms (Internal &amp; External)</option>
              <option value="internal">Internal Only</option>
              <option value="external">External Only</option>
            </select>
          </div>
          <div class="form-group">
            <label for="eqMaxQty">Max Quantity (Optional)</label>
            <input type="number" id="eqMaxQty" min="1" step="1" placeholder="Leave blank for unlimited">
          </div>
          <div class="form-group full-width">
            <label for="eqStatus">Status</label>
            <select id="eqStatus">
              <option value="Active">Active</option>
              <option value="Inactive">Inactive</option>
            </select>
          </div>
        </div>
        <div class="form-actions" style="margin-top:var(--space-lg);">
          <button type="button" class="btn btn-outline btn-sm" onclick="closeEquipmentModal()">Cancel</button>
          <button type="submit" class="btn btn-primary btn-sm" id="equipmentSubmitBtn">Save Equipment</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ============================================================
       CONFIRM DELETE EQUIPMENT MODAL
       ============================================================ -->
  <div class="modal-overlay" id="deleteEquipmentConfirmModal">
    <div class="modal" style="max-width:420px;">
      <h2>Delete Equipment?</h2>
      <p>Are you sure you want to delete <strong id="deleteEquipmentName"></strong>? Existing bookings keep their recorded equipment list.</p>
      <div style="display:flex; gap:var(--space-sm); justify-content:center;">
        <button class="btn btn-outline btn-sm" onclick="closeDeleteEquipmentModal()">Cancel</button>
        <button class="btn btn-danger btn-sm" id="confirmDeleteEquipmentBtn">Delete</button>
      </div>
    </div>
  </div>

  <!-- ============================================================
       CONFIRM RESET BOOKING ID MODAL
       ============================================================ -->
  <div class="modal-overlay" id="resetBookingIdModal">
    <div class="modal" style="max-width:460px;">
      <h2>Reset Booking Counter to 001?</h2>
      <p>The next reservation submitted will be assigned <strong id="resetPreviewIdText">SIC-2026-001</strong>, followed by 002, 003, and so on.</p>
      <p style="font-size:0.84rem; color:var(--gray-400); margin-top:var(--space-xs);">Existing reservations in the database will keep their already-issued IDs.</p>
      <div id="resetExistingSeriesWarning" class="id-reset-modal-warning" style="display:none;"></div>
      <div style="display:flex; gap:var(--space-sm); justify-content:center; margin-top:var(--space-md);">
        <button type="button" class="btn btn-outline btn-sm" onclick="closeResetBookingIdModal()">Cancel</button>
        <button type="button" class="btn btn-danger btn-sm" id="confirmResetBookingIdBtn">Reset to 001</button>
      </div>
    </div>
  </div>

  <!-- ============================================================
       ACCOUNT ADD / EDIT MODAL (True Admin Only)
       ============================================================ -->
  <div class="modal-overlay" id="accountModal">
    <div class="modal" style="max-width:520px; text-align:left; max-height:90vh; overflow-y:auto;">
      <h2 id="accountModalTitle">Add Staff Account</h2>
      <p style="color:var(--gray-400); font-size:0.88rem; margin-bottom:var(--space-md);">Create or update an Administrator or Facility-In-Charge staff account.</p>

      <form id="accountForm" novalidate>
        <div class="form-grid" style="grid-template-columns:1fr; gap:var(--space-md);">
          <div class="name-grid">
            <div class="form-group">
              <label for="accLastName">Last Name <span class="required">*</span></label>
              <input type="text" id="accLastName" placeholder="e.g. Dela Cruz" required>
            </div>
            <div class="form-group">
              <label for="accFirstName">First Name <span class="required">*</span></label>
              <input type="text" id="accFirstName" placeholder="e.g. Juan" required>
            </div>
            <div class="form-group">
              <label for="accMiddleInitial">Middle Initial</label>
              <input type="text" id="accMiddleInitial" maxlength="5" value="N/A" placeholder="N/A">
            </div>
          </div>

          <div class="form-group">
            <label for="accEmail">Email Address <span class="required">*</span></label>
            <input type="email" id="accEmail" placeholder="e.g. facility@sic.edu.ph" required>
          </div>

          <div class="form-grid" style="gap:var(--space-md);">
            <div class="form-group">
              <label for="accContact">Contact Number <span class="required">*</span></label>
              <input type="tel" id="accContact" inputmode="numeric" pattern="09[0-9]{9}" maxlength="11" placeholder="09XXXXXXXXX (11 digits)" required>
              <small style="color:var(--gray-400); font-size:0.75rem;">PH mobile number starting with 09 (11 digits)</small>
            </div>
            <div class="form-group">
              <label for="accPosition">Position / Title <span class="required">*</span></label>
              <input type="text" id="accPosition" placeholder="e.g. Facility In-Charge" required>
            </div>
          </div>

          <div class="form-grid" style="gap:var(--space-md);">
            <div class="form-group">
              <label for="accRole">Account Role <span class="required">*</span></label>
              <select id="accRole">
                <option value="facility_incharge">Facility-In-Charge</option>
                <option value="admin">Administrator (Full Access)</option>
              </select>
            </div>
            <div class="form-group">
              <label for="accStatus">Account Status</label>
              <select id="accStatus">
                <option value="Active">Active (Can Sign In)</option>
                <option value="Inactive">Inactive (Blocked)</option>
              </select>
            </div>
          </div>

          <div id="accPasswordGroup">
            <div class="form-group" style="margin-bottom:var(--space-md);">
              <label for="accPassword">Initial Password <span class="required">*</span></label>
              <div class="password-input-wrapper">
                <input type="password" id="accPassword" minlength="8" placeholder="At least 8 chars (with letter &amp; number)">
                @include('partials.password-toggle-btn', ['id' => 'toggleAccPasswordBtn', 'target' => 'accPassword'])
              </div>
            </div>

            <div class="form-group">
              <label for="accPasswordConfirm">Confirm Initial Password <span class="required">*</span></label>
              <div class="password-input-wrapper">
                <input type="password" id="accPasswordConfirm" minlength="8" placeholder="Re-enter password">
                @include('partials.password-toggle-btn', ['target' => 'accPasswordConfirm'])
              </div>
            </div>
          </div>
        </div>

        <div class="form-actions" style="margin-top:var(--space-lg); display:flex; gap:10px; justify-content:flex-end;">
          <button type="button" class="btn btn-outline btn-sm" onclick="closeAccountModal()">Cancel</button>
          <button type="submit" class="btn btn-primary btn-sm" id="accountSubmitBtn">Create Account</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ============================================================
       RESET ACCOUNT PASSWORD MODAL (True Admin Only)
       ============================================================ -->
  <div class="modal-overlay" id="resetAccountPasswordModal">
    <div class="modal" style="max-width:480px; text-align:left;">
      <h2>Reset Account Password</h2>
      <p style="color:var(--gray-400); font-size:0.86rem; margin-bottom:var(--space-md);">
        Set a new password for <strong id="resetPwdTargetLabel" style="color:var(--navy);">this user</strong> and confirm with your Administrator password.
      </p>
      <form id="resetAccountPasswordForm" novalidate>
        <div class="form-grid" style="grid-template-columns:1fr; gap:var(--space-md);">
          <div class="form-group">
            <label for="resetPwdNewInput">New Password <span class="required">*</span></label>
            <div class="password-input-wrapper">
              <input type="password" id="resetPwdNewInput" autocomplete="new-password" minlength="8" placeholder="At least 8 chars (with letter &amp; number)" required>
              @include('partials.password-toggle-btn', ['id' => 'resetPwdToggleBtn', 'target' => 'resetPwdNewInput'])
            </div>
          </div>
          <div class="form-group">
            <label for="resetPwdConfirmInput">Confirm New Password <span class="required">*</span></label>
            <div class="password-input-wrapper">
              <input type="password" id="resetPwdConfirmInput" autocomplete="new-password" minlength="8" placeholder="Re-enter new password" required>
              @include('partials.password-toggle-btn', ['target' => 'resetPwdConfirmInput'])
            </div>
          </div>
          <div class="form-group">
            <label for="resetPwdAdminInput">Your Administrator Password <span class="required">*</span></label>
            <div class="password-input-wrapper">
              <input type="password" id="resetPwdAdminInput" autocomplete="current-password" placeholder="Confirm your current admin password" required>
              @include('partials.password-toggle-btn', ['target' => 'resetPwdAdminInput'])
            </div>
          </div>
          <p id="resetPwdError" style="display:none; color:var(--danger); font-size:0.82rem; font-weight:600; margin:0;"></p>
        </div>
        <div class="form-actions" style="margin-top:var(--space-lg); display:flex; gap:10px; justify-content:flex-end;">
          <button type="button" class="btn btn-outline btn-sm" id="resetPwdCancelBtn">Cancel</button>
          <button type="submit" class="btn btn-primary btn-sm" id="resetPwdSubmitBtn">Reset Password</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ============================================================
       DELETE ACCOUNT CONFIRMATION MODAL (True Admin Only)
       ============================================================ -->
  <div class="modal-overlay" id="deleteAccountConfirmModal">
    <div class="modal" style="max-width:440px;">
      <h2>Remove Account Access?</h2>
      <p>Are you sure you want to remove <strong id="deleteAccountName"></strong>?</p>
      <p style="font-size:0.82rem; color:var(--gray-400); margin-top:8px;">
        This immediately deletes their account access and blocks them from signing in or accessing the database.
      </p>
      <div style="margin-top:var(--space-lg); display:flex; gap:var(--space-sm); justify-content:center;">
        <button type="button" class="btn btn-outline btn-sm" onclick="closeDeleteAccountModal()">Cancel</button>
        <button type="button" class="btn btn-danger btn-sm" id="confirmDeleteAccountBtn">Remove Access</button>
      </div>
    </div>
  </div>

  <!-- ============================================================
       DELETE MONTHLY LOGS CONFIRMATION MODAL (True Admin Only)
       ============================================================ -->
  <div class="modal-overlay" id="deleteLogsMonthModal">
    <div class="modal" style="max-width:460px; text-align:left;">
      <h2>Delete Monthly Activity Logs?</h2>
      <p style="margin-bottom:var(--space-md);">
        You are about to permanently delete all activity logs for <strong id="deleteLogsMonthLabel"></strong>. This purge action will itself be recorded in the audit log.
      </p>
      <div class="form-group">
        <label for="deleteLogsConfirmInput">
          Type <strong style="color:var(--danger); font-family:monospace;" id="deleteLogsExpectedText">DELETE LOGS 2026-11</strong> to confirm:
        </label>
        <input type="text" id="deleteLogsConfirmInput" class="input-uppercase" autocomplete="off">
      </div>
      <div style="margin-top:var(--space-lg); display:flex; gap:var(--space-sm); justify-content:flex-end;">
        <button type="button" class="btn btn-outline btn-sm" onclick="closeDeleteLogsMonthModal()">Cancel</button>
        <button type="button" class="btn btn-danger btn-sm" id="confirmDeleteLogsBtn">Delete Month Logs</button>
      </div>
    </div>
  </div>

  <!-- ============================================================
       PASSWORD RE-AUTHENTICATION MODAL (True Admin Destructive Actions)
       ============================================================ -->
  <div class="modal-overlay" id="passwordReauthModal">
    <div class="modal" style="max-width:440px; text-align:left;">
      <h2>Confirm Administrator Password</h2>
      <p style="color:var(--gray-400); font-size:0.88rem; margin-bottom:var(--space-md);">
        For security, please re-enter your Administrator password to <strong id="passwordReauthActionLabel" style="color:var(--navy);">perform this action</strong>.
      </p>
      <form id="passwordReauthForm" novalidate>
        <div class="form-group">
          <label for="passwordReauthInput">Current Password <span class="required">*</span></label>
          <div class="password-input-wrapper">
            <input type="password" id="passwordReauthInput" autocomplete="current-password" placeholder="Enter your password" required>
            @include('partials.password-toggle-btn', ['target' => 'passwordReauthInput'])
          </div>
          <p id="passwordReauthError" style="display:none; color:var(--danger); font-size:0.82rem; font-weight:600; margin-top:6px;"></p>
        </div>
        <div style="margin-top:var(--space-lg); display:flex; gap:var(--space-sm); justify-content:flex-end;">
          <button type="button" class="btn btn-outline btn-sm" id="passwordReauthCancelBtn">Cancel</button>
          <button type="submit" class="btn btn-danger btn-sm" id="passwordReauthSubmitBtn">Verify &amp; Continue</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ============================================================
       FULL-SYSTEM RESTORE CONFIRMATION MODAL (True Admin Only)
       ============================================================ -->
  <div class="modal-overlay" id="systemRestoreModal" role="dialog" aria-modal="true" aria-labelledby="systemRestoreModalTitle">
    <div class="modal sys-restore-modal">
      <h2 id="systemRestoreModalTitle">Restore Full System Backup</h2>

      <div class="sys-restore-warning" role="alert">
        <strong>Full System Replacement:</strong> Restoring will replace all <strong>14 database tables</strong> and all <strong>uploaded files</strong> (facility photos, receipts, and letters of intent) with the selected snapshot, invalidate other active user sessions, and <strong>automatically create a <code>pre-restore</code> safety backup first</strong>.
      </div>

      <div class="modal-details sys-restore-summary" id="sysRestoreSummaryBox"></div>

      <form id="systemRestoreForm" novalidate>
        <div class="form-group" style="margin-bottom:var(--space-md);">
          <label for="sysRestoreConfirmInput">Type <code class="dm-confirm-phrase">RESTORE SYSTEM</code> to confirm <span class="required">*</span></label>
          <input type="text" id="sysRestoreConfirmInput" class="input-uppercase" autocomplete="off" spellcheck="false" placeholder="RESTORE SYSTEM" required>
        </div>

        <div class="form-group" style="margin-bottom:var(--space-sm);">
          <label for="sysRestorePasswordInput">Administrator Password <span class="required">*</span></label>
          <div class="password-input-wrapper">
            <input type="password" id="sysRestorePasswordInput" autocomplete="current-password" placeholder="Enter your current password" required>
            @include('partials.password-toggle-btn', ['target' => 'sysRestorePasswordInput'])
          </div>
        </div>

        <div id="sysRestoreError" class="sys-restore-error" role="alert" style="display:none;"></div>

        <div class="sys-restore-footer">
          <button type="button" class="btn btn-outline btn-sm" id="sysRestoreCancelBtn">Cancel</button>
          <button type="submit" class="btn btn-danger btn-sm" id="sysRestoreSubmitBtn">Restore Full System</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ============================================================
       IDLE SESSION WARNING MODAL (30-Min Inactivity Auto-Logout)
       ============================================================ -->
  <div class="modal-overlay" id="idleWarningModal">
    <div class="modal" style="max-width:420px;">
      <h2>Session Expiring Soon</h2>
      <p style="margin-bottom:var(--space-sm);">
        You have been inactive for 28 minutes. For your security, you will be automatically signed out in:
      </p>
      <div class="reference-id" id="idleCountdownText" style="font-size:1.6rem; margin:var(--space-sm) auto;">2:00</div>
      <div style="margin-top:var(--space-lg); display:flex; gap:var(--space-sm); justify-content:center;">
        <button type="button" class="btn btn-outline btn-sm" id="idleLogoutNowBtn">Sign Out Now</button>
        <button type="button" class="btn btn-primary btn-sm" id="idleStaySignedInBtn">Stay Signed In</button>
      </div>
    </div>
  </div>

  <!-- ============================================================
       TOAST CONTAINER
       ============================================================ -->
  <div class="toast-container" id="toastContainer"></div>

  <!-- ============================================================
       SCRIPTS (jsPDF + AutoTable + SheetJS + Vue 3 + MVC Modules)
       ============================================================ -->
  <!-- jsPDF & AutoTable for Booking Form & Integrity Report PDFs -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.4/jspdf.plugin.autotable.min.js"></script>

  <!-- SheetJS for Excel export (pinned version) -->
  <script src="https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.full.min.js"></script>

  <!-- Vue.js 3 -->
  <script src="https://cdn.jsdelivr.net/npm/vue@3.5.13/dist/vue.global.prod.js"></script>

  <script src="{{ asset('dist/dashboard.min.js?v=39') }}"></script>
</body>
</html>
