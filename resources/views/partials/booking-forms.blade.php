{{-- Shared Internal & External Reservation Form Cards (included by /booking and /portal) --}}
    <!-- ============================================================
         INTERNAL USER FORM
         ============================================================ -->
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
            <input type="email" id="intEmail" name="email" spellcheck="false" placeholder="e.g. jdelacruz@sic.edu.ph or @gmail.com" readonly class="input-readonly" required>
            <small class="form-hint">Bound to your signed-in requester account (accepted domains: <strong>@sic.edu.ph</strong> or <strong>@gmail.com</strong> in production).</small>
            <span class="error-message" id="intEmailError">Please enter a valid @sic.edu.ph or @gmail.com email address</span>
          </div>

          <!-- II.6 Office / Organization Address (Auto-filled for Internal) -->
          <div class="form-group">
            <label for="intAddress">Office / Organization Address</label>
            <input type="text" id="intAddress" name="address" value="San Isidro College Impalambong Malaybalay City Bukidnon" readonly class="input-readonly">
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
            <textarea id="intPurpose" name="purpose" placeholder="Describe the purpose of activity&hellip;" required></textarea>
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
            <textarea id="intConsiderations" name="considerations" placeholder="Any other details or requests&hellip;"></textarea>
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
            <small class="saved-profile-hint">Your saved identity, organization, and address are ready. Select a facility, schedule, purpose, and Letter of Intent PDF below.</small>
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
            <input type="email" id="extEmail" name="email" spellcheck="false" placeholder="e.g. contact@org.com" readonly class="input-readonly" required>
            <small class="form-hint">Bound to your signed-in requester account.</small>
            <span class="error-message" id="extEmailError">Please enter a valid email address</span>
          </div>

          <!-- II.6 Office / Organization Address -->
          <div class="form-group full-width" id="extAddressBlock">
            <label class="form-section-title">Office / Organization Address</label>
            <div class="address-grid">
              <div class="form-group">
                <label for="extRegion">Region <span class="required">*</span></label>
                <select id="extRegion" name="region" required>
                  <option value="">Loading regions&hellip;</option>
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
            <textarea id="extPurpose" name="purpose" placeholder="Describe the purpose of activity&hellip;" required></textarea>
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
            <textarea id="extOtherEquipment" name="otherEquipment" placeholder="List any other equipment or resources needed&hellip;"></textarea>
          </div>

          <!-- Other Considerations -->
          <div class="form-group full-width">
            <label for="extConsiderations">Other Considerations</label>
            <textarea id="extConsiderations" name="considerations" placeholder="Any other details or requests&hellip;"></textarea>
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
                <li><strong>Personal Submission of Original Copy:</strong> Uploading the PDF here does not replace the physical requirement. Please still submit the <strong>original Letter of Intent</strong> along with <strong>four (4) printed copies</strong> of the generated Request Form to the Business Office.</li>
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
