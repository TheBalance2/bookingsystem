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

  <!-- Bootstrap 5 Grid & Utilities -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap-grid.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap-utilities.min.css">
  <!-- Compiled Portal Styles -->
  <link rel="stylesheet" href="{{ asset('dist/portal.min.css?v=3') }}">
</head>
<body>

  <!-- ============================================================
       NAVIGATION
       ============================================================ -->
  <nav class="navbar scrolled" id="navbar" aria-label="Primary navigation">
    <div class="nav-content d-flex align-items-center justify-content-between">
      <a href="{{ url('/') }}" class="nav-brand d-flex align-items-center">
        <img src="{{ asset('images/sic-header-logo.png') }}" alt="San Isidro College Seal" width="40" height="40" class="nav-logo" style="background: transparent; object-fit: contain;">
        <div class="nav-brand-text">
          <span class="nav-brand-name">San Isidro College</span>
          <span class="nav-brand-sub">Reservation System</span>
        </div>
      </a>
      <div class="nav-links" id="navLinks">
        <a href="{{ url('/') }}">Home</a>
        <a href="{{ url('/') }}#facilities-section">Facilities</a>
        <a href="{{ url('/') }}#calendar-section">Calendar</a>
        <a href="{{ url('/portal') }}" class="nav-login-btn active" id="navPortalBtn" aria-current="page">Login</a>
        <a href="{{ url('/booking') }}" class="nav-cta">Book Now</a>
      </div>
      <button type="button" class="nav-toggle" id="navToggle" aria-label="Toggle navigation" aria-expanded="false" aria-controls="navLinks">
        <span></span><span></span><span></span>
      </button>
    </div>
  </nav>

  <!-- ============================================================
       PORTAL HEADER
       ============================================================ -->
  <div class="portal-header">
    <div class="container">
      <div class="portal-header-inner">
        <div class="portal-header-copy">
          <span class="requester-portal-pill" style="background:rgba(212,168,67,0.18); color:var(--gold-light); border-color:rgba(212,168,67,0.4);">Requester Portal</span>
          <h1>My Reservations &amp; Account</h1>
          <p>Track reservation approvals, browse live campus availability, download official PDF forms, and keep your profile ready for express booking.</p>
        </div>
        <div class="portal-header-actions" id="portalHeaderActions" style="display:none;">
          <a href="{{ url('/booking') }}" class="btn btn-primary" id="portalNewBookingBtn">+ New Reservation</a>
          <button type="button" class="btn-outline-light" id="portalSignOutBtn">Sign Out</button>
        </div>
      </div>
    </div>
  </div>

  <!-- ============================================================
       MAIN CONTENT
       ============================================================ -->
  <main class="portal-main">
    <!-- SIGNED-OUT AUTH GATE -->
    <div class="container" id="portalAuthGate">
      <div class="form-card requester-auth-card">
        <div class="requester-auth-header">
          <span class="requester-portal-pill">Requester Account</span>
          <h2>Sign In to Your Portal</h2>
          <p class="form-subtitle" style="margin-bottom:var(--space-md); padding-bottom:var(--space-md);">
            Sign in or create an Internal or External requester account to manage your reservations and unlock express repeat booking.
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
                <input type="email" id="portalLoginEmail" autocomplete="email" placeholder="e.g. jdelacruz@sic.edu.ph or contact@org.com" required>
              </div>
              <div class="form-group">
                <div style="display:flex; justify-content:space-between; align-items:center;">
                  <label for="portalLoginPassword" style="margin-bottom:0;">Password <span class="required">*</span></label>
                  <button type="button" class="id-inline-link-btn" id="portalToggleLoginPwdBtn">Show</button>
                </div>
                <input type="password" id="portalLoginPassword" autocomplete="current-password" placeholder="Enter your password" required>
              </div>
            </div>
            <div class="form-actions" style="margin-top:var(--space-lg);">
              <button type="submit" class="btn btn-primary" id="portalLoginSubmitBtn" style="width:100%; justify-content:center;">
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
                <select id="portalRegType" required>
                  <option value="Internal">Internal — SIC Faculty, Staff, or Organization</option>
                  <option value="External">External — Outside Agency, LGU, or Visitor</option>
                </select>
              </div>

              <div class="form-group full-width">
                <label class="form-section-title">Full Name</label>
                <div class="name-grid">
                  <div class="form-group">
                    <label for="portalRegFirstName">First Name <span class="required">*</span></label>
                    <input type="text" id="portalRegFirstName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. JUAN" required>
                  </div>
                  <div class="form-group">
                    <label for="portalRegLastName">Last Name <span class="required">*</span></label>
                    <input type="text" id="portalRegLastName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. DELA CRUZ" required>
                  </div>
                  <div class="form-group">
                    <label for="portalRegMiddleInitial">Middle Initial</label>
                    <input type="text" id="portalRegMiddleInitial" class="input-uppercase" autocapitalize="characters" maxlength="5" placeholder="N/A">
                  </div>
                </div>
              </div>

              <div class="form-group">
                <label for="portalRegEmail">Email Address <span class="required">*</span></label>
                <input type="email" id="portalRegEmail" autocomplete="email" placeholder="e.g. jdelacruz@sic.edu.ph" required>
                <small id="portalRegEmailHint" style="display:block; margin-top:4px; font-size:0.76rem; color:var(--gray-400);">
                  Internal accounts typically use <strong>@sic.edu.ph</strong> or <strong>@gmail.com</strong>.
                </small>
              </div>

              <div class="form-group">
                <label for="portalRegContact">Contact Number <span class="required">*</span></label>
                <input type="tel" id="portalRegContact" inputmode="numeric" pattern="09\d{9}" maxlength="11" placeholder="e.g. 09171234567" required>
                <small style="display:block; margin-top:4px; font-size:0.76rem; color:var(--gray-400);">11-digit PH mobile starting with 09</small>
              </div>

              <div class="form-group" id="portalRegDeptGroup">
                <label for="portalRegDepartment">Department (Optional)</label>
                <select id="portalRegDepartment">
                  <option value="">Select Department</option>
                  <option value="College">College</option>
                  <option value="IBED">IBED</option>
                  <option value="Non-teaching Personnel">Non-teaching Personnel</option>
                  <option value="Administration">Administration</option>
                </select>
              </div>

              <div class="form-group" id="portalRegOfficeGroup" style="display:none;">
                <label for="portalRegCollegeSchool">Office / School (Optional)</label>
                <select id="portalRegCollegeSchool">
                  <option value="">Select Office / School</option>
                </select>
              </div>

              <div class="form-group" id="portalRegAgencyGroup" style="display:none;">
                <label for="portalRegAgencyName">Agency / Organization (Optional)</label>
                <input type="text" id="portalRegAgencyName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. CITY GOVERNMENT">
              </div>

              <div class="form-group" id="portalRegExtOfficeGroup" style="display:none;">
                <label for="portalRegOfficeName">Office / Division (Optional)</label>
                <input type="text" id="portalRegOfficeName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. YOUTH OFFICE">
              </div>

              <div class="form-group full-width">
                <label for="portalRegPosition">Position / Designation (Optional)</label>
                <input type="text" id="portalRegPosition" class="input-uppercase" autocapitalize="characters" placeholder="e.g. Faculty / Coordinator / Representative">
              </div>

              <div class="form-group">
                <label for="portalRegPassword">Password <span class="required">*</span></label>
                <input type="password" id="portalRegPassword" autocomplete="new-password" placeholder="Min. 8 chars with letter &amp; digit" required>
              </div>

              <div class="form-group">
                <label for="portalRegPasswordConfirm">Confirm Password <span class="required">*</span></label>
                <input type="password" id="portalRegPasswordConfirm" autocomplete="new-password" placeholder="Re-enter password" required>
              </div>
            </div>

            <div class="form-actions" style="margin-top:var(--space-lg);">
              <button type="submit" class="btn btn-primary" id="portalRegSubmitBtn" style="width:100%; justify-content:center;">
                Create Requester Account
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>

    <!-- SIGNED-IN REQUESTER DASHBOARD -->
    <div class="container" id="portalDashboard" style="display:none;">
      <!-- Welcome Bar -->
      <div class="portal-welcome-bar">
        <div class="portal-welcome-meta">
          <span class="user-badge internal" id="portalTypeBadge">Internal</span>
          <div>
            <div class="portal-welcome-name" id="portalWelcomeName">Welcome</div>
            <div class="portal-welcome-email" id="portalAccountEmail">&mdash;</div>
          </div>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
          <a href="{{ url('/booking') }}" class="btn btn-primary btn-sm">Express New Booking &rarr;</a>
        </div>
      </div>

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
        <div class="portal-kpi-card kpi-payment">
          <span class="portal-kpi-label">Pending Payment</span>
          <span class="portal-kpi-value" id="kpiPendingPayment">0</span>
        </div>
        <div class="portal-kpi-card kpi-approved">
          <span class="portal-kpi-label">Approved</span>
          <span class="portal-kpi-value" id="kpiApproved">0</span>
        </div>
        <div class="portal-kpi-card kpi-rejected">
          <span class="portal-kpi-label">Rejected</span>
          <span class="portal-kpi-value" id="kpiRejected">0</span>
        </div>
      </div>

      <!-- Portal Tabs -->
      <div class="portal-tabs" id="portalTabs" role="tablist" aria-label="Requester Portal Sections">
        <button type="button" class="portal-tab-btn active" id="portalTabReservations" data-portal-tab="reservations" role="tab" aria-selected="true">
          My Reservations
        </button>
        <button type="button" class="portal-tab-btn" id="portalTabCalendar" data-portal-tab="calendar" role="tab" aria-selected="false">
          Live Calendar
        </button>
        <button type="button" class="portal-tab-btn" id="portalTabProfile" data-portal-tab="profile" role="tab" aria-selected="false">
          Profile &amp; Password
        </button>
      </div>

      <!-- TAB 1: MY RESERVATIONS -->
      <section id="portalReservationsPanel" role="tabpanel" aria-labelledby="portalTabReservations">
        <div class="form-card" style="max-width:none;">
          <div class="portal-toolbar">
            <div class="portal-search-wrap">
              <label for="portalSearchInput" class="sr-only">Search reservations</label>
              <input type="search" id="portalSearchInput" placeholder="Search by reference ID, facility, vehicle, or purpose...">
            </div>
            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
              <div class="portal-filter-pills" id="portalStatusFilters" role="group" aria-label="Filter by booking status">
                <button type="button" class="portal-filter-pill active" data-status="all">All</button>
                <button type="button" class="portal-filter-pill" data-status="Pending">Pending</button>
                <button type="button" class="portal-filter-pill" data-status="Pending Payment">Pending Payment</button>
                <button type="button" class="portal-filter-pill" data-status="Payment Under Review">Under Review</button>
                <button type="button" class="portal-filter-pill" data-status="Approved">Approved</button>
                <button type="button" class="portal-filter-pill" data-status="Rejected">Rejected</button>
              </div>
              <button type="button" class="btn btn-outline btn-sm" id="portalRefreshBookingsBtn">Refresh</button>
            </div>
          </div>

          <div class="portal-bookings-list" id="portalBookingsList">
            <p style="text-align:center; color:var(--gray-400); padding:var(--space-xl);">Loading your reservations...</p>
          </div>
        </div>
      </section>

      <!-- TAB 2: EMBEDDED LIVE CALENDAR -->
      <section id="portalCalendarPanel" role="tabpanel" aria-labelledby="portalTabCalendar" style="display:none;">
        <div class="calendar-wrapper">
          <div class="portal-cal-toolbar">
            <div>
              <h2 style="font-family:var(--font-heading); font-size:1.25rem; color:var(--navy); margin:0 0 4px;">Campus Availability Calendar</h2>
              <p style="font-size:0.86rem; color:var(--gray-400); margin:0;">Click any open date to inspect available venues and start an express booking with that date &amp; venue pre-selected.</p>
            </div>
            <div class="portal-cal-scope" role="group" aria-label="Calendar Scope">
              <button type="button" class="portal-cal-scope-btn active" id="portalCalScopeAll" data-scope="all">All Campus Availability</button>
              <button type="button" class="portal-cal-scope-btn" id="portalCalScopeMine" data-scope="mine">My Bookings Only</button>
            </div>
          </div>

          <div class="calendar-legend" id="portalCalendarLegend" aria-label="Facility color legend" style="margin-bottom:var(--space-md);"></div>
          <div id="portalCalendar"></div>
        </div>
      </section>

      <!-- TAB 3: PROFILE & PASSWORD -->
      <section id="portalProfilePanel" role="tabpanel" aria-labelledby="portalTabProfile" style="display:none;">
        <div class="portal-profile-grid">
          <!-- Saved Profile Card -->
          <div class="form-card" style="max-width:none; margin:0;">
            <h2 style="margin-bottom:4px;">Saved Requester Profile</h2>
            <p class="form-subtitle">These details automatically pre-fill and unlock Express Repeat Booking whenever you request another facility.</p>

            <div class="portal-feedback-banner" id="portalProfileFeedback" role="status" aria-live="polite"></div>

            <form id="portalProfileForm" novalidate>
              <div class="form-grid">
                <div class="form-group">
                  <label for="profEmail">Account Email</label>
                  <input type="email" id="profEmail" readonly style="background:var(--off-white); color:var(--gray-500); cursor:not-allowed;">
                </div>
                <div class="form-group">
                  <label for="profType">Account Type</label>
                  <input type="text" id="profType" readonly style="background:var(--off-white); color:var(--gray-500); cursor:not-allowed;">
                </div>

                <div class="form-group full-width">
                  <label class="form-section-title">Full Name</label>
                  <div class="name-grid">
                    <div class="form-group">
                      <label for="profFirstName">First Name <span class="required">*</span></label>
                      <input type="text" id="profFirstName" class="input-uppercase" autocapitalize="characters" required>
                    </div>
                    <div class="form-group">
                      <label for="profLastName">Last Name <span class="required">*</span></label>
                      <input type="text" id="profLastName" class="input-uppercase" autocapitalize="characters" required>
                    </div>
                    <div class="form-group">
                      <label for="profMiddleInitial">Middle Initial</label>
                      <input type="text" id="profMiddleInitial" class="input-uppercase" autocapitalize="characters" maxlength="5" placeholder="N/A">
                    </div>
                  </div>
                </div>

                <div class="form-group">
                  <label for="profContact">Contact Number <span class="required">*</span></label>
                  <input type="tel" id="profContact" inputmode="numeric" pattern="09\d{9}" maxlength="11" placeholder="09171234567" required>
                </div>

                <div class="form-group">
                  <label for="profPosition">Position / Designation</label>
                  <input type="text" id="profPosition" class="input-uppercase" autocapitalize="characters" placeholder="e.g. Faculty / Coordinator">
                </div>

                <!-- Internal-only defaults -->
                <div class="form-group" id="profIntDeptGroup">
                  <label for="profDepartment">Department</label>
                  <select id="profDepartment">
                    <option value="">Select Department</option>
                    <option value="College">College</option>
                    <option value="IBED">IBED</option>
                    <option value="Non-teaching Personnel">Non-teaching Personnel</option>
                    <option value="Administration">Administration</option>
                  </select>
                </div>

                <div class="form-group" id="profIntSchoolGroup" style="display:none;">
                  <label for="profCollegeSchool">Office / School</label>
                  <select id="profCollegeSchool">
                    <option value="">Select Office / School</option>
                  </select>
                </div>

                <div class="form-group" id="profIntEmpIdGroup">
                  <label for="profEmployeeId">Employee / ID Number (Optional)</label>
                  <input type="text" id="profEmployeeId" maxlength="100" placeholder="Optional">
                </div>

                <div class="form-group" id="profIntOfficeHeadGroup">
                  <label for="profOfficeHead">Office / Department Head (Optional)</label>
                  <input type="text" id="profOfficeHead" class="input-uppercase" autocapitalize="characters" placeholder="Auto-filled by school when available">
                </div>

                <!-- External-only defaults -->
                <div class="form-group full-width" id="profExtAgencyTypeGroup" style="display:none;">
                  <label for="profAgencyType">Agency / Organization Type</label>
                  <select id="profAgencyType">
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
                  <input type="text" id="profAgencyTypeOther" maxlength="150" placeholder="e.g. Barangay Council, Homeowners Association, Alumni Chapter">
                </div>

                <div class="form-group" id="profExtAgencyNameGroup" style="display:none;">
                  <label for="profAgencyName">Agency / Organization Name</label>
                  <input type="text" id="profAgencyName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. CITY GOVERNMENT">
                </div>

                <div class="form-group" id="profExtOfficeNameGroup" style="display:none;">
                  <label for="profOfficeName">Office / Department / Division</label>
                  <input type="text" id="profOfficeName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. YOUTH OFFICE">
                </div>

                <div class="form-group full-width" id="profExtAddressGroup" style="display:none;">
                  <label for="profAddress">Office / Organization Address</label>
                  <input type="text" id="profAddress" placeholder="e.g. 123 Fortich St., Brgy. 1, Malaybalay City, Bukidnon">
                  <small style="display:block; margin-top:4px; font-size:0.76rem; color:var(--gray-400);">Saved as your default address for express External bookings.</small>
                </div>
              </div>

              <div class="form-actions" style="margin-top:var(--space-lg);">
                <button type="submit" class="btn btn-primary" id="portalSaveProfileBtn">Save Profile Changes</button>
              </div>
            </form>
          </div>

          <!-- Change Password Card -->
          <div class="form-card" style="max-width:none; margin:0;">
            <h2 style="margin-bottom:4px;">Change Password</h2>
            <p class="form-subtitle">Use at least 8 characters including letters and numbers.</p>

            <div class="portal-feedback-banner" id="portalPasswordFeedback" role="status" aria-live="polite"></div>

            <form id="portalPasswordForm" novalidate>
              <div class="form-grid" style="grid-template-columns:1fr; gap:var(--space-md);">
                <div class="form-group">
                  <label for="profCurrentPassword">Current Password <span class="required">*</span></label>
                  <input type="password" id="profCurrentPassword" autocomplete="current-password" required>
                </div>
                <div class="form-group">
                  <label for="profNewPassword">New Password <span class="required">*</span></label>
                  <input type="password" id="profNewPassword" autocomplete="new-password" placeholder="Min. 8 chars with letter &amp; digit" required>
                </div>
                <div class="form-group">
                  <label for="profConfirmPassword">Confirm New Password <span class="required">*</span></label>
                  <input type="password" id="profConfirmPassword" autocomplete="new-password" required>
                </div>
              </div>
              <div class="form-actions" style="margin-top:var(--space-lg);">
                <button type="submit" class="btn btn-primary" id="portalSavePasswordBtn" style="width:100%; justify-content:center;">
                  Update Password
                </button>
              </div>
            </form>
          </div>
        </div>
      </section>
    </div>
  </main>

  <!-- Registration Successful & Email Verification Modal -->
  <div class="modal-overlay" id="regSuccessModal" role="dialog" aria-modal="true" aria-labelledby="regSuccessTitle">
    <div class="modal reg-success-modal">
      <div class="reg-success-icon" aria-hidden="true">
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
      </div>
      <h2 id="regSuccessTitle">Registration Successful!</h2>
      <p id="regSuccessMessage">We sent an email verification link to your inbox. Please verify your email address before signing in.</p>
      <div class="reg-success-email" id="regSuccessEmail">—</div>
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
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <p class="date-avail-subtitle">Select an available facility to jump straight to an express booking for this date.</p>
      <div id="dateAvailContent"></div>
    </div>
  </div>

  <!-- ============================================================
       FOOTER
       ============================================================ -->
  <footer class="footer">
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
      </div>
    </div>
  </footer>

  <!-- FullCalendar 6 & jsPDF 2.5 -->
  <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
  <!-- Compiled Portal Bundle -->
  <script src="{{ asset('dist/portal.min.js?v=3') }}"></script>
</body>
</html>
