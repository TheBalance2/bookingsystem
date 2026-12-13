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
  <link rel="stylesheet" href="{{ asset('dist/booking.min.css?v=32') }}">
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
              <div style="display:flex; justify-content:space-between; align-items:center;">
                <label for="reqLoginPassword" style="margin-bottom:0;">Password <span class="required">*</span></label>
                <button type="button" class="id-inline-link-btn" id="reqToggleLoginPwdBtn">Show</button>
              </div>
              <input type="password" id="reqLoginPassword" autocomplete="current-password" placeholder="Enter your password" required>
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
              <input type="password" id="reqRegPassword" autocomplete="new-password" minlength="8" placeholder="Min. 8 chars (letter &amp; number)" required>
              <small style="display:block; margin-top:4px; font-size:0.76rem; color:var(--gray-400);">At least 8 characters with at least one letter and one number.</small>
            </div>

            <div class="form-group">
              <label for="reqRegPasswordConfirm">Confirm Password <span class="required">*</span></label>
              <input type="password" id="reqRegPasswordConfirm" autocomplete="new-password" minlength="8" placeholder="Re-enter password" required>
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

  <!-- ============================================================
       INTERNAL USER FORM
       ============================================================ -->
  <div class="container">
    <div class="form-card" id="internalForm" style="display:none;">
      <h2>Internal User Reservation</h2>
      <p class="form-subtitle">For Faculty, Staff, and Department Heads of San Isidro College</p>

      <form id="internalBookingForm" novalidate>
        <!-- Express Repeat-Booking Saved Profile Summary (Internal) -->
        <div class="saved-profile-card" id="intSavedProfileCard" style="display:none;">
          <div class="saved-profile-copy">
            <span class="saved-profile-badge">&#10003; Using Your Saved Profile</span>
            <div class="saved-profile-summary" id="intSavedProfileSummary">&mdash;</div>
            <small class="saved-profile-hint">Jump straight to Facility / Vehicle, Schedule, and Purpose below — no need to re-type your personal details.</small>
          </div>
          <button type="button" class="btn btn-outline btn-sm" id="intToggleProfileEditBtn" aria-expanded="false" aria-controls="intProfileFieldsWrap">Edit Details</button>
        </div>

        <div class="form-grid">
          <div class="form-grid full-width profile-fields-wrap" id="intProfileFieldsWrap">
          <!-- I & II.1 Name of Requesting Personnel -->
          <div class="form-group full-width">
            <label class="form-section-title">Name of Requesting Personnel</label>
            <div class="name-grid">
              <div class="form-group">
                <label for="intFirstName">First Name <span class="required">*</span></label>
                <input type="text" id="intFirstName" name="firstName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. JUAN" required>
                <span class="error-message" id="intFirstNameError">Please enter requesting personnel's first name</span>
              </div>
              <div class="form-group">
                <label for="intLastName">Last Name <span class="required">*</span></label>
                <input type="text" id="intLastName" name="lastName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. DELA CRUZ" required>
                <span class="error-message" id="intLastNameError">Please enter requesting personnel's last name</span>
              </div>
              <div class="form-group">
                <label for="intMiddleInitial">Middle Initial</label>
                <input type="text" id="intMiddleInitial" name="middleInitial" class="input-uppercase" autocapitalize="characters" placeholder="Optional (defaults to N/A)" maxlength="5">
                <span class="error-message" id="intMiddleInitialError">Please enter middle initial</span>
              </div>
            </div>
          </div>

          <!-- II.2 Department -->
          <div class="form-group">
            <label for="intDepartment">Department <span class="required">*</span></label>
            <select id="intDepartment" name="department" required>
              <option value="">Select Department</option>
              <option value="College">College</option>
              <option value="IBED">IBED</option>
              <option value="Non-teaching Personnel">Non-teaching Personnel</option>
              <option value="Administration">Administration</option>
            </select>
            <span class="error-message" id="intDepartmentError">Please select your department</span>
          </div>

          <!-- Conditional Office / School (Appears for any selected Department category) -->
          <div class="form-group" id="intCollegeSchoolGroup" style="display: none;">
            <label for="intCollegeSchool">Office / School <span class="required">*</span></label>
            <select id="intCollegeSchool" name="collegeSchool">
              <option value="">Select Office / School</option>
            </select>
            <span class="error-message" id="intCollegeSchoolError">Please select your office or school</span>
          </div>

          <!-- II.3 Position / Designation -->
          <div class="form-group">
            <label for="intPosition">Position / Designation <span class="required">*</span></label>
            <input type="text" id="intPosition" name="position" class="input-uppercase" autocapitalize="characters" placeholder="e.g. Faculty / Dean / Office Staff" required>
            <span class="error-message" id="intPositionError">Please enter your position or designation</span>
          </div>

          <!-- II.4 Contact Number -->
          <div class="form-group">
            <label for="intContact">Contact Number <span class="required">*</span></label>
            <input type="tel" id="intContact" name="contactNumber" placeholder="e.g. 09171234567" inputmode="numeric" pattern="09\d{9}" maxlength="11" required>
            <span class="error-message" id="intContactError">Contact number must be 11 digits starting with 09 (e.g. 09171234567)</span>
          </div>

          <!-- II.5 Email Address -->
          <div class="form-group">
            <label for="intEmail">Email Address <span class="required">*</span></label>
            <input type="email" id="intEmail" name="email" placeholder="e.g. jdelacruz@sic.edu.ph or @gmail.com" readonly style="background:var(--off-white); color:var(--gray-500); cursor:not-allowed;" required>
            <small style="display:block; margin-top:4px; font-size:0.76rem; color:var(--gray-400);">Bound to your signed-in requester account (accepted domains: <strong>@sic.edu.ph</strong> or <strong>@gmail.com</strong> in production).</small>
            <span class="error-message" id="intEmailError">Please enter a valid @sic.edu.ph or @gmail.com email address</span>
          </div>

          <!-- II.6 Office / Organization Address (Auto-filled for Internal) -->
          <div class="form-group">
            <label for="intAddress">Office / Organization Address</label>
            <input type="text" id="intAddress" name="address" value="San Isidro College Impalambong Malaybalay City Bukidnon" readonly style="background:var(--off-white); color:var(--gray-500); cursor:not-allowed;">
          </div>
          </div><!-- /#intProfileFieldsWrap -->

          <!-- III.1 & III.2 Facility / Vehicle Requested -->
          <div class="form-group">
            <label for="intFacility">Facility / Vehicle Requested <span class="required">*</span></label>
            <select id="intFacility" name="facility" required>
              <option value="">Select Facility or Vehicle</option>
              <option value="Vehicle">Vehicle</option>
            </select>
            <span class="error-message" id="intFacilityError">Please select a facility or a vehicle</span>
          </div>

          <!-- Conditional Classroom Selection -->
          <div class="form-group" id="intClassroomGroup" style="display:none;">
            <label for="intClassroom">Select Classroom <span class="required">*</span></label>
            <select id="intClassroom" name="classroom">
              <option value="">Select Classroom</option>
            </select>
            <span class="error-message" id="intClassroomError">Please select a classroom</span>
          </div>

          <!-- Vehicle (shown only when "Vehicle" is chosen in the Facility dropdown) -->
          <div class="form-group full-width vehicle-field" id="intVehicleGroup" style="display:none;">
            <label>Vehicle Requested <span class="required">*</span></label>
            <p class="form-subtitle" style="margin-bottom:var(--space-sm);">Select one or more vehicles.</p>
            <div class="equipment-grid" id="vehicleOptions">
              <!-- Vehicles are loaded dynamically -->
            </div>
            <span class="error-message" id="intFacilityVehicleError">Please select at least one vehicle</span>
          </div>

          <!-- Vehicle Destination -->
          <div class="form-group full-width vehicle-field" id="intDestinationGroup" style="display:none;">
            <label for="intDestination">Destination <span class="required">*</span></label>
            <input type="text" id="intDestination" name="destination" placeholder="e.g. Cagayan de Oro City">
            <span class="error-message" id="intDestinationError">Please enter the destination</span>
          </div>

          <!-- III.3 Purpose and Schedule -->
          <div class="form-group full-width">
            <label for="intPurpose">Purpose of Activity <span class="required">*</span></label>
            <textarea id="intPurpose" name="purpose" placeholder="Describe the purpose of activity..." required></textarea>
            <span class="error-message" id="intPurposeError">Please describe the purpose of activity</span>
          </div>

          <!-- Start Date -->
          <div class="form-group">
            <label for="intStartDate">Start Date <span class="required">*</span></label>
            <input type="date" id="intStartDate" name="startDate" required>
            <span class="error-message" id="intStartDateError">Please select a start date at least 3 days in the future</span>
          </div>

          <!-- End Date -->
          <div class="form-group">
            <label for="intEndDate">End Date <span class="required">*</span></label>
            <input type="date" id="intEndDate" name="endDate" required>
            <span class="error-message" id="intEndDateError">End date must be on or after the start date</span>
          </div>

          <!-- Start Time -->
          <div class="form-group">
            <label for="intStartTime">Start Time <span class="required">*</span></label>
            <input type="time" id="intStartTime" name="startTime" required>
            <span class="error-message" id="intStartTimeError">Please select a start time</span>
          </div>

          <!-- End Time -->
          <div class="form-group">
            <label for="intEndTime">End Time <span class="required">*</span></label>
            <input type="time" id="intEndTime" name="endTime" required>
            <span class="error-message" id="intEndTimeError">For same-day bookings, end time must be after start time</span>
          </div>

          <!-- Number of Participants -->
          <div class="form-group">
            <label for="intNumPersons">Number of Participants <span class="required">*</span></label>
            <input type="text" id="intNumPersons" name="numPersons" class="digits-only" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="off" placeholder="e.g. 50" required>
            <span class="error-message" id="intNumPersonsError">Please enter the number of participants</span>
          </div>

          <!-- III.4 Equipment Needed -->
          <div class="form-group full-width">
            <label>Equipment Needed (optional)</label>
            <div class="equipment-grid" id="intEquipmentOptions">
              <!-- Equipments are loaded dynamically -->
            </div>
          </div>

          <!-- Other Considerations -->
          <div class="form-group full-width">
            <label for="intConsiderations">Other Considerations</label>
            <textarea id="intConsiderations" name="considerations" placeholder="Any other details or requests..."></textarea>
          </div>
        </div>

        <!-- Conflict Warning -->
        <div class="conflict-warning" id="intConflictWarning">
          <span id="intConflictText">This facility may have a scheduling conflict for the selected date and time.</span>
        </div>

        <!-- Rate Limit Alert (NFR-02) -->
        <div class="rate-limit-banner" id="intRateLimitBanner" role="alert" aria-live="assertive">
          <strong class="rate-limit-title">Submission Limit Reached</strong>
          <span id="intRateLimitText"></span>
        </div>

        <!-- Actions -->
        <div class="form-actions">
          <button type="reset" class="btn btn-outline">Clear Form</button>
          <button type="submit" class="btn btn-primary" id="intSubmitBtn">
            Submit Reservation
          </button>
        </div>
      </form>
    </div>

    <!-- ============================================================
         EXTERNAL USER FORM
         ============================================================ -->
    <div class="form-card" id="externalForm" style="display:none;">
      <h2>External User Reservation</h2>
      <p class="form-subtitle">For organizations, visitors, and external clients outside of San Isidro College</p>

      <form id="externalBookingForm" novalidate>
        <!-- Express Repeat-Booking Saved Profile Summary (External) -->
        <div class="saved-profile-card" id="extSavedProfileCard" style="display:none;">
          <div class="saved-profile-copy">
            <span class="saved-profile-badge">&#10003; Using Your Saved Profile</span>
            <div class="saved-profile-summary" id="extSavedProfileSummary">&mdash;</div>
            <small class="saved-profile-hint">Your saved identity, organization, and address are ready — just select a facility, date, time, purpose, and Letter of Intent PDF below.</small>
          </div>
          <button type="button" class="btn btn-outline btn-sm" id="extToggleProfileEditBtn" aria-expanded="false" aria-controls="extProfileFieldsWrap">Edit Details</button>
        </div>

        <div class="form-grid">
          <div class="form-grid full-width profile-fields-wrap" id="extProfileFieldsWrap">
          <!-- II.1 Name of Requesting Personnel -->
          <div class="form-group full-width">
            <label class="form-section-title">Name of Requesting Personnel</label>
            <div class="name-grid">
              <div class="form-group">
                <label for="extFirstName">First Name <span class="required">*</span></label>
                <input type="text" id="extFirstName" name="firstName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. JUAN" required>
                <span class="error-message" id="extFirstNameError">Please enter requesting personnel's first name</span>
              </div>
              <div class="form-group">
                <label for="extLastName">Last Name <span class="required">*</span></label>
                <input type="text" id="extLastName" name="lastName" class="input-uppercase" autocapitalize="characters" placeholder="e.g. DELA CRUZ" required>
                <span class="error-message" id="extLastNameError">Please enter requesting personnel's last name</span>
              </div>
              <div class="form-group">
                <label for="extMiddleInitial">Middle Initial</label>
                <input type="text" id="extMiddleInitial" name="middleInitial" class="input-uppercase" autocapitalize="characters" placeholder="Optional (defaults to N/A)" maxlength="5">
                <span class="error-message" id="extMiddleInitialError">Please enter middle initial</span>
              </div>
            </div>
          </div>

          <!-- II.2 Department / Office / Organization -->
          <div class="form-group full-width" id="extAgencyBlock">
            <label class="form-section-title">Department / Office / Organization</label>
            <div class="agency-grid">
              <!-- Agency / Organization Type -->
              <div class="form-group agency-type-group">
                <label for="extAgencyType">Agency / Organization Type <span class="required">*</span></label>
                <select id="extAgencyType" name="agencyType" required>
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
                  <optgroup label="Private & Non-Government Sector">
                    <option value="Private Corporation / Business">Private Corporation / Commercial Enterprise</option>
                    <option value="Private Educational Institution">Private Educational Institution / School</option>
                    <option value="Non-Government Organization (NGO) / Foundation">Non-Government Organization (NGO) / Foundation</option>
                    <option value="Religious / Faith-Based Organization">Religious / Faith-Based Organization / Parish</option>
                    <option value="Cooperative / Credit Union">Cooperative / Credit Union (CDA Registered)</option>
                    <option value="Civic / Professional Association">Civic / Professional Association (Rotary, IBP, etc.)</option>
                    <option value="Other Private Organization">Other Private Entity</option>
                  </optgroup>
                </select>
                <span class="error-message" id="extAgencyTypeError">Please select the agency or organization type</span>
              </div>

              <!-- Conditional "Other" specification -->
              <div class="form-group full-width" id="extAgencyTypeOtherGroup" style="display:none;">
                <label for="extAgencyTypeOther">Please Specify Type <span class="required">*</span></label>
                <input type="text" id="extAgencyTypeOther" name="agencyTypeOther" placeholder="Specify your organization type">
                <span class="error-message" id="extAgencyTypeOtherError">Please specify the organization type</span>
              </div>

              <!-- Agency Name -->
              <div class="form-group">
                <label for="extAgencyName">Agency / Organization Name</label>
                <input type="text" id="extAgencyName" name="agencyName" class="input-uppercase" autocapitalize="characters" placeholder="Optional (defaults to N/A)">
                <span class="error-message" id="extAgencyNameError">Please enter the agency or organization name</span>
              </div>

              <!-- Office / Department Name -->
              <div class="form-group">
                <label for="extOfficeName">Office / Department / Division</label>
                <input type="text" id="extOfficeName" name="officeName" class="input-uppercase" autocapitalize="characters" placeholder="Optional (defaults to N/A)">
                <span class="error-message" id="extOfficeNameError">Please enter your office or department name</span>
              </div>
            </div>
          </div>

          <!-- II.3 Position / Designation -->
          <div class="form-group">
            <label for="extPosition">Position / Designation</label>
            <input type="text" id="extPosition" name="position" class="input-uppercase" autocapitalize="characters" placeholder="Optional (defaults to N/A)">
            <span class="error-message" id="extPositionError">Please enter your position or designation</span>
          </div>

          <!-- II.4 Contact Number -->
          <div class="form-group">
            <label for="extContact">Contact Number <span class="required">*</span></label>
            <input type="tel" id="extContact" name="contactNumber" placeholder="e.g. 09171234567" inputmode="numeric" pattern="09\d{9}" maxlength="11" required>
            <span class="error-message" id="extContactError">Contact number must be 11 digits starting with 09 (e.g. 09171234567)</span>
          </div>

          <!-- II.5 Email Address -->
          <div class="form-group full-width">
            <label for="extEmail">Email Address <span class="required">*</span></label>
            <input type="email" id="extEmail" name="email" placeholder="e.g. contact@org.com" readonly style="background:var(--off-white); color:var(--gray-500); cursor:not-allowed;" required>
            <small style="display:block; margin-top:4px; font-size:0.76rem; color:var(--gray-400);">Bound to your signed-in requester account.</small>
            <span class="error-message" id="extEmailError">Please enter a valid email address</span>
          </div>

          <!-- II.6 Office / Organization Address (Philippines — Region > Province > City/Municipality > Barangay > Street) -->
          <div class="form-group full-width" id="extAddressBlock">
            <label class="form-section-title">Office / Organization Address</label>
            <div class="address-grid">
              <div class="form-group">
                <label for="extRegion">Region <span class="required">*</span></label>
                <select id="extRegion" name="region" required>
                  <option value="">Loading regions...</option>
                </select>
                <span class="error-message" id="extRegionError">Please select a region</span>
              </div>
              <div class="form-group" id="extProvinceGroup">
                <label for="extProvince">Province <span class="required">*</span></label>
                <select id="extProvince" name="province" required disabled>
                  <option value="">Select Province</option>
                </select>
                <span class="error-message" id="extProvinceError">Please select a province</span>
              </div>
              <div class="form-group">
                <label for="extCity">City / Municipality <span class="required">*</span></label>
                <select id="extCity" name="city" required disabled>
                  <option value="">Select City / Municipality</option>
                </select>
                <span class="error-message" id="extCityError">Please select a city or municipality</span>
              </div>
              <div class="form-group">
                <label for="extBarangay">Barangay <span class="required">*</span></label>
                <select id="extBarangay" name="barangay" required disabled>
                  <option value="">Select Barangay</option>
                </select>
                <input type="text" id="extBarangayText" placeholder="Type your barangay" style="display:none;">
                <span class="error-message" id="extBarangayError">Please select a barangay</span>
              </div>
              <div class="form-group address-street">
                <label for="extStreet">Street / House No. / Building <span class="required">*</span></label>
                <input type="text" id="extStreet" name="street" placeholder="e.g. 123 Fortich St., Purok 4" required>
                <span class="error-message" id="extStreetError">Please enter your street / house no.</span>
              </div>
            </div>
            <!-- Fallback when the address service cannot be reached -->
            <div class="form-group" id="extAddressManualGroup" style="display:none;">
              <p class="form-subtitle" style="margin-bottom:var(--space-sm);">The address list could not be loaded. Please type your complete address.</p>
              <input type="text" id="extAddress" name="address" placeholder="e.g. 123 Fortich St., Brgy. Sumpong, Malaybalay City">
              <span class="error-message" id="extAddressError">Please enter your address</span>
            </div>
          </div>
          </div><!-- /#extProfileFieldsWrap -->

          <!-- III.1 Facility Requested -->
          <div class="form-group">
            <label for="extFacility">Facility Requested <span class="required">*</span></label>
            <select id="extFacility" name="facility" required>
              <option value="">Select Facility</option>
            </select>
            <span class="error-message" id="extFacilityError">Please select a facility</span>
          </div>

          <!-- Conditional Classroom Selection -->
          <div class="form-group" id="extClassroomGroup" style="display:none;">
            <label for="extClassroom">Select Classroom <span class="required">*</span></label>
            <select id="extClassroom" name="classroom">
              <option value="">Select Classroom</option>
            </select>
            <span class="error-message" id="extClassroomError">Please select a classroom</span>
          </div>

          <!-- III.3 Purpose and Schedule -->
          <div class="form-group full-width">
            <label for="extPurpose">Purpose of Activity <span class="required">*</span></label>
            <textarea id="extPurpose" name="purpose" placeholder="Describe the purpose of activity..." required></textarea>
            <span class="error-message" id="extPurposeError">Please describe the purpose of activity</span>
          </div>

          <!-- Start Date -->
          <div class="form-group">
            <label for="extStartDate">Start Date <span class="required">*</span></label>
            <input type="date" id="extStartDate" name="startDate" required>
            <span class="error-message" id="extStartDateError">Please select a start date at least 3 days in the future</span>
          </div>

          <!-- End Date -->
          <div class="form-group">
            <label for="extEndDate">End Date <span class="required">*</span></label>
            <input type="date" id="extEndDate" name="endDate" required>
            <span class="error-message" id="extEndDateError">End date must be on or after the start date</span>
          </div>

          <!-- Start Time -->
          <div class="form-group">
            <label for="extStartTime">Start Time <span class="required">*</span></label>
            <input type="time" id="extStartTime" name="startTime" required>
            <span class="error-message" id="extStartTimeError">Please select a start time</span>
          </div>

          <!-- End Time -->
          <div class="form-group">
            <label for="extEndTime">End Time <span class="required">*</span></label>
            <input type="time" id="extEndTime" name="endTime" required>
            <span class="error-message" id="extEndTimeError">For same-day bookings, end time must be after start time</span>
          </div>

          <!-- Number of Participants -->
          <div class="form-group">
            <label for="extNumPersons">Number of Participants <span class="required">*</span></label>
            <input type="text" id="extNumPersons" name="numPersons" class="digits-only" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="off" placeholder="e.g. 50" required>
            <span class="error-message" id="extNumPersonsError">Please enter the number of participants</span>
          </div>

          <!-- III.4 Equipment Needed -->
          <div class="form-group full-width">
            <label>Equipment Needed (optional)</label>
            <div class="equipment-grid" id="extEquipmentOptions">
              <!-- Equipments are loaded dynamically -->
            </div>
          </div>

          <!-- Other Equipment/Resources -->
          <div class="form-group full-width">
            <label for="extOtherEquipment">Other Equipment / Resources Needed</label>
            <textarea id="extOtherEquipment" name="otherEquipment" placeholder="List any other equipment or resources needed..."></textarea>
          </div>

          <!-- Other Considerations -->
          <div class="form-group full-width">
            <label for="extConsiderations">Other Considerations</label>
            <textarea id="extConsiderations" name="considerations" placeholder="Any other details or requests..."></textarea>
          </div>

          <!-- Letter of Intent (PDF) -->
          <div class="form-group full-width loi-section" id="extLoiGroup">
            <div class="loi-section-header">
              <div>
                <label for="extLoiFileInput" class="loi-section-title">
                  Letter of Intent (PDF Format) <span class="required">*</span>
                </label>
                <p class="loi-section-subtitle">Required for External Facility Reservation Review</p>
              </div>
              <span class="loi-pdf-badge">PDF ONLY (.pdf)</span>
            </div>

            <div class="loi-note-box" role="note">
              <div class="loi-note-title">Important Submission Notes:</div>
              <ul class="loi-note-list">
                <li><strong>Online Review (PDF Format Required):</strong> You must upload a clear copy of your signed <strong>Letter of Intent in PDF format (<code>.pdf</code>)</strong> below so the <strong>Facility-In-Charge</strong> can inspect and verify your request in the portal.</li>
                <li><strong>Personal Submission of Original Copy:</strong> Uploading the PDF here does not replace the physical requirement—you must still personally submit the <strong>original Letter of Intent</strong> along with <strong>four (4) printed copies</strong> of the generated Request Form to the Business Office.</li>
              </ul>
            </div>

            <div class="receipt-file-upload loi-file-upload" id="extLoiDropZone" tabindex="0" role="button" aria-label="Upload Letter of Intent in PDF format">
              <input type="file" id="extLoiFileInput" accept=".pdf,application/pdf" style="display:none;">
              <div class="upload-icon" aria-hidden="true">&#128196;</div>
              <div class="upload-text"><strong>Click to upload Letter of Intent (PDF)</strong> or drag &amp; drop here</div>
              <div class="upload-text" style="font-size:0.78rem; margin-top:4px;">strictly <strong>.PDF format only</strong> (Max 5 MB)</div>
              <div class="loi-file-selected" id="extLoiFileSelected" style="display:none;">
                <span class="receipt-file-name" id="extLoiFileName"></span>
                <button type="button" class="loi-remove-btn" id="extLoiRemoveBtn" aria-label="Remove selected PDF file">Remove PDF</button>
              </div>
            </div>
            <div class="error-message" id="extLoiFileError">Please upload your Letter of Intent in PDF format (.pdf).</div>
          </div>
        </div>

        <!-- Conflict Warning -->
        <div class="conflict-warning" id="extConflictWarning">
          <span id="extConflictText">This facility may have a scheduling conflict for the selected date and time.</span>
        </div>

        <!-- Rate Limit Alert (NFR-02) -->
        <div class="rate-limit-banner" id="extRateLimitBanner" role="alert" aria-live="assertive">
          <strong class="rate-limit-title">Submission Limit Reached</strong>
          <span id="extRateLimitText"></span>
        </div>

        <!-- Actions -->
        <div class="form-actions">
          <button type="reset" class="btn btn-outline">Clear Form</button>
          <button type="submit" class="btn btn-primary" id="extSubmitBtn">
            Submit Reservation
          </button>
        </div>
      </form>
    </div>

    <!-- ============================================================
         UPLOAD PAYMENT RECEIPT (External Users — Separate Tab)
         ============================================================ -->
    <div class="receipt-upload-section" id="receiptUploadSection" style="display:none;">
      <div class="receipt-upload-card">
        <h2>External User — Upload Payment Receipt</h2>
        <p class="form-subtitle">Already submitted an External Reservation and paid at the Business Office? Enter your Reference ID and Email below to upload your Official Payment Receipt.</p>

        <div class="receipt-steps">
          <div class="receipt-step">
            <div class="step-number">1</div>
            <div class="step-text">
              <strong>Submit Booking</strong>
              Fill out the external booking form above.
            </div>
          </div>
          <div class="receipt-step">
            <div class="step-number">2</div>
            <div class="step-text">
              <strong>Pay at Business Office</strong>
              Print the PDF and present it to the Business Office.
            </div>
          </div>
          <div class="receipt-step">
            <div class="step-number">3</div>
            <div class="step-text">
              <strong>Upload Receipt</strong>
              Upload the receipt you received from the Business Office.
            </div>
          </div>
        </div>

        <form id="receiptUploadForm" novalidate>
          <div class="form-grid">
            <div class="form-group">
              <label for="receiptRefId">Reference ID <span class="required">*</span></label>
              <input type="text" id="receiptRefId" name="referenceId" spellcheck="false" class="input-uppercase" autocapitalize="characters" placeholder="e.g. SIC-2026-001" required>
              <span class="error-message" id="receiptRefIdError">Please enter your booking Reference ID</span>
            </div>
            <div class="form-group">
              <label for="receiptEmail">Email Address <span class="required">*</span></label>
              <input type="email" id="receiptEmail" name="email" spellcheck="false" placeholder="e.g. contact@org.com" readonly style="background:var(--off-white); color:var(--gray-500); cursor:not-allowed;" required>
              <span class="error-message" id="receiptEmailError">Please enter the email used during booking</span>
            </div>
            <div class="form-group full-width">
              <label for="receiptFileInput">Payment Receipt <span class="required">*</span></label>
              <div class="receipt-file-upload" id="receiptDropZone" role="button" tabindex="0" aria-label="Upload payment receipt image" onclick="document.getElementById('receiptFileInput').click()" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();document.getElementById('receiptFileInput').click();}">
                <div class="upload-icon" aria-hidden="true">&#128196;</div>
                <p class="upload-text"><strong>Click to upload</strong> or drag &amp; drop your receipt</p>
                <p style="font-size:0.78rem; color:var(--p-muted); margin-top:4px;">Supports: JPG, PNG, WebP (Max 5 MB)</p>
                <div class="receipt-file-name" id="receiptFileName" style="display:none;"></div>
              </div>
              <input type="file" id="receiptFileInput" accept="image/*" style="display:none;">
              <span class="error-message" id="receiptFileError">Please upload your payment receipt</span>
            </div>
          </div>
          <div class="form-actions">
            <button type="reset" class="btn btn-outline">Clear</button>
            <button type="submit" class="btn btn-primary" id="receiptSubmitBtn">
              Submit Receipt
            </button>
          </div>
        </form>
      </div>
    </div>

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

  <!-- ============================================================
       SUCCESS MODAL (Internal)
       ============================================================ -->
  <div class="modal-overlay" id="successModal" role="dialog" aria-modal="true" aria-labelledby="successModalTitle">
    <div class="modal">
      <h2 id="successModalTitle">Reservation Submitted</h2>
      <p>Your reservation request has been submitted and a confirmation email has been sent to your inbox.</p>
      <div class="reference-id" id="bookingRefId">&mdash;</div>
      <p style="font-size:0.84rem;color:var(--p-muted);margin-bottom:var(--space-md);">Save this reference ID for your records.</p>
      <div class="ext-success-actions">
        <p style="font-size:0.82rem; color:var(--p-muted); max-width:340px; text-align:center; line-height:1.5;">Your request is now pending review by the <strong>Facility-In-Charge</strong>. Once approved, you will receive another email with your downloadable <strong>Official Request Form (PDF)</strong>.</p>
        <div style="display:flex; gap:var(--space-sm); flex-wrap:wrap; justify-content:center; margin-top:var(--space-sm);">
          <button type="button" class="btn btn-outline" id="goToMyBookingsFromIntBtn">View My Bookings</button>
          <a href="{{ url('/') }}" class="btn btn-primary">Back to Home</a>
        </div>
      </div>
    </div>
  </div>

  <!-- ============================================================
       SUCCESS MODAL (External — with PDF download)
       ============================================================ -->
  <div class="modal-overlay" id="extSuccessModal" role="dialog" aria-modal="true" aria-labelledby="extSuccessModalTitle">
    <div class="modal">
      <h2 id="extSuccessModalTitle">Booking Submitted Successfully</h2>
      <p>Your booking request has been received. A PDF form has been generated for you.</p>
      <div class="reference-id" id="extBookingRefId">&mdash;</div>
      <p style="font-size:0.84rem;color:var(--p-muted);margin-bottom:var(--space-sm);">Save this reference ID for your records.</p>
      <div class="ext-success-actions">
        <button type="button" class="btn-download-pdf" id="downloadPdfBtn">Download Booking PDF</button>
        <p style="font-size:0.82rem; color:var(--p-muted); max-width:340px; text-align:center; line-height:1.5;">Please print and accomplish <strong>FOUR (4) COPIES</strong> of this form, attach the <strong>ORIGINAL COPY of the Letter of Intent</strong>, and present it to the <strong>Business Office</strong> for payment assessment. Once paid, return here and select the <strong>Upload Receipt</strong> tab to submit your receipt.</p>
        <div style="display:flex; gap:var(--space-sm); flex-wrap:wrap; justify-content:center; margin-top:var(--space-sm);">
          <button type="button" class="btn btn-outline" id="goToReceiptTabBtn">Go to Upload Receipt Tab</button>
          <a href="{{ url('/') }}" class="btn btn-primary">Back to Home</a>
        </div>
      </div>
    </div>
  </div>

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
       RECEIPT UPLOAD SUCCESS MODAL
       ============================================================ -->
  <div class="modal-overlay" id="receiptSuccessModal" role="dialog" aria-modal="true" aria-labelledby="receiptSuccessModalTitle">
    <div class="modal">
      <h2 id="receiptSuccessModalTitle">Receipt Uploaded</h2>
      <p>Your payment receipt has been submitted for review. The Facility-In-Charge will verify your payment and approve your booking shortly.</p>
      <p style="font-size:0.84rem;color:var(--p-muted);margin-bottom:var(--space-md);">You will receive an email notification once your booking is approved.</p>
      <div style="display:flex; gap:var(--space-sm); flex-wrap:wrap; justify-content:center;">
        <button type="button" class="btn btn-outline" id="goToMyBookingsFromReceiptBtn">View My Bookings</button>
        <a href="{{ url('/') }}" class="btn btn-primary">Back to Home</a>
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

  <script src="{{ asset('dist/booking.min.js?v=33') }}"></script>
</body>
</html>
