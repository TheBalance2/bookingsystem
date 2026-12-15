<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="app-base-url" content="{{ rtrim(url('/'), '/') }}">
  <meta name="theme-color" content="#0a1628">
  <meta name="referrer" content="strict-origin-when-cross-origin">
  <meta http-equiv="Content-Security-Policy" content="default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://cdn.sheetjs.com; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com; font-src 'self' data: https://fonts.gstatic.com; img-src 'self' data: blob: https:; connect-src 'self' https://psgc.gitlab.io https://cdn.jsdelivr.net; frame-src 'self' blob: data:; object-src 'self' blob: data:; base-uri 'self'; form-action 'self';">
  <meta name="description" content="San Isidro College Requester Portal — Sign in to track your reservations, view live campus availability, download approved forms, and manage your profile.">
  <title>Requester Portal — San Isidro College</title>
  <link rel="icon" type="image/png" href="{{ asset('images/sic-header-logo.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

  <!-- Bootstrap 5 Grid & Utilities -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap-grid.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap-utilities.min.css">
  <!-- Compiled Portal Styles -->
  <link rel="stylesheet" href="{{ asset('dist/portal.min.css?v=9') }}">
</head>
<body class="page-portal">
  <a href="#portalContentRoot" class="skip-link">Skip to main content</a>

  <!-- ============================================================
       PUBLIC NAVIGATION (Shown while signed out on /portal)
       ============================================================ -->
  <header class="portal-public-chrome">
    <nav class="navbar" id="navbar" aria-label="Primary navigation">
      <div class="nav-content d-flex align-items-center justify-content-between">
        <a href="{{ url('/') }}" class="nav-brand d-flex align-items-center">
          <img src="{{ asset('images/sic-header-logo.png') }}" alt="San Isidro College Seal" width="36" height="36" class="nav-logo">
          <div class="nav-brand-text">
            <span class="nav-brand-name">San Isidro College</span>
            <span class="nav-brand-sub">Reservation System</span>
          </div>
        </a>
        <div class="nav-links" id="navLinks">
          <a href="{{ url('/') }}">Home</a>
          <a href="{{ url('/') }}#facilities-section">Facilities</a>
          <a href="{{ url('/') }}#calendar-section">Calendar</a>
          <a href="{{ url('/portal') }}" class="nav-login-btn nav-cta active" id="navPortalBtn" aria-current="page">Login</a>
        </div>
        <button type="button" class="nav-toggle" id="navToggle" aria-label="Toggle navigation" aria-expanded="false" aria-controls="navLinks">
          <span></span><span></span><span></span>
        </button>
      </div>
    </nav>
  </header>

  <div id="portalContentRoot">
    <!-- ============================================================
         SIGNED-OUT AUTH GATE (Warm Institutional Paper Screen)
         ============================================================ -->
    <main class="portal-auth-stage" id="portalAuthGate">
      <div class="container">
        <div class="form-card requester-auth-card">
          <div class="requester-auth-header">
            <span class="requester-portal-pill">Requester Portal</span>
            <h1>Sign In to Your Account</h1>
            <p class="form-subtitle" style="margin-bottom:var(--space-md); padding-bottom:var(--space-md);">
              Sign in or register an Internal or External requester account to submit bookings, view live campus availability, and download official forms.
            </p>
          </div>

          <div class="requester-auth-tabs" role="tablist" aria-label="Requester Authentication Mode">
            <button type="button" class="toggle-btn active" id="portalAuthTabLogin" data-auth-tab="login" role="tab" aria-selected="true">
              Sign In
            </button>
            <button type="button" class="toggle-btn" id="portalAuthTabRegister" data-auth-tab="register" role="tab" aria-selected="false">
              Create Account
            </button>
          </div>

          <div class="requester-auth-alert" id="portalAuthAlert" role="alert" aria-live="polite" style="display:none;"></div>
          <div class="unverified-resend-wrap" id="portalUnverifiedResendWrap" style="display:none;">
            <span>Need a new verification link?</span>
            <button type="button" class="btn btn-outline btn-sm" id="portalInlineResendBtn">Resend Verification Email</button>
          </div>

          <!-- Sign In Panel -->
          <div id="portalLoginPanel">
            <form id="portalLoginForm" novalidate>
              <div class="form-grid" style="grid-template-columns:1fr; gap:var(--space-md);">
                <div class="form-group">
                  <label for="portalLoginEmail">Email Address <span class="required">*</span></label>
                  <input type="email" id="portalLoginEmail" name="email" autocomplete="email" spellcheck="false" placeholder="e.g. jdelacruz@sic.edu.ph or contact@org.com" required>
                </div>
                <div class="form-group">
                  <label for="portalLoginPassword">Password <span class="required">*</span></label>
                  <div class="password-input-wrapper">
                    <input type="password" id="portalLoginPassword" name="password" autocomplete="current-password" placeholder="Enter your password" required>
                    @include('partials.password-toggle-btn', ['id' => 'portalToggleLoginPwdBtn', 'target' => 'portalLoginPassword'])
                  </div>
                </div>
              </div>
              <div class="form-actions" style="margin-top:var(--space-lg); border-top:none; padding-top:0;">
                <button type="submit" class="btn btn-primary" id="portalLoginSubmitBtn" style="width:100%;">
                  Sign In to Portal
                </button>
              </div>
            </form>
            <p class="requester-staff-note">
              Administrator or Facility-In-Charge? <a href="{{ url('/admin') }}">Sign in at the Staff Portal &rarr;</a>
            </p>
          </div>

          <!-- Create Account Panel -->
          <div id="portalRegisterPanel" style="display:none;">
            <form id="portalRegisterForm" novalidate>
              <div class="form-grid">
                <div class="form-group full-width">
                  <label for="portalRegType">Account Type <span class="required">*</span></label>
                  <select id="portalRegType" name="requesterType" required>
                    <option value="Internal">Internal — SIC Faculty, Staff, or Organization</option>
                    <option value="External">External — Outside Agency, LGU, or Visitor</option>
                  </select>
                </div>

                <div class="form-group full-width">
                  <label class="form-section-title">Full Name</label>
                  <div class="name-grid">
                    <div class="form-group">
                      <label for="portalRegFirstName">First Name <span class="required">*</span></label>
                      <input type="text" id="portalRegFirstName" name="firstName" autocomplete="given-name" class="input-uppercase" autocapitalize="characters" placeholder="e.g. JUAN" required>
                    </div>
                    <div class="form-group">
                      <label for="portalRegLastName">Last Name <span class="required">*</span></label>
                      <input type="text" id="portalRegLastName" name="lastName" autocomplete="family-name" class="input-uppercase" autocapitalize="characters" placeholder="e.g. DELA CRUZ" required>
                    </div>
                    <div class="form-group">
                      <label for="portalRegMiddleInitial">Middle Initial</label>
                      <input type="text" id="portalRegMiddleInitial" name="middleInitial" class="input-uppercase" autocapitalize="characters" maxlength="5" placeholder="N/A">
                    </div>
                  </div>
                </div>

                <div class="form-group">
                  <label for="portalRegEmail">Email Address <span class="required">*</span></label>
                  <input type="email" id="portalRegEmail" name="email" autocomplete="email" spellcheck="false" placeholder="e.g. jdelacruz@sic.edu.ph" required>
                  <small id="portalRegEmailHint" class="form-hint">
                    Internal accounts typically use <strong>@sic.edu.ph</strong> or <strong>@gmail.com</strong>.
                  </small>
                </div>

                <div class="form-group">
                  <label for="portalRegContact">Contact Number <span class="required">*</span></label>
                  <input type="tel" id="portalRegContact" name="contactNumber" autocomplete="tel" inputmode="numeric" pattern="09\d{9}" maxlength="11" placeholder="e.g. 09171234567" required>
                  <small class="form-hint">11-digit PH mobile starting with 09</small>
                </div>

                <div class="form-group" id="portalRegDeptGroup">
                  <label for="portalRegDepartment">Department (Optional)</label>
                  <select id="portalRegDepartment" name="parentDepartment">
                    <option value="">Select Department</option>
                    <option value="College">College</option>
                    <option value="IBED">IBED</option>
                    <option value="Non-teaching Personnel">Non-teaching Personnel</option>
                    <option value="Administration">Administration</option>
                  </select>
                </div>

                <div class="form-group" id="portalRegOfficeGroup" style="display:none;">
                  <label for="portalRegCollegeSchool">Office / School (Optional)</label>
                  <select id="portalRegCollegeSchool" name="collegeSchool">
                    <option value="">Select Office / School</option>
                  </select>
                </div>

                <div class="form-group" id="portalRegAgencyGroup" style="display:none;">
                  <label for="portalRegAgencyName">Agency / Organization (Optional)</label>
                  <input type="text" id="portalRegAgencyName" name="agencyName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. CITY GOVERNMENT">
                </div>

                <div class="form-group" id="portalRegExtOfficeGroup" style="display:none;">
                  <label for="portalRegOfficeName">Office / Division (Optional)</label>
                  <input type="text" id="portalRegOfficeName" name="officeName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. YOUTH OFFICE">
                </div>

                <div class="form-group full-width">
                  <label for="portalRegPosition">Position / Designation (Optional)</label>
                  <input type="text" id="portalRegPosition" name="position" class="input-uppercase" autocapitalize="characters" placeholder="e.g. Faculty / Coordinator / Representative">
                </div>

                <div class="form-group">
                  <label for="portalRegPassword">Password <span class="required">*</span></label>
                  <div class="password-input-wrapper">
                    <input type="password" id="portalRegPassword" name="password" autocomplete="new-password" placeholder="Min. 8 chars with letter &amp; digit" required>
                    @include('partials.password-toggle-btn', ['target' => 'portalRegPassword'])
                  </div>
                </div>

                <div class="form-group">
                  <label for="portalRegPasswordConfirm">Confirm Password <span class="required">*</span></label>
                  <div class="password-input-wrapper">
                    <input type="password" id="portalRegPasswordConfirm" name="passwordConfirmation" autocomplete="new-password" placeholder="Re-enter password" required>
                    @include('partials.password-toggle-btn', ['target' => 'portalRegPasswordConfirm'])
                  </div>
                </div>
              </div>

              <div class="form-actions" style="margin-top:var(--space-lg); border-top:none; padding-top:0;">
                <button type="submit" class="btn btn-primary" id="portalRegSubmitBtn" style="width:100%;">
                  Create Requester Account
                </button>
              </div>
            </form>
          </div>
        </div>
      </div>
    </main>

    <!-- ============================================================
         SIGNED-IN REQUESTER DASHBOARD (Admin-Style Sidebar Shell)
         ============================================================ -->
    <div class="dashboard-layout" id="portalDashboard" style="display:none;">

      <!-- Left Institutional Sidebar -->
      <aside class="sidebar" id="portalSidebar" aria-label="Requester Portal Navigation">
        <div class="sidebar-brand">
          <img src="{{ asset('images/sic-header-logo.png') }}" alt="San Isidro College Seal" width="38" height="38" class="sidebar-logo">
          <div class="sidebar-brand-text">
            <h2>San Isidro College</h2>
            <span>Requester Portal</span>
          </div>
        </div>

        <nav class="sidebar-nav" id="portalTabs" aria-label="Requester Portal Sections">
          <div class="sidebar-section-label">Reservations</div>
          <button type="button" class="sidebar-link portal-tab-btn active" id="portalTabReservations" data-portal-tab="reservations" aria-current="page" aria-controls="portalReservationsPanel">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
            My Reservations
          </button>
          <button type="button" class="sidebar-link portal-tab-btn" id="portalSidebarNewBooking" data-portal-tab="newBooking" aria-controls="portalNewBookingPanel">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
            New Reservation
          </button>
          <button type="button" class="sidebar-link portal-tab-btn" id="portalSidebarReceiptLink" data-portal-tab="receipt" aria-controls="portalReceiptPanel" style="display:none;">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
            Upload Payment Receipt
          </button>

          <div class="sidebar-nav-group">
            <div class="sidebar-section-label">Schedule</div>
            <button type="button" class="sidebar-link portal-tab-btn" id="portalTabCalendar" data-portal-tab="calendar" aria-controls="portalCalendarPanel">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
              Live Calendar
            </button>
          </div>

          <div class="sidebar-nav-group">
            <div class="sidebar-section-label">Account</div>
            <button type="button" class="sidebar-link portal-tab-btn" id="portalTabProfile" data-portal-tab="profile" aria-controls="portalProfilePanel">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
              Profile &amp; Security
            </button>
          </div>
        </nav>

        <div class="sidebar-footer">
          <a href="{{ url('/') }}" class="sidebar-link">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
            Back to Public Site
          </a>
          <button type="button" class="sidebar-link" id="portalSignOutBtn">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            Sign Out
          </button>
        </div>
      </aside>
      <div class="sidebar-backdrop" id="portalSidebarBackdrop" aria-hidden="true"></div>

      <!-- Main Workspace -->
      <main class="dashboard-main" id="portalMainWorkspace">

        <!-- Topbar -->
        <div class="dashboard-topbar">
          <div class="d-flex align-items-center" style="gap: 12px;">
            <button type="button" id="portalMobileMenuBtn" class="mobile-menu-btn" aria-label="Toggle portal menu" aria-expanded="false" aria-controls="portalSidebar">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            </button>
            <div>
              <h1 id="portalTopbarTitle">My Reservations</h1>
              <p class="topbar-subtitle" id="portalTopbarSubtitle">Track your booking requests, status updates, and approved forms.</p>
            </div>
          </div>

          <div class="portal-topbar-right" id="portalHeaderActions">
            <div class="portal-user-pill">
              <span class="user-badge internal" id="portalTypeBadge">Internal</span>
              <div class="portal-user-meta">
                <span class="portal-welcome-name" id="portalWelcomeName">Requester</span>
                <span class="portal-welcome-email" id="portalAccountEmail">&mdash;</span>
              </div>
            </div>
            <button type="button" class="btn btn-primary btn-sm" id="portalNewBookingBtn" data-portal-tab="newBooking">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
              New Reservation
            </button>
          </div>
        </div>

        <!-- TAB 1: MY RESERVATIONS -->
        <section id="portalReservationsPanel" aria-labelledby="portalTabReservations">
          <!-- KPI Summary Strip -->
          <div class="portal-kpi-grid" aria-label="Reservation Summary">
            <div class="portal-kpi-card">
              <span class="portal-kpi-label">Total Requests</span>
              <span class="portal-kpi-value" id="kpiTotal">0</span>
            </div>
            <div class="portal-kpi-card kpi-pending">
              <span class="portal-kpi-label">Pending Review</span>
              <span class="portal-kpi-value" id="kpiPending">0</span>
            </div>
            <div class="portal-kpi-card kpi-payment" id="kpiPaymentCard">
              <span class="portal-kpi-label">Pending Payment</span>
              <span class="portal-kpi-value" id="kpiPendingPayment">0</span>
            </div>
            <div class="portal-kpi-card kpi-approved">
              <span class="portal-kpi-label">Approved</span>
              <span class="portal-kpi-value" id="kpiApproved">0</span>
            </div>
            <div class="portal-kpi-card kpi-rejected">
              <span class="portal-kpi-label">Denied</span>
              <span class="portal-kpi-value" id="kpiRejected">0</span>
            </div>
          </div>

          <div class="portal-panel-card">
            <div class="portal-toolbar">
              <div class="portal-search-wrap">
                <label for="portalSearchInput" class="sr-only">Search reservations</label>
                <input type="search" id="portalSearchInput" spellcheck="false" placeholder="Search by reference ID, venue, vehicle, or purpose&hellip;">
              </div>
              <div class="portal-toolbar-right">
                <div class="portal-filter-pills" id="portalStatusFilters" role="group" aria-label="Filter by booking status">
                  <button type="button" class="portal-filter-pill active" data-status="all">All</button>
                  <button type="button" class="portal-filter-pill" data-status="Pending">Pending</button>
                  <button type="button" class="portal-filter-pill portal-external-only" data-status="Pending Payment">Pending Payment</button>
                  <button type="button" class="portal-filter-pill portal-external-only" data-status="Payment Under Review">Under Review</button>
                  <button type="button" class="portal-filter-pill" data-status="Approved">Approved</button>
                  <button type="button" class="portal-filter-pill" data-status="Rejected">Denied</button>
                </div>
                <button type="button" class="btn btn-outline btn-sm" id="portalRefreshBookingsBtn">Refresh</button>
              </div>
            </div>

            <div class="portal-bookings-list" id="portalBookingsList">
              <p class="portal-loading-text">Loading your reservations&hellip;</p>
            </div>
          </div>
        </section>

        <!-- TAB 2: NEW RESERVATION (Embedded Inside Requester Dashboard) -->
        <section id="portalNewBookingPanel" class="portal-embedded-booking" aria-labelledby="portalSidebarNewBooking" style="display:none;">
          <div class="booking-role-notice" id="bookingRoleNotice" role="status" aria-live="polite" style="display:none;"></div>
          @include('partials.booking-forms')
        </section>

        <!-- TAB 3: UPLOAD PAYMENT RECEIPT (External Requesters Only, Embedded) -->
        <section id="portalReceiptPanel" class="portal-embedded-booking" aria-labelledby="portalSidebarReceiptLink" style="display:none;">
          @include('partials.booking-receipt-card')
        </section>

        <!-- TAB 4: EMBEDDED LIVE CALENDAR -->
        <section id="portalCalendarPanel" aria-labelledby="portalTabCalendar" style="display:none;">
          <div class="calendar-wrapper">
            <div class="portal-cal-toolbar">
              <div>
                <h2 class="portal-section-heading">Campus Availability Calendar</h2>
                <p class="portal-section-desc">Click any open date to inspect available venues and jump directly to an express reservation.</p>
              </div>
              <div class="portal-cal-scope" role="group" aria-label="Calendar Scope">
                <button type="button" class="portal-cal-scope-btn active" id="portalCalScopeAll" data-scope="all">All Campus Availability</button>
                <button type="button" class="portal-cal-scope-btn" id="portalCalScopeMine" data-scope="mine">My Bookings Only</button>
              </div>
            </div>

            <div class="calendar-legend" id="portalCalendarLegend" aria-label="Facility color legend" style="margin-top:0; padding-top:0; border-top:none; margin-bottom:var(--space-md);"></div>
            <div id="portalCalendar"></div>
          </div>
        </section>

        <!-- TAB 3: PROFILE & SECURITY -->
        <section id="portalProfilePanel" aria-labelledby="portalTabProfile" style="display:none;">
          <div class="portal-profile-grid">
            <!-- Saved Profile Card -->
            <div class="form-card" style="max-width:none; margin:0;">
              <h2>Saved Requester Profile</h2>
              <p class="form-subtitle">These details automatically pre-fill the reservation form whenever you request another facility.</p>

              <div class="portal-feedback-banner" id="portalProfileFeedback" role="status" aria-live="polite"></div>

              <form id="portalProfileForm" novalidate>
                <div class="form-grid">
                  <div class="form-group">
                    <label for="profEmail">Account Email</label>
                    <input type="email" id="profEmail" readonly class="input-readonly">
                  </div>
                  <div class="form-group">
                    <label for="profType">Account Type</label>
                    <input type="text" id="profType" readonly class="input-readonly">
                  </div>

                  <div class="form-group full-width">
                    <label class="form-section-title">Full Name</label>
                    <div class="name-grid">
                      <div class="form-group">
                        <label for="profFirstName">First Name <span class="required">*</span></label>
                        <input type="text" id="profFirstName" name="firstName" class="input-uppercase" autocapitalize="characters" required>
                      </div>
                      <div class="form-group">
                        <label for="profLastName">Last Name <span class="required">*</span></label>
                        <input type="text" id="profLastName" name="lastName" class="input-uppercase" autocapitalize="characters" required>
                      </div>
                      <div class="form-group">
                        <label for="profMiddleInitial">Middle Initial</label>
                        <input type="text" id="profMiddleInitial" name="middleInitial" class="input-uppercase" autocapitalize="characters" maxlength="5" placeholder="N/A">
                      </div>
                    </div>
                  </div>

                  <div class="form-group">
                    <label for="profContact">Contact Number <span class="required">*</span></label>
                    <input type="tel" id="profContact" name="contactNumber" inputmode="numeric" pattern="09\d{9}" maxlength="11" placeholder="09171234567" required>
                  </div>

                  <div class="form-group">
                    <label for="profPosition">Position / Designation</label>
                    <input type="text" id="profPosition" name="position" class="input-uppercase" autocapitalize="characters" placeholder="e.g. Faculty / Coordinator">
                  </div>

                  <!-- Internal-only defaults -->
                  <div class="form-group" id="profIntDeptGroup">
                    <label for="profDepartment">Department</label>
                    <select id="profDepartment" name="parentDepartment">
                      <option value="">Select Department</option>
                      <option value="College">College</option>
                      <option value="IBED">IBED</option>
                      <option value="Non-teaching Personnel">Non-teaching Personnel</option>
                      <option value="Administration">Administration</option>
                    </select>
                  </div>

                  <div class="form-group" id="profIntSchoolGroup" style="display:none;">
                    <label for="profCollegeSchool">Office / School</label>
                    <select id="profCollegeSchool" name="collegeSchool">
                      <option value="">Select Office / School</option>
                    </select>
                  </div>

                  <div class="form-group" id="profIntEmpIdGroup">
                    <label for="profEmployeeId">Employee / ID Number (Optional)</label>
                    <input type="text" id="profEmployeeId" name="employeeId" maxlength="100" placeholder="Optional">
                  </div>

                  <div class="form-group" id="profIntOfficeHeadGroup">
                    <label for="profOfficeHead">Office / Department Head (Optional)</label>
                    <input type="text" id="profOfficeHead" name="officeHead" class="input-uppercase" autocapitalize="characters" placeholder="Auto-filled by school when available">
                  </div>

                  <!-- External-only defaults -->
                  <div class="form-group full-width" id="profExtAgencyTypeGroup" style="display:none;">
                    <label for="profAgencyType">Agency / Organization Type</label>
                    <select id="profAgencyType" name="agencyType">
                      <option value="">Select Agency / Organization Type</option>
                      <optgroup label="Government / Public Sector">
                        <option value="National Government Agency (NGA)">National Government Agency (NGA)</option>
                        <option value="Local Government Unit (LGU)">Local Government Unit (LGU)</option>
                        <option value="Government-Owned or Controlled Corporation (GOCC)">Government-Owned or Controlled Corporation (GOCC)</option>
                        <option value="State University or College (SUC) / Public School">State University or College (SUC) / Public School</option>
                        <option value="Constitutional Commission / Independent Body">Constitutional Commission / Independent Body</option>
                        <option value="Judiciary / Legislative Branch">Judiciary / Legislative Branch</option>
                        <option value="Uniformed / Armed / Law Enforcement">Uniformed / Armed / Law Enforcement (PNP, AFP, BFP, etc.)</option>
                        <option value="Other Public Agency">Other Public / Government Entity</option>
                      </optgroup>
                      <optgroup label="Private &amp; Non-Government Sector">
                        <option value="Private Corporation / Business">Private Corporation / Commercial Enterprise</option>
                        <option value="Private Educational Institution">Private Educational Institution / School</option>
                        <option value="Non-Government Organization (NGO) / Foundation">Non-Government Organization (NGO) / Foundation</option>
                        <option value="Religious / Faith-Based Organization">Religious / Faith-Based Organization / Parish</option>
                        <option value="Cooperative / Credit Union">Cooperative / Credit Union (CDA Registered)</option>
                        <option value="Civic / Professional Association">Civic / Professional Association (Rotary, IBP, etc.)</option>
                        <option value="Other Private Organization">Other Private Entity</option>
                      </optgroup>
                    </select>
                  </div>

                  <div class="form-group full-width" id="profExtAgencyTypeOtherGroup" style="display:none;">
                    <label for="profAgencyTypeOther">Specify Agency / Organization Type</label>
                    <input type="text" id="profAgencyTypeOther" name="agencyTypeOther" maxlength="150" placeholder="e.g. Barangay Council, Homeowners Association, Alumni Chapter">
                  </div>

                  <div class="form-group" id="profExtAgencyNameGroup" style="display:none;">
                    <label for="profAgencyName">Agency / Organization Name</label>
                    <input type="text" id="profAgencyName" name="agencyName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. CITY GOVERNMENT">
                  </div>

                  <div class="form-group" id="profExtOfficeNameGroup" style="display:none;">
                    <label for="profOfficeName">Office / Department / Division</label>
                    <input type="text" id="profOfficeName" name="officeName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. YOUTH OFFICE">
                  </div>

                  <div class="form-group full-width" id="profExtAddressGroup" style="display:none;">
                    <label for="profAddress">Office / Organization Address</label>
                    <input type="text" id="profAddress" name="address" placeholder="e.g. 123 Fortich St., Brgy. 1, Malaybalay City, Bukidnon">
                    <small class="form-hint">Saved as your default address for express External bookings.</small>
                  </div>
                </div>

                <div class="form-actions" style="margin-top:var(--space-lg);">
                  <button type="submit" class="btn btn-primary" id="portalSaveProfileBtn">Save Profile Changes</button>
                </div>
              </form>
            </div>

            <!-- Change Password Card -->
            <div class="form-card" style="max-width:none; margin:0;">
              <h2>Change Password</h2>
              <p class="form-subtitle">Use at least 8 characters including letters and numbers.</p>

              <div class="portal-feedback-banner" id="portalPasswordFeedback" role="status" aria-live="polite"></div>

              <form id="portalPasswordForm" novalidate>
                <div class="form-grid" style="grid-template-columns:1fr; gap:var(--space-md);">
                  <div class="form-group">
                    <label for="profCurrentPassword">Current Password <span class="required">*</span></label>
                    <div class="password-input-wrapper">
                      <input type="password" id="profCurrentPassword" name="currentPassword" autocomplete="current-password" required>
                      @include('partials.password-toggle-btn', ['target' => 'profCurrentPassword'])
                    </div>
                  </div>
                  <div class="form-group">
                    <label for="profNewPassword">New Password <span class="required">*</span></label>
                    <div class="password-input-wrapper">
                      <input type="password" id="profNewPassword" name="password" autocomplete="new-password" placeholder="Min. 8 chars with letter &amp; digit" required>
                      @include('partials.password-toggle-btn', ['target' => 'profNewPassword'])
                    </div>
                  </div>
                  <div class="form-group">
                    <label for="profConfirmPassword">Confirm New Password <span class="required">*</span></label>
                    <div class="password-input-wrapper">
                      <input type="password" id="profConfirmPassword" name="passwordConfirmation" autocomplete="new-password" required>
                      @include('partials.password-toggle-btn', ['target' => 'profConfirmPassword'])
                    </div>
                  </div>
                </div>
                <div class="form-actions" style="margin-top:var(--space-lg); border-top:none; padding-top:0;">
                  <button type="submit" class="btn btn-primary" id="portalSavePasswordBtn" style="width:100%;">
                    Update Password
                  </button>
                </div>
              </form>
            </div>
          </div>
        </section>
      </main>
    </div>
  </div>

  @include('partials.booking-modals', ['inPortal' => true])

  <!-- Registration Successful & Email Verification Modal -->
  <div class="modal-overlay" id="regSuccessModal" role="dialog" aria-modal="true" aria-labelledby="regSuccessTitle">
    <div class="modal reg-success-modal">
      <div class="reg-success-icon" aria-hidden="true">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
      </div>
      <h2 id="regSuccessTitle">Registration Successful</h2>
      <p id="regSuccessMessage">We sent an email verification link to your inbox. Please verify your email address before signing in.</p>
      <div class="reg-success-email" id="regSuccessEmail">&mdash;</div>
      <p class="reg-success-hint">
        Open the email from <strong>San Isidro College Reservations</strong> (check your Spam/Junk folder too) and click <strong>Verify My Email Address</strong> within 60 minutes.
      </p>
      <div class="reg-success-status" id="regSuccessResendStatus" role="status" aria-live="polite"></div>
      <div class="reg-success-actions">
        <button type="button" class="btn btn-outline" id="regSuccessResendBtn">Resend Verification Email</button>
        <button type="button" class="btn btn-primary" id="regSuccessGoLoginBtn">Go to Sign In</button>
      </div>
    </div>
  </div>

  <!-- Calendar Modals (Shared with CalendarView) -->
  <div class="modal-overlay" id="eventModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
    <div class="modal">
      <h2 id="modalTitle">Booking Details</h2>
      <div class="modal-details" id="modalDetails"></div>
      <div style="margin-top:var(--space-lg);">
        <button type="button" class="btn btn-primary" onclick="closeEventModal()">Close</button>
      </div>
    </div>
  </div>

  <div class="modal-overlay" id="dateAvailModal" role="dialog" aria-modal="true" aria-labelledby="dateAvailTitle">
    <div class="modal date-avail-modal">
      <div class="date-avail-header">
        <div>
          <div class="date-avail-badge">Facility Availability</div>
          <h2 id="dateAvailTitle">&mdash;</h2>
        </div>
        <button type="button" class="date-avail-close" aria-label="Close availability modal" onclick="closeDateAvailModal()">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <p class="date-avail-subtitle">Select an available venue to start an express reservation for this date.</p>
      <div id="dateAvailContent"></div>
    </div>
  </div>

  <!-- ============================================================
       PUBLIC FOOTER (Shown while signed out on /portal)
       ============================================================ -->
  <footer class="footer portal-public-chrome">
    <div class="container">
      <div class="footer-content">
        <div class="footer-brand">
          <div class="brand-name">San Isidro College</div>
          <p>Digital Reservation System for campus facilities, classrooms, equipment, and school vehicles.</p>
        </div>
        <div class="footer-links">
          <h4>Quick Links</h4>
          <a href="{{ url('/') }}">Home</a>
          <a href="{{ url('/portal') }}">Requester Portal</a>
          <a href="{{ url('/booking') }}">Make a Reservation</a>
          <a href="{{ url('/admin') }}">FIC and Admin Portal</a>
        </div>
        <div class="footer-links">
          <h4>Office of Facility In-Charge</h4>
          <a href="mailto:reservations@sicreservations.com">reservations@sicreservations.com</a>
          <span class="footer-address">Impalambong, Malaybalay City, Bukidnon</span>
        </div>
      </div>
      <div class="footer-bottom">
        <p>&copy; 2026 San Isidro College. All rights reserved.</p>
        <p>Malaybalay City, Bukidnon</p>
      </div>
    </div>
  </footer>

  <!-- FullCalendar 6 & jsPDF 2.5 -->
  <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
  <!-- Compiled Portal Bundle -->
  <script src="{{ asset('dist/portal.min.js?v=8') }}"></script>
</body>
</html>
