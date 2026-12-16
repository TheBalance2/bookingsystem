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
  <meta name="description" content="Book a facility or equipment at San Isidro College. Sign in or create a requester account to submit Internal and External reservation forms.">
  <title>Make a Reservation — San Isidro College</title>
  <link rel="icon" type="image/png" href="{{ asset('images/sic-header-logo.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <!-- Bootstrap 5 Grid & Utilities -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap-grid.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap-utilities.min.css">
  <!-- Custom Styles -->
  <link rel="stylesheet" href="{{ asset('dist/booking.min.css?v=36') }}">
</head>
<body>
  <a href="#bookingMain" class="skip-link">Skip to reservation form</a>

  <!-- ============================================================
       NAVIGATION
       ============================================================ -->
  <header>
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
          <a href="{{ url('/portal') }}" class="nav-login-btn nav-cta" id="navPortalBtn">Login</a>
        </div>
        <button type="button" class="nav-toggle" id="navToggle" aria-label="Toggle navigation" aria-expanded="false" aria-controls="navLinks">
          <span></span><span></span><span></span>
        </button>
      </div>
    </nav>
  </header>

  <main id="bookingMain">
  <!-- ============================================================
       PAGE HEADER
       ============================================================ -->
  <div class="page-header">
    <div class="container">
      <span class="section-eyebrow">Campus Reservations</span>
      <h1>Make a Reservation</h1>
      <p>Sign in with your requester account to submit facility or vehicle bookings, upload payment receipts, and track approvals.</p>
    </div>
  </div>

  <!-- ============================================================
       APPROVED PDF FORM DOWNLOAD SECTION (Shown when opened via ?form=... or ?pdf=...)
       ============================================================ -->
  <div class="container" id="emailPdfDownloadSection" style="display:none; max-width:640px; margin-top:var(--space-lg); margin-bottom:var(--space-xl);">
    <div class="form-card" style="text-align:center; padding:var(--space-xl) var(--space-lg);">
      <div style="display:inline-flex; align-items:center; gap:6px; background:rgba(22,163,74,0.12); color:#15803d; border:1px solid rgba(22,163,74,0.3); padding:5px 14px; border-radius:999px; font-size:0.78rem; font-weight:700; text-transform:uppercase; letter-spacing:0.05em; margin-bottom:var(--space-md);">
        &#10003; Approved Reservation Form
      </div>
      <h2 id="emailPdfCardTitle" style="margin-bottom:6px;">Official Request Form (PDF)</h2>
      <p id="emailPdfCardSubtitle" class="form-subtitle" style="margin-bottom:var(--space-md);">Your reservation has been approved. Click the button below to download or view your official Request for the Use of Facilities, Vehicles &amp; Equipment form.</p>

      <div class="reference-id" id="emailPdfRefId" style="margin:0 auto var(--space-md); max-width:280px;">—</div>

      <div id="emailPdfSummaryBox" style="text-align:left; background:var(--gray-50); border:1px solid var(--gray-200); border-radius:var(--radius-md); padding:14px 18px; margin-bottom:var(--space-lg); font-size:0.88rem; line-height:1.65; color:var(--navy);">
        Loading reservation form details...
      </div>

      <div style="display:flex; flex-direction:column; gap:10px; align-items:center; max-width:380px; margin:0 auto;">
        <button type="button" class="btn-download-pdf" id="emailDownloadPdfBtn" style="width:100%; justify-content:center;">
          Download Booking Form (PDF)
        </button>
        <button type="button" class="btn btn-outline" id="emailOpenPdfNewTabBtn" style="width:100%; justify-content:center;">
          View PDF Form in New Tab
        </button>
        <p id="emailPdfCopyNote" style="font-size:0.8rem; color:var(--gray-400); text-align:center; line-height:1.5; margin-top:6px;">
          Please print the required copies of this form and secure the necessary signatures before your scheduled use.
        </p>
        <a href="{{ url('/') }}" class="btn btn-primary" style="margin-top:var(--space-xs); width:100%; justify-content:center;">Back to Home</a>
      </div>
    </div>
  </div>

  <!-- ============================================================
       REQUESTER AUTH GATE (Sign In / Create Requester Account)
       ============================================================ -->
  <div class="container" id="requesterAuthGate" style="margin-top:var(--space-lg); margin-bottom:var(--space-2xl);">
    <div class="form-card requester-auth-card">
      <div class="requester-auth-header">
        <span class="requester-portal-pill">Requester Portal</span>
        <h2>Sign In to Reserve</h2>
        <p class="form-subtitle" style="margin-bottom:var(--space-md); padding-bottom:var(--space-md);">
          Sign in or register an Internal or External requester account to submit bookings, upload payment receipts, and track approvals.
        </p>
      </div>

      <div class="requester-auth-tabs" role="tablist" aria-label="Requester Authentication Mode">
        <button type="button" class="toggle-btn active" id="reqAuthTabLogin" data-auth-tab="login" role="tab" aria-selected="true">
          Sign In
        </button>
        <button type="button" class="toggle-btn" id="reqAuthTabRegister" data-auth-tab="register" role="tab" aria-selected="false">
          Create Account
        </button>
      </div>

      <div class="requester-auth-alert" id="requesterAuthAlert" role="alert" aria-live="polite" style="display:none;"></div>
      <div class="unverified-resend-wrap" id="reqUnverifiedResendWrap" style="display:none;">
        <span>Need a new verification link?</span>
        <button type="button" class="btn btn-outline btn-sm" id="reqInlineResendBtn">Resend Verification Email</button>
      </div>

      <!-- Sign In Panel -->
      <div id="reqLoginPanel">
        <form id="requesterLoginForm" novalidate>
          <div class="form-grid" style="grid-template-columns:1fr; gap:var(--space-md);">
            <div class="form-group">
              <label for="reqLoginEmail">Email Address <span class="required">*</span></label>
              <input type="email" id="reqLoginEmail" name="email" autocomplete="email" spellcheck="false" placeholder="e.g. jdelacruz@sic.edu.ph or contact@org.com" required>
            </div>
            <div class="form-group">
              <label for="reqLoginPassword">Password <span class="required">*</span></label>
              <div class="password-input-wrapper">
                <input type="password" id="reqLoginPassword" autocomplete="current-password" placeholder="Enter your password" required>
                @include('partials.password-toggle-btn', ['id' => 'reqToggleLoginPwdBtn', 'target' => 'reqLoginPassword'])
              </div>
            </div>
          </div>
          <div class="form-actions" style="margin-top:var(--space-lg);">
            <button type="submit" class="btn btn-primary" id="reqLoginSubmitBtn" style="width:100%; justify-content:center;">
              Sign In &amp; Continue
            </button>
          </div>
        </form>
        <p class="requester-staff-note">
          Administrator or Facility-In-Charge? <a href="{{ url('/admin') }}">Sign in at the Staff Portal &rarr;</a>
        </p>
      </div>

      <!-- Create Account Panel -->
      <div id="reqRegisterPanel" style="display:none;">
        <form id="requesterRegisterForm" novalidate>
          <div class="form-grid">
            <div class="form-group full-width">
              <label for="reqRegType">Account Type <span class="required">*</span></label>
              <select id="reqRegType" required>
                <option value="Internal">Internal — SIC Faculty, Staff, or Organization</option>
                <option value="External">External — Outside Agency, LGU, or Visitor</option>
              </select>
            </div>

            <div class="form-group full-width">
              <label class="form-section-title">Full Name</label>
              <div class="name-grid">
                <div class="form-group">
                  <label for="reqRegFirstName">First Name <span class="required">*</span></label>
                  <input type="text" id="reqRegFirstName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. JUAN" required>
                </div>
                <div class="form-group">
                  <label for="reqRegLastName">Last Name <span class="required">*</span></label>
                  <input type="text" id="reqRegLastName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. DELA CRUZ" required>
                </div>
                <div class="form-group">
                  <label for="reqRegMiddleInitial">Middle Initial</label>
                  <input type="text" id="reqRegMiddleInitial" class="input-uppercase" autocapitalize="characters" maxlength="5" placeholder="N/A">
                </div>
              </div>
            </div>

            <div class="form-group">
              <label for="reqRegEmail">Email Address <span class="required">*</span></label>
              <input type="email" id="reqRegEmail" name="email" autocomplete="email" spellcheck="false" placeholder="e.g. jdelacruz@sic.edu.ph" required>
              <small id="reqRegEmailHint" style="display:block; margin-top:4px; font-size:0.76rem; color:var(--gray-400);">
                Internal accounts typically use <strong>@sic.edu.ph</strong> or <strong>@gmail.com</strong>.
              </small>
            </div>

            <div class="form-group">
              <label for="reqRegContact">Contact Number <span class="required">*</span></label>
              <input type="tel" id="reqRegContact" inputmode="numeric" pattern="09\d{9}" maxlength="11" placeholder="e.g. 09171234567" required>
              <small style="display:block; margin-top:4px; font-size:0.76rem; color:var(--gray-400);">11-digit PH mobile starting with 09</small>
            </div>

            <!-- Optional Internal Defaults -->
            <div class="form-group" id="reqRegDeptGroup">
              <label for="reqRegDepartment">Department (Optional)</label>
              <select id="reqRegDepartment">
                <option value="">Select Department</option>
                <option value="College">College</option>
                <option value="IBED">IBED</option>
                <option value="Non-teaching Personnel">Non-teaching Personnel</option>
                <option value="Administration">Administration</option>
              </select>
            </div>

            <div class="form-group" id="reqRegOfficeGroup" style="display:none;">
              <label for="reqRegCollegeSchool">Office / School (Optional)</label>
              <select id="reqRegCollegeSchool">
                <option value="">Select Office / School</option>
              </select>
            </div>

            <!-- Optional External Defaults -->
            <div class="form-group" id="reqRegAgencyGroup" style="display:none;">
              <label for="reqRegAgencyName">Agency / Organization (Optional)</label>
              <input type="text" id="reqRegAgencyName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. LGU MALAYBALAY">
            </div>

            <div class="form-group" id="reqRegExtOfficeGroup" style="display:none;">
              <label for="reqRegOfficeName">Office / Division (Optional)</label>
              <input type="text" id="reqRegOfficeName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. TOURISM OFFICE">
            </div>

            <div class="form-group full-width">
              <label for="reqRegPosition">Position / Designation (Optional)</label>
              <input type="text" id="reqRegPosition" class="input-uppercase" autocapitalize="characters" placeholder="e.g. Faculty / Coordinator / Representative">
            </div>

            <div class="form-group">
              <label for="reqRegPassword">Password <span class="required">*</span></label>
              <div class="password-input-wrapper">
                <input type="password" id="reqRegPassword" autocomplete="new-password" minlength="8" placeholder="Min. 8 chars (letter &amp; number)" required>
                @include('partials.password-toggle-btn', ['target' => 'reqRegPassword'])
              </div>
              <small style="display:block; margin-top:4px; font-size:0.76rem; color:var(--gray-400);">At least 8 characters with at least one letter and one number.</small>
            </div>

            <div class="form-group">
              <label for="reqRegPasswordConfirm">Confirm Password <span class="required">*</span></label>
              <div class="password-input-wrapper">
                <input type="password" id="reqRegPasswordConfirm" autocomplete="new-password" minlength="8" placeholder="Re-enter password" required>
                @include('partials.password-toggle-btn', ['target' => 'reqRegPasswordConfirm'])
              </div>
            </div>
          </div>

          <div class="form-actions" style="margin-top:var(--space-lg);">
            <button type="submit" class="btn btn-primary" id="reqRegisterSubmitBtn" style="width:100%; justify-content:center;">
              Create Account &amp; Continue
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- ============================================================
       AUTHENTICATED REQUESTER ACCOUNT BAR
       ============================================================ -->
  <div class="container" id="requesterAccountBarWrap" style="display:none;">
    <div class="requester-account-bar" id="requesterAccountBar">
      <div class="requester-account-info">
        <span class="user-badge internal" id="reqBarTypeBadge">Internal</span>
        <div>
          <strong id="reqBarName">Requester</strong>
          <div class="requester-account-email" id="reqBarEmail">—</div>
        </div>
      </div>
      <div class="requester-account-actions">
        <a href="{{ url('/portal') }}" class="btn btn-outline btn-sm" id="reqPortalLinkBtn">My Portal</a>
        <button type="button" class="btn btn-outline btn-sm" id="reqSignOutBtn">Sign Out</button>
      </div>
    </div>
  </div>

  <!-- ============================================================
       USER TYPE TOGGLE (Authenticated Requesters Only — Role-Locked)
       ============================================================ -->
  <div class="container">
    <div class="booking-role-notice" id="bookingRoleNotice" role="status" aria-live="polite" style="display:none;"></div>
    <div class="user-type-toggle justify-content-center" id="userTypeToggle" role="tablist" aria-label="Reservation Mode" style="display:none;">
      <button type="button" class="toggle-btn active" data-type="internal" id="toggleInternal" role="tab" aria-selected="true">
        Internal User
      </button>
      <button type="button" class="toggle-btn" data-type="external" id="toggleExternal" role="tab" aria-selected="false">
        External User
      </button>
      <button type="button" class="toggle-btn" data-type="receipt" id="toggleReceipt" role="tab" aria-selected="false">
        Upload Receipt
      </button>
      <button type="button" class="toggle-btn" data-type="myBookings" id="toggleMyBookings" role="tab" aria-selected="false">
        My Bookings
      </button>
    </div>
  </div>

  <div class="container">
    @include('partials.booking-forms')
    @include('partials.booking-receipt-card')

    <!-- ============================================================
         MY BOOKINGS SECTION (Signed-In Requester's Reservations)
         ============================================================ -->
    <div class="form-card" id="myBookingsSection" style="display:none;">
      <div class="my-bookings-header">
        <div>
          <h2>My Bookings</h2>
          <p class="form-subtitle" style="margin-bottom:0; padding-bottom:0; border-bottom:none;">
            View the status of reservations submitted under your account, upload receipts, or download approved official forms.
          </p>
        </div>
        <button type="button" class="btn btn-outline btn-sm" id="refreshMyBookingsBtn">Refresh</button>
      </div>

      <div id="myBookingsBody" style="margin-top:var(--space-lg);">
        <p style="color:var(--p-muted); text-align:center; padding:var(--space-lg) 0;">Loading your reservations&hellip;</p>
      </div>
    </div>
  </div>
  </main>

  @include('partials.booking-modals', ['inPortal' => false])

  <!-- ============================================================
       REGISTRATION SUCCESSFUL & EMAIL VERIFICATION MODAL
       ============================================================ -->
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
        <p>Malaybalay City, Bukidnon</p>
      </div>
    </div>
  </footer>

  <!-- ============================================================
       SCRIPTS (jsPDF + MVC Core, Models, Services, Views, Controllers)
       ============================================================ -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>

  <script src="{{ asset('dist/booking.min.js?v=36') }}"></script>
</body>
</html>
