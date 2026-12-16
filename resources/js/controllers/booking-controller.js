/* ============================================================
   Booking Controller — San Isidro College Reservation System
   Controller Layer (js/controllers/booking-controller.js)
   Handles form toggling, schedule/input validation, conflict
   checking, booking submission, and payment receipt upload on
   booking.html.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'BookingController';
  let bookingPolicy = (window.SettingsModel && typeof SettingsModel.normalizeBookingPolicy === 'function')
    ? SettingsModel.normalizeBookingPolicy(window.SIC_BOOKING_POLICY)
    : { enforceWorkingHours: true, enforceAdvanceNotice: true, allowBackdateBooking: false };
  const VEHICLE_OPTION = BookingFormView.VEHICLE_OPTION;
  const isEmbeddedInPortal = Boolean(document.getElementById('portalDashboard'));

  // ---- DOM References ----
  const toggleBtns             = document.querySelectorAll('#userTypeToggle .toggle-btn');
  const toggleInternalBtn      = document.getElementById('toggleInternal');
  const toggleExternalBtn      = document.getElementById('toggleExternal');
  const toggleReceiptBtn       = document.getElementById('toggleReceipt');
  const bookingRoleNoticeEl    = document.getElementById('bookingRoleNotice');
  const userTypeToggleEl       = document.getElementById('userTypeToggle');
  const internalForm           = document.getElementById('internalForm');
  const externalForm           = document.getElementById('externalForm');
  const intForm                = document.getElementById('internalBookingForm');
  const extForm                = document.getElementById('externalBookingForm');
  const successModal           = document.getElementById('successModal');
  const bookingRefId           = document.getElementById('bookingRefId');
  const extSuccessModal        = document.getElementById('extSuccessModal');
  const extBookingRefId        = document.getElementById('extBookingRefId');
  const downloadPdfBtn         = document.getElementById('downloadPdfBtn');
  const downloadInternalPdfBtn = document.getElementById('downloadInternalPdfBtn');
  const receiptUploadSection   = document.getElementById('receiptUploadSection');
  const receiptForm            = document.getElementById('receiptUploadForm');
  const receiptSuccessModal    = document.getElementById('receiptSuccessModal');
  const myBookingsSection      = document.getElementById('myBookingsSection');
  const myBookingsBody         = document.getElementById('myBookingsBody');
  const refreshMyBookingsBtn   = document.getElementById('refreshMyBookingsBtn');

  // Requester Auth Gate & Account Bar DOM
  const requesterAuthGate      = document.getElementById('requesterAuthGate');
  const reqAuthTabLogin        = document.getElementById('reqAuthTabLogin');
  const reqAuthTabRegister     = document.getElementById('reqAuthTabRegister');
  const reqLoginPanel          = document.getElementById('reqLoginPanel');
  const reqRegisterPanel       = document.getElementById('reqRegisterPanel');
  const requesterAuthAlert     = document.getElementById('requesterAuthAlert');
  const requesterLoginForm     = document.getElementById('requesterLoginForm');
  const reqLoginEmail          = document.getElementById('reqLoginEmail');
  const reqLoginPassword       = document.getElementById('reqLoginPassword');
  const reqLoginSubmitBtn      = document.getElementById('reqLoginSubmitBtn');
  const requesterRegisterForm  = document.getElementById('requesterRegisterForm');
  const reqRegType             = document.getElementById('reqRegType');
  const reqRegFirstName        = document.getElementById('reqRegFirstName');
  const reqRegLastName         = document.getElementById('reqRegLastName');
  const reqRegMiddleInitial    = document.getElementById('reqRegMiddleInitial');
  const reqRegEmail            = document.getElementById('reqRegEmail');
  const reqRegEmailHint        = document.getElementById('reqRegEmailHint');
  const reqRegContact          = document.getElementById('reqRegContact');
  const reqRegDeptGroup        = document.getElementById('reqRegDeptGroup');
  const reqRegDepartment       = document.getElementById('reqRegDepartment');
  const reqRegOfficeGroup      = document.getElementById('reqRegOfficeGroup');
  const reqRegCollegeSchool    = document.getElementById('reqRegCollegeSchool');
  const reqRegAgencyGroup      = document.getElementById('reqRegAgencyGroup');
  const reqRegExtOfficeGroup   = document.getElementById('reqRegExtOfficeGroup');
  const reqRegAgencyName       = document.getElementById('reqRegAgencyName');
  const reqRegOfficeName       = document.getElementById('reqRegOfficeName');
  const reqRegPosition         = document.getElementById('reqRegPosition');
  const reqRegPassword         = document.getElementById('reqRegPassword');
  const reqRegPasswordConfirm  = document.getElementById('reqRegPasswordConfirm');
  const reqRegisterSubmitBtn   = document.getElementById('reqRegisterSubmitBtn');
  const requesterAccountBarWrap = document.getElementById('requesterAccountBarWrap');
  const reqBarTypeBadge        = document.getElementById('reqBarTypeBadge');
  const reqBarName             = document.getElementById('reqBarName');
  const reqBarEmail            = document.getElementById('reqBarEmail');
  const reqSignOutBtn          = document.getElementById('reqSignOutBtn');

  // Express Repeat-Booking Saved Profile DOM
  const intSavedProfileCard      = document.getElementById('intSavedProfileCard');
  const intSavedProfileSummary   = document.getElementById('intSavedProfileSummary');
  const intToggleProfileEditBtn  = document.getElementById('intToggleProfileEditBtn');
  const intProfileFieldsWrap     = document.getElementById('intProfileFieldsWrap');
  const extSavedProfileCard      = document.getElementById('extSavedProfileCard');
  const extSavedProfileSummary   = document.getElementById('extSavedProfileSummary');
  const extToggleProfileEditBtn  = document.getElementById('extToggleProfileEditBtn');
  const extProfileFieldsWrap     = document.getElementById('extProfileFieldsWrap');

  let currentRequester = null;
  let loadedDepartments = [];
  let activeBookingTab = 'internal';
  let userSelectedBookingTab = false;
  let userExpandedProfile = { int: false, ext: false };
  let pendingBridgeFacility = '';

  function broadcastRequesterAuthChanged(user) {
    try {
      window.dispatchEvent(new CustomEvent('sic:requester-auth-changed', {
        detail: { user, source: 'booking' }
      }));
    } catch (_) {}
  }

  // Mobile nav toggle is handled centrally by js/core/navbar.js

  // Initialize services
  EmailService.init();
  PdfService.initSignatoriesListener();
  AddressService.init(extForm);

  // ---- Strict Account-Type Booking Lock (Internal vs External) ----
  function getRequesterAccountType(requester) {
    const rp = getProfileData(requester);
    return rp && rp.requesterType === 'External' ? 'External' : 'Internal';
  }

  function getAllowedTabsForRequester(requester) {
    if (!requester) return ['internal', 'external', 'receipt', 'myBookings'];
    return getRequesterAccountType(requester) === 'External'
      ? ['external', 'receipt', 'myBookings']
      : ['internal', 'myBookings'];
  }

  function resolveAllowedTab(requestedType, requester) {
    const allowed = getAllowedTabsForRequester(requester);
    if (allowed.includes(requestedType)) return requestedType;
    return allowed[0];
  }

  function showBookingRoleNotice(message) {
    if (!bookingRoleNoticeEl) return;
    if (!message) {
      bookingRoleNoticeEl.style.display = 'none';
      bookingRoleNoticeEl.textContent = '';
      return;
    }
    bookingRoleNoticeEl.textContent = message;
    bookingRoleNoticeEl.style.display = 'block';
  }

  function applyRequesterRoleLocks(requester) {
    if (!requester) {
      [toggleInternalBtn, toggleExternalBtn, toggleReceiptBtn].forEach(btn => {
        if (!btn) return;
        btn.style.display = '';
        btn.hidden = false;
        btn.disabled = false;
      });
      showBookingRoleNotice('');
      return;
    }

    const isExternal = getRequesterAccountType(requester) === 'External';
    if (toggleInternalBtn) {
      toggleInternalBtn.style.display = isExternal ? 'none' : '';
      toggleInternalBtn.hidden = isExternal;
      toggleInternalBtn.disabled = isExternal;
    }
    if (toggleExternalBtn) {
      toggleExternalBtn.style.display = isExternal ? '' : 'none';
      toggleExternalBtn.hidden = !isExternal;
      toggleExternalBtn.disabled = !isExternal;
    }
    if (toggleReceiptBtn) {
      toggleReceiptBtn.style.display = isExternal ? '' : 'none';
      toggleReceiptBtn.hidden = !isExternal;
      toggleReceiptBtn.disabled = !isExternal;
    }
  }

  function notifyPortalBookingsDirty() {
    try {
      window.dispatchEvent(new CustomEvent('sic:portal-bookings-dirty'));
    } catch (_) {}
  }

  // ---- User Type Toggle ----
  function switchBookingTab(type, markManual = false) {
    if (isEmbeddedInPortal) {
      const isExt = currentRequester && getRequesterAccountType(currentRequester) === 'External';
      if (internalForm) internalForm.style.display = currentRequester && !isExt ? 'block' : 'none';
      if (externalForm) externalForm.style.display = currentRequester && isExt ? 'block' : 'none';
      if (receiptUploadSection) receiptUploadSection.style.display = currentRequester && isExt ? 'block' : 'none';
      activeBookingTab = isExt ? 'external' : 'internal';
      return;
    }

    const targetType = currentRequester ? resolveAllowedTab(type, currentRequester) : type;
    if (markManual) userSelectedBookingTab = true;
    activeBookingTab = targetType;

    toggleBtns.forEach(b => {
      const isMatch = b.dataset.type === targetType;
      b.classList.toggle('active', isMatch);
      b.setAttribute('aria-selected', isMatch ? 'true' : 'false');
    });

    if (internalForm) internalForm.style.display = targetType === 'internal' ? 'block' : 'none';
    if (externalForm) externalForm.style.display = targetType === 'external' ? 'block' : 'none';
    if (receiptUploadSection) receiptUploadSection.style.display = targetType === 'receipt' ? 'block' : 'none';
    if (myBookingsSection) myBookingsSection.style.display = targetType === 'myBookings' ? 'block' : 'none';

    if (targetType === 'myBookings' && currentRequester) {
      loadMyBookings();
    }
  }

  toggleBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      if (btn.disabled || btn.hidden) return;
      switchBookingTab(btn.dataset.type, true);
    });
  });

  // Escape key dismissal for all booking modals
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    [successModal, extSuccessModal, receiptSuccessModal, document.getElementById('regSuccessModal')].forEach(m => {
      if (m && m.classList.contains('visible')) {
        m.classList.remove('visible');
      }
    });
  });

  const goToReceiptTabBtn = document.getElementById('goToReceiptTabBtn');
  if (goToReceiptTabBtn) {
    goToReceiptTabBtn.addEventListener('click', () => {
      const generatedRef = extBookingRefId ? extBookingRefId.textContent.trim() : '';
      if (extSuccessModal) extSuccessModal.classList.remove('visible');
      const receiptRefInput = document.getElementById('receiptRefId');
      if (receiptRefInput && generatedRef && generatedRef !== '—') {
        receiptRefInput.value = generatedRef;
      }
      if (currentRequester) {
        const receiptEmailEl = document.getElementById('receiptEmail');
        if (receiptEmailEl) {
          receiptEmailEl.value = currentRequester.email || '';
          receiptEmailEl.readOnly = true;
        }
      }
      if (isEmbeddedInPortal && typeof window.switchPortalTab === 'function') {
        window.switchPortalTab('receipt', { ref: generatedRef && generatedRef !== '—' ? generatedRef : '' });
        return;
      }
      switchBookingTab('receipt', true);
      if (receiptUploadSection) {
        receiptUploadSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    });
  }

  const goToMyBookingsFromIntBtn = document.getElementById('goToMyBookingsFromIntBtn');
  if (goToMyBookingsFromIntBtn) {
    goToMyBookingsFromIntBtn.addEventListener('click', () => {
      if (successModal) successModal.classList.remove('visible');
      if (isEmbeddedInPortal && typeof window.switchPortalTab === 'function') {
        window.switchPortalTab('reservations');
        return;
      }
      switchBookingTab('myBookings', true);
      if (myBookingsSection) myBookingsSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }

  const goToMyBookingsFromExtBtn = document.getElementById('goToMyBookingsFromExtBtn');
  if (goToMyBookingsFromExtBtn) {
    goToMyBookingsFromExtBtn.addEventListener('click', () => {
      if (extSuccessModal) extSuccessModal.classList.remove('visible');
      if (isEmbeddedInPortal && typeof window.switchPortalTab === 'function') {
        window.switchPortalTab('reservations');
      }
    });
  }

  const goToMyBookingsFromReceiptBtn = document.getElementById('goToMyBookingsFromReceiptBtn');
  if (goToMyBookingsFromReceiptBtn) {
    goToMyBookingsFromReceiptBtn.addEventListener('click', () => {
      if (receiptSuccessModal) receiptSuccessModal.classList.remove('visible');
      if (isEmbeddedInPortal && typeof window.switchPortalTab === 'function') {
        window.switchPortalTab('reservations');
        return;
      }
      switchBookingTab('myBookings', true);
      if (myBookingsSection) myBookingsSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }

  // ---- Load Dynamic Facilities, Classrooms & Vehicles via Models ----
  let loadedFacilities = [];

  function loadFacilities() {
    FacilityModel.getActive()
      .then(activeFacilities => {
        if (activeFacilities && activeFacilities.length > 0) {
          loadedFacilities = activeFacilities;
          BookingFormView.populateFacilitySelects(activeFacilities);
          applyPrefillFacilityIfNeeded();
          if (pendingBridgeFacility) {
            applyFacilitySelection(pendingBridgeFacility);
            pendingBridgeFacility = '';
          }
        }
      })
      .catch(err => {
        Logger.warn(LAYER, 'Could not load facilities from server, using defaults:', err);
      });
  }

  function loadClassrooms() {
    if (!window.ClassroomModel) return;
    ClassroomModel.getActive()
      .then(activeClassrooms => {
        BookingFormView.populateClassroomSelects(activeClassrooms);
      })
      .catch(err => {
        Logger.warn(LAYER, 'Could not load classrooms from server:', err);
      });
  }

  function loadVehicles() {
    const fallbackVehicles = ['Toyota Grandia Van', 'KIA Utility Van'];
    VehicleModel.getActive()
      .then(activeVehicles => {
        const names = activeVehicles.map(v => v.name).filter(Boolean);
        BookingFormView.populateVehicleCheckboxes(names.length > 0 ? names : fallbackVehicles);
      })
      .catch(err => {
        Logger.warn(LAYER, 'Could not load vehicles from server, using fallback defaults:', err);
        BookingFormView.populateVehicleCheckboxes(fallbackVehicles);
      });
  }

  function loadDepartments() {
    if (!window.DepartmentModel) return;
    const handleDepts = (departments) => {
      loadedDepartments = Array.isArray(departments) ? departments : [];
      BookingFormView.setDepartmentsData(loadedDepartments);
      if (typeof populateRegOffices === 'function') populateRegOffices();
      if (currentRequester) {
        applyRequesterDepartmentDefaults(currentRequester);
      }
    };
    if (typeof DepartmentModel.listenAll === 'function') {
      DepartmentModel.listenAll(handleDepts);
    } else if (typeof DepartmentModel.getAll === 'function') {
      DepartmentModel.getAll().then(handleDepts).catch(() => {});
    }
  }

  function loadEquipments() {
    if (!window.EquipmentModel || typeof EquipmentModel.getActive !== 'function') {
      BookingFormView.populateEquipmentCheckboxes([]);
      return;
    }
    EquipmentModel.getActive()
      .then(activeEquipments => {
        BookingFormView.populateEquipmentCheckboxes(Array.isArray(activeEquipments) ? activeEquipments : []);
      })
      .catch(err => {
        Logger.warn(LAYER, 'Could not load equipments from server:', err);
        BookingFormView.populateEquipmentCheckboxes([]);
      });
  }

  function syncReceiptRefPlaceholder() {
    const receiptRefInput = document.getElementById('receiptRefId');
    if (!receiptRefInput) return;
    SettingsModel.getBookingIdConfig()
      .then(cfg => {
        if (!cfg) return;
        receiptRefInput.placeholder = `e.g. ${Utils.formatSequentialBookingId(cfg.prefix, cfg.year, 1)}`;
      })
      .catch(() => {});
  }

  loadFacilities();
  loadClassrooms();
  loadVehicles();
  loadDepartments();
  loadEquipments();
  syncReceiptRefPlaceholder();

  if (window.SettingsModel && typeof SettingsModel.listenSystemConfig === 'function') {
    SettingsModel.listenSystemConfig(cfg => {
      bookingPolicy = SettingsModel.normalizeBookingPolicy(cfg);
      applyDateRangeMinConstraints('intStartDate', 'intEndDate');
      applyDateRangeMinConstraints('extStartDate', 'extEndDate');
    });
  }

  // ---- Pre-fill from URL Query Params (?date=...&facility=...&tab=...&ref=...) ----
  const urlParams       = new URLSearchParams(window.location.search);
  const prefillDate     = urlParams.get('date');
  const prefillFacility = urlParams.get('facility');
  const prefillRef      = (urlParams.get('ref') || '').trim().toUpperCase();
  const prefillTabRaw   = (urlParams.get('tab') || urlParams.get('type') || '').toLowerCase();
  const isEmailPdfMode  = Boolean(urlParams.get('form') || urlParams.get('pdf'));
  const hasExplicitTab  = prefillTabRaw === 'receipt' || prefillTabRaw === 'external' || prefillTabRaw === 'internal' || prefillTabRaw === 'mybookings';

  if (hasExplicitTab) {
    activeBookingTab = prefillTabRaw === 'mybookings' ? 'myBookings' : prefillTabRaw;
    userSelectedBookingTab = true;
  }

  function applyPrefillReceiptRefIfNeeded() {
    if (!prefillRef) return;
    const receiptRefEl = document.getElementById('receiptRefId');
    if (receiptRefEl && !receiptRefEl.value.trim()) {
      receiptRefEl.value = prefillRef;
    }
  }

  function applyFacilitySelection(facilityName) {
    if (!facilityName) return;
    const intFacility = document.getElementById('intFacility');
    const extFacility = document.getElementById('extFacility');

    const matchedFac = loadedFacilities.find(f => f.name === facilityName);
    const vis = matchedFac ? Utils.normalizeFacilityVisibility(matchedFac.visibility) : 'both';

    if (currentRequester) {
      const reqType = getRequesterAccountType(currentRequester);
      const isVehicle = facilityName.toLowerCase() === 'vehicle';
      if (reqType === 'Internal' && vis === 'external') {
        showBookingRoleNotice(`${facilityName} is only available for External requester accounts. You are signed in with an Internal account.`);
        switchBookingTab('internal');
        return;
      }
      if (reqType === 'External' && (vis === 'internal' || isVehicle)) {
        showBookingRoleNotice(`${facilityName} is reserved for Internal SIC accounts. You are signed in with an External account.`);
        switchBookingTab('external');
        return;
      }
    }

    const targetSelect = currentRequester
      ? (getRequesterAccountType(currentRequester) === 'External' ? extFacility : intFacility)
      : null;
    const selects = targetSelect ? [targetSelect] : [intFacility, extFacility];

    selects.forEach(select => {
      if (!select) return;
      for (let i = 0; i < select.options.length; i++) {
        if (select.options[i].value === facilityName) {
          select.value = facilityName;
          break;
        }
      }
    });

    BookingFormView.updateVehicleVisibility();
    BookingFormView.updateClassroomVisibility('int');
    BookingFormView.updateClassroomVisibility('ext');
  }

  function applyPrefillFacilityIfNeeded() {
    if (!prefillFacility) return;
    applyFacilitySelection(prefillFacility);
  }

  (function prefillFromURL() {
    if (isEmailPdfMode || (!prefillDate && !prefillFacility)) return;

    if (prefillDate) {
      ['intStartDate', 'intEndDate', 'extStartDate', 'extEndDate'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = prefillDate;
      });
    }

    if (prefillFacility) {
      applyPrefillFacilityIfNeeded();
      setTimeout(applyPrefillFacilityIfNeeded, 800);
      setTimeout(applyPrefillFacilityIfNeeded, 1500);
    }

    if (currentRequester) {
      setTimeout(() => {
        const activeForm = (externalForm && externalForm.style.display !== 'none') ? externalForm : internalForm;
        if (activeForm && activeForm.style.display !== 'none') {
          activeForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      }, 350);
    }
  })();

  // ---- Schedule & Input Validation Helpers ----
  function getManilaClock() {
    try {
      const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Manila',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        hourCycle: 'h23'
      }).formatToParts(new Date());
      const map = {};
      parts.forEach(p => { if (p.type !== 'literal') map[p.type] = p.value; });
      if (map.year && map.month && map.day) {
        const rawHour = parseInt(map.hour, 10);
        return {
          todayStr: `${map.year}-${map.month}-${map.day}`,
          hour: Number.isFinite(rawHour) ? (rawHour === 24 ? 0 : rawHour) : new Date().getHours()
        };
      }
    } catch (_) {}
    const now = new Date();
    return { todayStr: Utils.getLocalDateStr(now), hour: now.getHours() };
  }

  function addDaysToYmd(ymd, days) {
    const parts = String(ymd || '').split('-').map(Number);
    if (parts.length !== 3 || parts.some(Number.isNaN)) return '';
    const dt = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2] + days));
    return `${dt.getUTCFullYear()}-${String(dt.getUTCMonth() + 1).padStart(2, '0')}-${String(dt.getUTCDate()).padStart(2, '0')}`;
  }

  function getStartDateError(dateStr) {
    if (!dateStr) return 'Please select a start date';
    if (!/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) return 'Please select a valid start date';
    const parsed = new Date(dateStr + 'T00:00:00');
    if (Number.isNaN(parsed.getTime())) return 'Please select a valid start date';

    const { todayStr } = getManilaClock();
    const minNoticeStr = addDaysToYmd(todayStr, 3);

    if (!bookingPolicy.allowBackdateBooking && dateStr < todayStr) {
      return 'Start date cannot be in the past';
    }
    if (bookingPolicy.enforceAdvanceNotice && dateStr >= todayStr && dateStr < minNoticeStr) {
      return 'Please select a start date at least 3 days in the future';
    }
    return null;
  }

  function isAllowedDate(dateStr) {
    return getStartDateError(dateStr) === null;
  }

  function validateSchedule(prefix, startDate, endDate, startTime, endTime) {
    let ok = true;
    const startDateErr = getStartDateError(startDate);
    if (startDateErr) {
      BookingFormView.showError(prefix + 'StartDateError', startDateErr);
      ok = false;
    }

    if (!endDate) {
      BookingFormView.showError(prefix + 'EndDateError', 'Please select an end date');
      ok = false;
    } else if (startDate && endDate < startDate) {
      BookingFormView.showError(prefix + 'EndDateError', 'End date must be on or after the start date');
      ok = false;
    }

    if (!startTime) {
      BookingFormView.showError(prefix + 'StartTimeError');
      ok = false;
    }

    if (!endTime) {
      BookingFormView.showError(prefix + 'EndTimeError', 'Please select an end time');
      ok = false;
    } else if (startTime && startDate && startDate === endDate && endTime <= startTime) {
      BookingFormView.showError(prefix + 'EndTimeError', 'For same-day bookings, end time must be after start time');
      ok = false;
    }
    return ok;
  }

  function getCheckedEquipment(name) {
    return Array.from(document.querySelectorAll(`input[name="${name}"]:checked`)).map(cb => cb.value);
  }

  function getEquipmentWithQuantities(name) {
    return Array.from(document.querySelectorAll(`input[name="${name}"]:checked`)).map(cb => {
      const qtyInput = cb.parentElement.querySelector('.eq-qty');
      const qty = qtyInput ? parseInt(qtyInput.value, 10) || 1 : 1;
      return { item: cb.value, qty };
    });
  }

  // Equipment quantity toggle (event delegation supports dynamically loaded checkboxes)
  document.addEventListener('change', (e) => {
    if (!e.target || !e.target.classList || !e.target.classList.contains('eq-checkbox')) return;
    const qtyInput = e.target.parentElement ? e.target.parentElement.querySelector('.eq-qty') : null;
    if (qtyInput) {
      qtyInput.style.display = e.target.checked ? 'inline-block' : 'none';
    }
  });

  // ---- Date Range Linking & Conflict Checking ----
  function getEffectiveStartMinDateStr() {
    if (bookingPolicy.allowBackdateBooking) return '';
    const { todayStr } = getManilaClock();
    return bookingPolicy.enforceAdvanceNotice ? addDaysToYmd(todayStr, 3) : todayStr;
  }

  function applyDateRangeMinConstraints(startId, endId) {
    const startEl = document.getElementById(startId);
    const endEl   = document.getElementById(endId);
    if (!startEl || !endEl) return;

    const minStartStr = getEffectiveStartMinDateStr();
    if (!minStartStr) {
      startEl.removeAttribute('min');
      if (startEl.value) {
        endEl.min = startEl.value;
      } else {
        endEl.removeAttribute('min');
      }
    } else {
      startEl.setAttribute('min', minStartStr);
      endEl.setAttribute('min', startEl.value && startEl.value > minStartStr ? startEl.value : minStartStr);
    }
  }

  function linkDateRange(startId, endId) {
    const startEl = document.getElementById(startId);
    const endEl   = document.getElementById(endId);
    if (!startEl || !endEl) return;

    applyDateRangeMinConstraints(startId, endId);

    startEl.addEventListener('change', () => {
      const minStartStr = getEffectiveStartMinDateStr();
      if (startEl.value) {
        endEl.min = startEl.value;
        if (!endEl.value || endEl.value < startEl.value) endEl.value = startEl.value;
      } else if (!minStartStr) {
        endEl.removeAttribute('min');
      } else {
        endEl.min = minStartStr;
      }
    });

    if (startEl.form) {
      startEl.form.addEventListener('reset', () => {
        setTimeout(() => {
          applyDateRangeMinConstraints(startId, endId);
        }, 0);
      });
    }
  }

  linkDateRange('intStartDate', 'intEndDate');
  linkDateRange('extStartDate', 'extEndDate');

  function linkTimeRange(prefix) {
    const startDateEl = document.getElementById(prefix + 'StartDate');
    const endDateEl   = document.getElementById(prefix + 'EndDate');
    const startTimeEl = document.getElementById(prefix + 'StartTime');
    const endTimeEl   = document.getElementById(prefix + 'EndTime');
    if (!startDateEl || !endDateEl || !startTimeEl || !endTimeEl) return;

    function enforceSameDayTimeOrder() {
      const sDate = startDateEl.value;
      const eDate = endDateEl.value;
      const sTime = startTimeEl.value;
      const eTime = endTimeEl.value;
      const isSameDay = Boolean(sDate && eDate && sDate === eDate);

      if (isSameDay && sTime) {
        endTimeEl.min = sTime;
        if (eTime && eTime <= sTime) {
          endTimeEl.value = '';
          BookingFormView.showError(
            prefix + 'EndTimeError',
            `For same-day bookings, end time must be after start time (after ${Utils.formatTime12(sTime)})`
          );
        } else if (eTime && eTime > sTime) {
          BookingFormView.clearFieldError(prefix + 'EndTimeError');
        }
      } else {
        endTimeEl.removeAttribute('min');
        if (eTime) {
          BookingFormView.clearFieldError(prefix + 'EndTimeError');
        }
      }
    }

    [startDateEl, endDateEl, startTimeEl, endTimeEl].forEach(el => {
      el.addEventListener('change', enforceSameDayTimeOrder);
      el.addEventListener('input', enforceSameDayTimeOrder);
    });

    if (startDateEl.form) {
      startDateEl.form.addEventListener('reset', () => {
        setTimeout(() => {
          endTimeEl.removeAttribute('min');
        }, 0);
      });
    }
  }

  linkTimeRange('int');
  linkTimeRange('ext');

  const conflictCheckSeq = { int: 0, ext: 0 };
  const approvedConflictBlocked = { int: false, ext: false };

  function setSubmitConflictLock(prefix, blocked) {
    approvedConflictBlocked[prefix] = Boolean(blocked);
    const btn = document.getElementById(prefix === 'int' ? 'intSubmitBtn' : 'extSubmitBtn');
    if (!btn) return;
    if (blocked) {
      btn.disabled = true;
      btn.title = 'This schedule conflicts with an already approved reservation. Please choose another schedule or venue.';
    } else {
      const isBusy = prefix === 'int' ? isIntSubmitting : isExtSubmitting;
      if (!isBusy) btn.disabled = false;
      btn.title = '';
    }
  }

  async function checkConflictAndRender(prefix, facility, startDate, endDate, startTime, endTime, warningId, textId, classroom = '', vehicles = []) {
    const reqId = ++conflictCheckSeq[prefix];
    const res = await BookingModel.getPublicScheduleConflicts(facility, startDate, endDate, startTime, endTime, classroom, vehicles);
    if (reqId !== conflictCheckSeq[prefix]) return res;

    const displayLabel = (Array.isArray(vehicles) && vehicles.length > 0)
      ? vehicles.join(', ')
      : ((Utils.isClassroomFacilityName(facility) && classroom)
          ? `${facility} (${classroom})`
          : facility);
    const severity = res.hasApprovedConflict ? 'approved' : (res.hasPendingConflict ? 'pending' : 'none');
    BookingFormView.renderConflictWarning(warningId, textId, severity, displayLabel, startDate, endDate, startTime, endTime);
    setSubmitConflictLock(prefix, res.hasApprovedConflict);
    return res;
  }

  function runIntConflictCheck() {
    const choice    = document.getElementById('intFacility').value;
    const isVeh     = choice === VEHICLE_OPTION;
    const classroom = document.getElementById('intClassroom') ? document.getElementById('intClassroom').value : '';
    const vehicles  = isVeh ? getCheckedEquipment('vehicle') : [];
    checkConflictAndRender(
      'int',
      isVeh ? '' : choice,
      document.getElementById('intStartDate').value,
      document.getElementById('intEndDate').value,
      document.getElementById('intStartTime').value,
      document.getElementById('intEndTime').value,
      'intConflictWarning', 'intConflictText',
      classroom,
      vehicles
    );
  }
  ['intFacility', 'intClassroom', 'intStartDate', 'intEndDate', 'intStartTime', 'intEndTime'].forEach(id => {
    const el = document.getElementById(id);
    if (el) {
      el.addEventListener('change', runIntConflictCheck);
      el.addEventListener('input', runIntConflictCheck);
    }
  });
  const intVehicleOptionsEl = document.getElementById('vehicleOptions');
  if (intVehicleOptionsEl) {
    intVehicleOptionsEl.addEventListener('change', runIntConflictCheck);
  }

  function runExtConflictCheck() {
    const fac = document.getElementById('extFacility').value;
    const classroom = document.getElementById('extClassroom') ? document.getElementById('extClassroom').value : '';
    checkConflictAndRender(
      'ext',
      fac,
      document.getElementById('extStartDate').value,
      document.getElementById('extEndDate').value,
      document.getElementById('extStartTime').value,
      document.getElementById('extEndTime').value,
      'extConflictWarning', 'extConflictText',
      classroom
    );
  }
  ['extFacility', 'extClassroom', 'extStartDate', 'extEndDate', 'extStartTime', 'extEndTime'].forEach(id => {
    const el = document.getElementById(id);
    if (el) {
      el.addEventListener('change', runExtConflictCheck);
      el.addEventListener('input', runExtConflictCheck);
    }
  });

  // ---- Input Formatting & Conditional Fields ----
  const intContactEl       = document.getElementById('intContact');
  const extContactEl       = document.getElementById('extContact');
  const extAgencyTypeEl    = document.getElementById('extAgencyType');
  const intFacilityEl      = document.getElementById('intFacility');
  const extFacilityEl      = document.getElementById('extFacility');
  const intDepartmentEl    = document.getElementById('intDepartment');
  const intCollegeSchoolEl = document.getElementById('intCollegeSchool');

  if (intContactEl) Utils.stripNonDigitsInput(intContactEl);
  if (extContactEl) Utils.stripNonDigitsInput(extContactEl);
  if (extAgencyTypeEl) extAgencyTypeEl.addEventListener('change', BookingFormView.updateExtAgencyOtherVisibility);
  if (intFacilityEl) {
    intFacilityEl.addEventListener('change', () => {
      BookingFormView.updateVehicleVisibility();
      BookingFormView.updateClassroomVisibility('int');
    });
  }
  if (extFacilityEl) {
    extFacilityEl.addEventListener('change', () => {
      BookingFormView.updateClassroomVisibility('ext');
    });
  }
  if (intDepartmentEl) intDepartmentEl.addEventListener('change', BookingFormView.updateIntDepartmentSchoolVisibility);

  ['intNumPersons', 'extNumPersons'].forEach(id => {
    const el = document.getElementById(id);
    if (!el) return;
    el.addEventListener('keydown', (e) => {
      if (['+', '-', 'e', 'E', '.', ','].includes(e.key)) e.preventDefault();
    });
    Utils.stripNonDigitsInput(el);
  });

  [
    'intFirstName',
    'intLastName',
    'intMiddleInitial',
    'intPosition',
    'extFirstName',
    'extLastName',
    'extMiddleInitial',
    'extAgencyName',
    'extOfficeName',
    'extPosition',
    'receiptRefId'
  ].forEach(id => {
    const el = document.getElementById(id);
    if (!el) return;
    el.addEventListener('input', () => {
      const upper = el.value.toUpperCase();
      if (upper === el.value) return;
      const start = el.selectionStart;
      const end = el.selectionEnd;
      el.value = upper;
      try { el.setSelectionRange(start, end); } catch (_) {}
    });
  });

  // ---- Letter of Intent (PDF) Upload (External Form) ----
  const extLoiFileInput    = document.getElementById('extLoiFileInput');
  const extLoiDropZone     = document.getElementById('extLoiDropZone');
  const extLoiFileName     = document.getElementById('extLoiFileName');
  const extLoiFileSelected = document.getElementById('extLoiFileSelected');
  const extLoiRemoveBtn    = document.getElementById('extLoiRemoveBtn');
  const MAX_LOI_PDF_BYTES  = 5 * 1024 * 1024; // 5 MB max raw PDF size

  function isPdfFile(file) {
    if (!file) return false;
    return file.type === 'application/pdf' || /\.pdf$/i.test(file.name || '');
  }

  // Inspects the first 5 bytes of the uploaded file to verify the '%PDF-' header signature
  function hasPdfMagicBytes(file) {
    if (!file || typeof file.slice !== 'function') return Promise.resolve(false);
    return new Promise((resolve) => {
      const reader = new FileReader();
      reader.onload = (ev) => {
        try {
          const bytes = new Uint8Array(ev.target.result || new ArrayBuffer(0));
          // '%PDF-' in ASCII: 0x25, 0x50, 0x44, 0x46, 0x2D
          const isValid =
            bytes.length >= 5 &&
            bytes[0] === 0x25 &&
            bytes[1] === 0x50 &&
            bytes[2] === 0x44 &&
            bytes[3] === 0x46 &&
            bytes[4] === 0x2D;
          resolve(isValid);
        } catch (_) {
          resolve(false);
        }
      };
      reader.onerror = () => resolve(false);
      reader.readAsArrayBuffer(file.slice(0, 5));
    });
  }

  function resetExtLoiUploadUi() {
    if (extLoiFileInput) extLoiFileInput.value = '';
    if (extLoiFileName) extLoiFileName.textContent = '';
    if (extLoiFileSelected) extLoiFileSelected.style.display = 'none';
    if (extLoiDropZone) {
      extLoiDropZone.classList.remove('has-file', 'error');
    }
    const errEl = document.getElementById('extLoiFileError');
    if (errEl) errEl.classList.remove('visible');
  }

  async function handleExtLoiFileChange() {
    const file = extLoiFileInput && extLoiFileInput.files ? extLoiFileInput.files[0] : null;
    const errEl = document.getElementById('extLoiFileError');
    if (errEl) errEl.classList.remove('visible');
    if (extLoiDropZone) extLoiDropZone.classList.remove('error');

    if (!file) {
      if (extLoiFileName) extLoiFileName.textContent = '';
      if (extLoiFileSelected) extLoiFileSelected.style.display = 'none';
      if (extLoiDropZone) extLoiDropZone.classList.remove('has-file');
      return;
    }

    if (!isPdfFile(file)) {
      resetExtLoiUploadUi();
      BookingFormView.showError('extLoiFileError', 'Invalid file format. Please upload your Letter of Intent in PDF format (.pdf) only.');
      return;
    }

    if (file.size > MAX_LOI_PDF_BYTES) {
      resetExtLoiUploadUi();
      BookingFormView.showError('extLoiFileError', 'PDF file size must be 5 MB or smaller.');
      return;
    }

    const isGenuinePdf = await hasPdfMagicBytes(file);
    if (!isGenuinePdf) {
      resetExtLoiUploadUi();
      BookingFormView.showError('extLoiFileError', 'The selected file is not a valid PDF document (invalid %PDF header). Please export or save your Letter of Intent as a genuine PDF.');
      return;
    }

    const sizeKb = Math.max(1, Math.round(file.size / 1024));
    if (extLoiFileName) {
      extLoiFileName.textContent = `✓ ${file.name} (${sizeKb} KB)`;
    }
    if (extLoiFileSelected) {
      extLoiFileSelected.style.display = 'inline-flex';
    }
    if (extLoiDropZone) {
      extLoiDropZone.classList.add('has-file');
    }
    BookingFormView.clearFieldError('extLoiFileError');
  }

  if (extLoiFileInput) {
    extLoiFileInput.addEventListener('change', handleExtLoiFileChange);
  }

  if (extLoiRemoveBtn) {
    extLoiRemoveBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      resetExtLoiUploadUi();
    });
  }

  if (extLoiDropZone && extLoiFileInput) {
    extLoiDropZone.addEventListener('click', (e) => {
      if (e.target === extLoiRemoveBtn || (extLoiRemoveBtn && extLoiRemoveBtn.contains(e.target))) return;
      extLoiFileInput.click();
    });
    extLoiDropZone.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        extLoiFileInput.click();
      }
    });
    extLoiDropZone.addEventListener('dragover', (e) => {
      e.preventDefault();
      extLoiDropZone.style.borderColor = 'var(--navy)';
    });
    extLoiDropZone.addEventListener('dragleave', () => {
      extLoiDropZone.style.borderColor = '';
    });
    extLoiDropZone.addEventListener('drop', (e) => {
      e.preventDefault();
      extLoiDropZone.style.borderColor = '';
      if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
        extLoiFileInput.files = e.dataTransfer.files;
        handleExtLoiFileChange();
      }
    });
  }

  // ---- Rate Limit Banner Helpers & Double-Submit Locks (NFR-02) ----
  let isIntSubmitting     = false;
  let isExtSubmitting     = false;
  let isReceiptSubmitting = false;

  function showRateLimitBanner(prefix, message) {
    const banner = document.getElementById(prefix + 'RateLimitBanner');
    const textEl = document.getElementById(prefix + 'RateLimitText');
    if (textEl) textEl.textContent = message;
    if (banner) {
      banner.classList.add('visible');
      banner.scrollIntoView({ behavior: 'smooth', block: 'center' });
    } else {
      alert(message);
    }
  }

  function hideRateLimitBanner(prefix) {
    const banner = document.getElementById(prefix + 'RateLimitBanner');
    if (banner) banner.classList.remove('visible');
  }

  ['intEmail', 'extEmail'].forEach(id => {
    const el = document.getElementById(id);
    if (el) {
      el.addEventListener('input', () => hideRateLimitBanner(id.startsWith('int') ? 'int' : 'ext'));
    }
  });

  if (intForm) {
    intForm.addEventListener('reset', () => {
      setTimeout(() => {
        BookingFormView.updateVehicleVisibility();
        BookingFormView.updateClassroomVisibility('int');
        BookingFormView.updateIntDepartmentSchoolVisibility();
        BookingFormView.clearErrors('int');
        document.getElementById('intConflictWarning').classList.remove('visible', 'blocked');
        setSubmitConflictLock('int', false);
        hideRateLimitBanner('int');
        if (currentRequester) prefillRequesterFields(currentRequester, true);
      }, 0);
    });
  }
  if (extForm) {
    extForm.addEventListener('reset', () => {
      setTimeout(() => {
        BookingFormView.updateExtAgencyOtherVisibility();
        BookingFormView.updateClassroomVisibility('ext');
        resetExtLoiUploadUi();
        BookingFormView.clearErrors('ext');
        document.getElementById('extConflictWarning').classList.remove('visible', 'blocked');
        setSubmitConflictLock('ext', false);
        hideRateLimitBanner('ext');
        if (currentRequester) prefillRequesterFields(currentRequester, true);
      }, 0);
    });
  }
  if (receiptForm) {
    receiptForm.addEventListener('reset', () => {
      setTimeout(() => {
        const rFileNameEl = document.getElementById('receiptFileName');
        const rDropZoneEl = document.getElementById('receiptDropZone');
        if (rFileNameEl) {
          rFileNameEl.textContent = '';
          rFileNameEl.style.display = 'none';
        }
        if (rDropZoneEl) rDropZoneEl.classList.remove('has-file');
        ['receiptRefIdError', 'receiptEmailError', 'receiptFileError'].forEach(errId => {
          BookingFormView.clearFieldError(errId);
        });
        if (currentRequester) {
          const rEmailEl = document.getElementById('receiptEmail');
          if (rEmailEl) {
            rEmailEl.value = currentRequester.email || '';
            rEmailEl.readOnly = true;
          }
        }
      }, 0);
    });
  }

  // ---- Live Error Clearing (removes red highlight as soon as user fixes a field) ----
  function bindLiveFieldClear(elementIds, errorId, isValidFn) {
    const ids = Array.isArray(elementIds) ? elementIds : [elementIds];
    const check = () => {
      const errEl = document.getElementById(errorId);
      if (!errEl || !errEl.classList.contains('visible')) return;
      if (isValidFn()) {
        BookingFormView.clearFieldError(errorId);
      }
    };
    ids.forEach(id => {
      const el = document.getElementById(id);
      if (!el) return;
      el.addEventListener('input', check);
      el.addEventListener('change', check);
    });
  }

  // Internal form live error clearing
  bindLiveFieldClear('intFirstName', 'intFirstNameError', () => Boolean(document.getElementById('intFirstName').value.trim()));
  bindLiveFieldClear('intLastName', 'intLastNameError', () => Boolean(document.getElementById('intLastName').value.trim()));
  bindLiveFieldClear('intMiddleInitial', 'intMiddleInitialError', () => Boolean(document.getElementById('intMiddleInitial').value.trim()));
  bindLiveFieldClear('intDepartment', 'intDepartmentError', () => Boolean(document.getElementById('intDepartment').value));
  bindLiveFieldClear(['intDepartment', 'intCollegeSchool'], 'intCollegeSchoolError', () => {
    const hasOffices = intCollegeSchoolEl && intCollegeSchoolEl.dataset.hasOffices === '1';
    return !hasOffices || Boolean(intCollegeSchoolEl && intCollegeSchoolEl.value);
  });
  bindLiveFieldClear('intPosition', 'intPositionError', () => Boolean(document.getElementById('intPosition').value.trim()));
  bindLiveFieldClear('intContact', 'intContactError', () => Utils.isValidPhMobile(document.getElementById('intContact').value.trim()));
  bindLiveFieldClear('intEmail', 'intEmailError', () => {
    const val = document.getElementById('intEmail').value.trim();
    return Utils.isAllowedInternalEmail(val);
  });
  bindLiveFieldClear('intFacility', 'intFacilityError', () => Boolean(document.getElementById('intFacility').value));
  bindLiveFieldClear(['intFacility', 'intClassroom'], 'intClassroomError', () => {
    const fac = document.getElementById('intFacility').value;
    return !Utils.isClassroomFacilityName(fac) || Boolean(document.getElementById('intClassroom').value.trim());
  });
  bindLiveFieldClear('intDestination', 'intDestinationError', () => {
    const fac = document.getElementById('intFacility').value;
    return fac !== VEHICLE_OPTION || Boolean(document.getElementById('intDestination').value.trim());
  });
  bindLiveFieldClear('intPurpose', 'intPurposeError', () => Boolean(document.getElementById('intPurpose').value.trim()));
  bindLiveFieldClear('intStartDate', 'intStartDateError', () => {
    const v = document.getElementById('intStartDate').value;
    return Boolean(v && isAllowedDate(v));
  });
  bindLiveFieldClear(['intStartDate', 'intEndDate'], 'intEndDateError', () => {
    const s = document.getElementById('intStartDate').value;
    const e = document.getElementById('intEndDate').value;
    return Boolean(e && (!s || e >= s));
  });
  bindLiveFieldClear('intStartTime', 'intStartTimeError', () => Boolean(document.getElementById('intStartTime').value));
  bindLiveFieldClear(['intStartDate', 'intEndDate', 'intStartTime', 'intEndTime'], 'intEndTimeError', () => {
    const sDate = document.getElementById('intStartDate').value;
    const eDate = document.getElementById('intEndDate').value;
    const sTime = document.getElementById('intStartTime').value;
    const eTime = document.getElementById('intEndTime').value;
    if (!eTime) return false;
    if (sDate && eDate && sDate === eDate && sTime && eTime <= sTime) return false;
    return true;
  });
  bindLiveFieldClear('intNumPersons', 'intNumPersonsError', () => Utils.isValidPersonCount(document.getElementById('intNumPersons').value.trim()));

  const vehicleOptionsContainer = document.getElementById('vehicleOptions');
  if (vehicleOptionsContainer) {
    vehicleOptionsContainer.addEventListener('change', () => {
      if (getCheckedEquipment('vehicle').length > 0) {
        BookingFormView.clearFieldError('intFacilityVehicleError');
      }
    });
  }

  // External form live error clearing
  bindLiveFieldClear('extFirstName', 'extFirstNameError', () => Boolean(document.getElementById('extFirstName').value.trim()));
  bindLiveFieldClear('extLastName', 'extLastNameError', () => Boolean(document.getElementById('extLastName').value.trim()));
  bindLiveFieldClear('extMiddleInitial', 'extMiddleInitialError', () => Boolean(document.getElementById('extMiddleInitial').value.trim()));
  bindLiveFieldClear('extAgencyType', 'extAgencyTypeError', () => Boolean(document.getElementById('extAgencyType').value));
  bindLiveFieldClear(['extAgencyType', 'extAgencyTypeOther'], 'extAgencyTypeOtherError', () => {
    const t = document.getElementById('extAgencyType').value;
    return !t.startsWith('Other') || Boolean(document.getElementById('extAgencyTypeOther').value.trim());
  });
  bindLiveFieldClear('extAgencyName', 'extAgencyNameError', () => Boolean(document.getElementById('extAgencyName').value.trim()));
  bindLiveFieldClear('extOfficeName', 'extOfficeNameError', () => Boolean(document.getElementById('extOfficeName').value.trim()));
  bindLiveFieldClear('extPosition', 'extPositionError', () => Boolean(document.getElementById('extPosition').value.trim()));
  bindLiveFieldClear('extContact', 'extContactError', () => Utils.isValidPhMobile(document.getElementById('extContact').value.trim()));
  bindLiveFieldClear('extEmail', 'extEmailError', () => Utils.isValidEmail(document.getElementById('extEmail').value.trim()));
  bindLiveFieldClear('extRegion', 'extRegionError', () => Boolean(document.getElementById('extRegion').value));
  bindLiveFieldClear(['extRegion', 'extProvince'], 'extProvinceError', () => {
    const pg = document.getElementById('extProvinceGroup');
    return (pg && pg.style.display === 'none') || Boolean(document.getElementById('extProvince').value);
  });
  bindLiveFieldClear('extCity', 'extCityError', () => Boolean(document.getElementById('extCity').value));
  bindLiveFieldClear(['extBarangay', 'extBarangayText'], 'extBarangayError', () => {
    const bt = document.getElementById('extBarangayText');
    const isText = bt && bt.style.display !== 'none';
    return isText ? Boolean(bt.value.trim()) : Boolean(document.getElementById('extBarangay').value);
  });
  bindLiveFieldClear('extStreet', 'extStreetError', () => Boolean(document.getElementById('extStreet').value.trim()));
  bindLiveFieldClear('extAddress', 'extAddressError', () => Boolean(document.getElementById('extAddress').value.trim()));
  bindLiveFieldClear('extFacility', 'extFacilityError', () => Boolean(document.getElementById('extFacility').value));
  bindLiveFieldClear(['extFacility', 'extClassroom'], 'extClassroomError', () => {
    const fac = document.getElementById('extFacility').value;
    return !Utils.isClassroomFacilityName(fac) || Boolean(document.getElementById('extClassroom').value.trim());
  });
  bindLiveFieldClear('extPurpose', 'extPurposeError', () => Boolean(document.getElementById('extPurpose').value.trim()));
  bindLiveFieldClear('extStartDate', 'extStartDateError', () => {
    const v = document.getElementById('extStartDate').value;
    return Boolean(v && isAllowedDate(v));
  });
  bindLiveFieldClear(['extStartDate', 'extEndDate'], 'extEndDateError', () => {
    const s = document.getElementById('extStartDate').value;
    const e = document.getElementById('extEndDate').value;
    return Boolean(e && (!s || e >= s));
  });
  bindLiveFieldClear('extStartTime', 'extStartTimeError', () => Boolean(document.getElementById('extStartTime').value));
  bindLiveFieldClear(['extStartDate', 'extEndDate', 'extStartTime', 'extEndTime'], 'extEndTimeError', () => {
    const sDate = document.getElementById('extStartDate').value;
    const eDate = document.getElementById('extEndDate').value;
    const sTime = document.getElementById('extStartTime').value;
    const eTime = document.getElementById('extEndTime').value;
    if (!eTime) return false;
    if (sDate && eDate && sDate === eDate && sTime && eTime <= sTime) return false;
    return true;
  });
  bindLiveFieldClear('extNumPersons', 'extNumPersonsError', () => Utils.isValidPersonCount(document.getElementById('extNumPersons').value.trim()));

  // Receipt upload form live error clearing
  bindLiveFieldClear('receiptRefId', 'receiptRefIdError', () => Boolean(document.getElementById('receiptRefId').value.trim()));
  bindLiveFieldClear('receiptEmail', 'receiptEmailError', () => Utils.isValidEmail(document.getElementById('receiptEmail').value.trim()));

  // ---- Internal Form Submission ----
  if (intForm) {
    intForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (isIntSubmitting) return;

      const { hour: currentHour } = getManilaClock();
      if (bookingPolicy.enforceWorkingHours && (currentHour < 8 || currentHour >= 17)) {
        alert('Bookings can only be submitted during working hours (8:00 AM - 5:00 PM PHT).');
        return;
      }

      BookingFormView.clearErrors('int');
      hideRateLimitBanner('int');

      const firstName      = document.getElementById('intFirstName').value.trim().toUpperCase();
      const lastName       = document.getElementById('intLastName').value.trim().toUpperCase();
      const middleInitial  = Utils.orNA(document.getElementById('intMiddleInitial').value);
      const departmentRaw  = document.getElementById('intDepartment').value;
      const collegeSchool  = intCollegeSchoolEl ? intCollegeSchoolEl.value : '';
      const hasOffices     = intCollegeSchoolEl && intCollegeSchoolEl.dataset.hasOffices === '1';
      let officeHead       = '';
      if (intCollegeSchoolEl && intCollegeSchoolEl.selectedIndex >= 0) {
        const selOpt = intCollegeSchoolEl.options[intCollegeSchoolEl.selectedIndex];
        officeHead = selOpt && selOpt.dataset ? String(selOpt.dataset.headName || '').trim().toUpperCase() : '';
      }
      const finalDepartment = collegeSchool ? collegeSchool : departmentRaw;
      const position       = (document.getElementById('intPosition') ? document.getElementById('intPosition').value : '').trim().toUpperCase();
      const contact        = (document.getElementById('intContact') ? document.getElementById('intContact').value : '').trim();
      const email          = document.getElementById('intEmail').value.trim();
      const address        = 'San Isidro College Impalambong Malaybalay City Bukidnon';
      const facilityChoice = document.getElementById('intFacility').value;
      const isVehicle      = facilityChoice === VEHICLE_OPTION;
      const facility       = isVehicle ? '' : facilityChoice;
      const isClassroom    = Utils.isClassroomFacilityName(facility);
      const classroom      = isClassroom && document.getElementById('intClassroom')
        ? document.getElementById('intClassroom').value.trim()
        : '';
      const startDate      = document.getElementById('intStartDate').value;
      const endDate        = document.getElementById('intEndDate').value;
      const startTime      = document.getElementById('intStartTime').value;
      const endTime        = document.getElementById('intEndTime').value;
      const numPersonsRaw  = document.getElementById('intNumPersons').value.trim();
      const numPersons     = Utils.isValidPersonCount(numPersonsRaw) ? String(parseInt(numPersonsRaw, 10)) : numPersonsRaw;
      const vehicle        = isVehicle ? getCheckedEquipment('vehicle') : [];
      let destination      = document.getElementById('intDestination').value.trim();
      const purpose        = document.getElementById('intPurpose').value.trim();
      const equipment      = getEquipmentWithQuantities('equipment');
      const considerations = document.getElementById('intConsiderations').value.trim();

      if (!isVehicle) {
        destination = '';
        document.getElementById('intDestination').value = '';
      }

      let valid = true;
      if (!firstName)                     { BookingFormView.showError('intFirstNameError');     valid = false; }
      if (!lastName)                      { BookingFormView.showError('intLastNameError');      valid = false; }
      if (!departmentRaw) {
        BookingFormView.showError('intDepartmentError');
        valid = false;
      } else if (hasOffices && !collegeSchool) {
        BookingFormView.showError('intCollegeSchoolError');
        valid = false;
      }
      if (!position)                      { BookingFormView.showError('intPositionError');      valid = false; }
      if (!contact)                       { BookingFormView.showError('intContactError', 'Please enter your 11-digit contact number (e.g. 09171234567)'); valid = false; }
      else if (!Utils.isValidPhMobile(contact)) { BookingFormView.showError('intContactError', 'Contact number must be 11 digits starting with 09 (e.g. 09171234567)'); valid = false; }
      if (!email || !Utils.isValidEmail(email) || !Utils.isAllowedInternalEmail(email)) {
        BookingFormView.showError('intEmailError', 'Please enter a valid @sic.edu.ph or @gmail.com email address');
        valid = false;
      }
      if (!facilityChoice)                    { BookingFormView.showError('intFacilityError');   valid = false; }
      if (isClassroom && !classroom)          { BookingFormView.showError('intClassroomError');  valid = false; }
      if (!validateSchedule('int', startDate, endDate, startTime, endTime)) valid = false;
      if (!Utils.isValidPersonCount(numPersonsRaw)) { BookingFormView.showError('intNumPersonsError'); valid = false; }
      if (isVehicle && vehicle.length === 0)  { BookingFormView.showError('intFacilityVehicleError'); valid = false; }
      if (isVehicle && !destination)          { BookingFormView.showError('intDestinationError'); valid = false; }
      if (!purpose)                           { BookingFormView.showError('intPurposeError');   valid = false; }

      if (!valid) {
        if (intProfileFieldsWrap && intProfileFieldsWrap.querySelector('.error-message.visible')) {
          expandProfileFields('int');
        }
        BookingFormView.focusFirstError(intForm);
        return;
      }

      const btn = document.getElementById('intSubmitBtn');
      isIntSubmitting = true;
      btn.disabled = true;
      btn.innerHTML = '<span class="spinner"></span> Submitting...';
      btn.classList.add('loading');

      const combinedName  = Utils.formatCombinedName(lastName, firstName, middleInitial);
      const filingDateStr = Utils.formatFilingDate(new Date());

      try {
        // Fresh live check against Approved reservations BEFORE consuming rate-limit quota
        const conflictRes = await checkConflictAndRender(
          'int', facility, startDate, endDate, startTime, endTime,
          'intConflictWarning', 'intConflictText', classroom, vehicle
        );
        if (conflictRes && conflictRes.hasApprovedConflict) {
          const warnEl = document.getElementById('intConflictWarning');
          if (warnEl && typeof warnEl.scrollIntoView === 'function') {
            warnEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
          }
          return;
        }

        let submissionEmailToken = '';
        if (window.RateLimitService && typeof RateLimitService.checkAndConsume === 'function') {
          const rl = await RateLimitService.checkAndConsume(email);
          if (!rl.allowed) {
            showRateLimitBanner('int', rl.message);
            return;
          }
          submissionEmailToken = rl.emailToken || '';
        }

        const refId = await BookingModel.create({
          userType:         'Internal',
          firstName,
          lastName,
          middleInitial,
          name:             combinedName,
          department:       finalDepartment,
          parentDepartment: departmentRaw,
          collegeSchool:    collegeSchool || '',
          officeHead:       officeHead || '',
          position,
          contactNumber:    contact,
          address,
          email,
          facility,
          classroom,
          date:             startDate,
          startDate,
          endDate,
          startTime,
          endTime,
          numPersons,
          purpose,
          equipment,
          vehicle,
          destination,
          considerations,
          dateSubmitted:    filingDateStr,
          status:           'Pending'
        });

        const internalBookingData = {
          referenceId:      refId,
          userType:         'Internal',
          firstName,
          lastName,
          middleInitial,
          name:             combinedName,
          contactPerson:    combinedName,
          department:       finalDepartment,
          parentDepartment: departmentRaw,
          collegeSchool:    collegeSchool || '',
          officeHead:       officeHead || '',
          position,
          contactNumber:    contact,
          contact,
          address,
          email,
          facility,
          classroom,
          date:             Utils.formatDateRange(startDate, endDate),
          startDate,
          endDate,
          startTime,
          endTime,
          numPersons,
          purpose,
          equipment,
          vehicle,
          destination,
          considerations,
          dateSubmitted:    filingDateStr,
          emailToken:       submissionEmailToken
        };

        EmailService.sendSubmissionConfirmation(internalBookingData);
        syncMissingRequesterProfile('Internal', {
          firstName,
          lastName,
          middleInitial,
          contactNumber: contact,
          position,
          parentDepartment: departmentRaw,
          department: finalDepartment,
          collegeSchool: collegeSchool || '',
          officeHead: officeHead || ''
        });

        bookingRefId.textContent = refId;
        successModal.classList.add('visible');
        intForm.reset();
        document.getElementById('intConflictWarning').classList.remove('visible', 'blocked');
        setSubmitConflictLock('int', false);
        if (currentRequester) prefillRequesterFields(currentRequester, true);
        notifyPortalBookingsDirty();
      } catch (err) {
        Logger.error(LAYER, 'Internal submission error:', err);
        if (err && (err.status === 401 || err.code === 'unauthenticated')) {
          handleRequesterSignedOut(false, 'Your session expired. Please sign in again to submit your reservation.');
        } else if (err && err.code === 'account-inactive') {
          handleRequesterSignedOut(true);
        } else if (err && err.status === 409) {
          runIntConflictCheck();
          alert((err && err.message) || 'Schedule conflict detected. Please pick another date, time, or facility.');
        } else {
          alert((err && err.message) || 'Failed to submit reservation. Please review your details and try again.');
        }
      } finally {
        isIntSubmitting = false;
        btn.disabled = Boolean(approvedConflictBlocked.int);
        btn.innerHTML = 'Submit Reservation';
        btn.classList.remove('loading');
      }
    });
  }

  // ---- External Form Submission ----
  if (extForm) {
    extForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (isExtSubmitting) return;

      const { hour: currentHour } = getManilaClock();
      if (bookingPolicy.enforceWorkingHours && (currentHour < 8 || currentHour >= 17)) {
        alert('Bookings can only be submitted during working hours (8:00 AM - 5:00 PM PHT).');
        return;
      }

      BookingFormView.clearErrors('ext');
      hideRateLimitBanner('ext');

      const firstName       = document.getElementById('extFirstName').value.trim().toUpperCase();
      const lastName        = document.getElementById('extLastName').value.trim().toUpperCase();
      const middleInitial   = Utils.orNA(document.getElementById('extMiddleInitial').value);
      const agencyTypeRaw   = document.getElementById('extAgencyType').value;
      const agencyTypeOther = document.getElementById('extAgencyTypeOther').value.trim();
      const agencyType      = (agencyTypeRaw.startsWith('Other') && agencyTypeOther) ? agencyTypeOther : agencyTypeRaw;
      const agencyName      = Utils.orNA(document.getElementById('extAgencyName').value);
      const officeName      = Utils.orNA(document.getElementById('extOfficeName').value);
      const position        = Utils.orNA(document.getElementById('extPosition') ? document.getElementById('extPosition').value : '');
      const contact         = document.getElementById('extContact').value.trim();
      const email           = document.getElementById('extEmail').value.trim();
      const facility        = document.getElementById('extFacility').value;
      const isClassroom     = Utils.isClassroomFacilityName(facility);
      const classroom       = isClassroom && document.getElementById('extClassroom')
        ? document.getElementById('extClassroom').value.trim()
        : '';
      const startDate       = document.getElementById('extStartDate').value;
      const endDate         = document.getElementById('extEndDate').value;
      const startTime       = document.getElementById('extStartTime').value;
      const endTime         = document.getElementById('extEndTime').value;
      const numPersonsRaw   = document.getElementById('extNumPersons').value.trim();
      const numPersons      = Utils.isValidPersonCount(numPersonsRaw) ? String(parseInt(numPersonsRaw, 10)) : numPersonsRaw;
      const purpose         = document.getElementById('extPurpose').value.trim();
      const equipment       = getEquipmentWithQuantities('extEquipment');
      const otherEquipment  = document.getElementById('extOtherEquipment').value.trim();
      const considerations  = document.getElementById('extConsiderations').value.trim();
      const loiFile         = extLoiFileInput && extLoiFileInput.files ? extLoiFileInput.files[0] : null;

      let valid = true;
      if (!firstName)                     { BookingFormView.showError('extFirstNameError');     valid = false; }
      if (!lastName)                      { BookingFormView.showError('extLastNameError');      valid = false; }
      if (!agencyTypeRaw)                 { BookingFormView.showError('extAgencyTypeError');    valid = false; }
      if (agencyTypeRaw.startsWith('Other') && !agencyTypeOther) { BookingFormView.showError('extAgencyTypeOtherError'); valid = false; }
      if (!contact)                       { BookingFormView.showError('extContactError', 'Please enter your 11-digit contact number (e.g. 09171234567)'); valid = false; }
      else if (!Utils.isValidPhMobile(contact)) { BookingFormView.showError('extContactError', 'Contact number must be 11 digits starting with 09 (e.g. 09171234567)'); valid = false; }
      const addressInfo = AddressService.collect(BookingFormView.showError);
      if (!addressInfo.valid)             { valid = false; }
      if (!email || !Utils.isValidEmail(email)) { BookingFormView.showError('extEmailError');    valid = false; }
      if (!facility)                      { BookingFormView.showError('extFacilityError');      valid = false; }
      if (isClassroom && !classroom)      { BookingFormView.showError('extClassroomError');     valid = false; }
      if (!validateSchedule('ext', startDate, endDate, startTime, endTime)) valid = false;
      if (!Utils.isValidPersonCount(numPersonsRaw)) { BookingFormView.showError('extNumPersonsError'); valid = false; }
      if (!purpose)                       { BookingFormView.showError('extPurposeError');       valid = false; }
      if (!loiFile) {
        BookingFormView.showError('extLoiFileError', 'Please upload your Letter of Intent in PDF format (.pdf).');
        valid = false;
      } else if (!isPdfFile(loiFile)) {
        BookingFormView.showError('extLoiFileError', 'Invalid file format. Please upload your Letter of Intent in PDF format (.pdf) only.');
        valid = false;
      } else if (loiFile.size > MAX_LOI_PDF_BYTES) {
        BookingFormView.showError('extLoiFileError', 'PDF file size must be 5 MB or smaller.');
        valid = false;
      } else if (!(await hasPdfMagicBytes(loiFile))) {
        BookingFormView.showError('extLoiFileError', 'The selected file is not a valid PDF document (invalid %PDF header).');
        valid = false;
      }

      if (!valid) {
        if (extProfileFieldsWrap && extProfileFieldsWrap.querySelector('.error-message.visible')) {
          expandProfileFields('ext');
        }
        BookingFormView.focusFirstError(extForm);
        return;
      }

      const address      = addressInfo.address;
      const shortAddress = addressInfo.shortAddress || addressInfo.address;
      const btn = document.getElementById('extSubmitBtn');
      isExtSubmitting = true;
      btn.disabled = true;
      btn.innerHTML = '<span class="spinner"></span> Submitting...';
      btn.classList.add('loading');

      const combinedName  = Utils.formatCombinedName(lastName, firstName, middleInitial);
      const combinedOrg   = Utils.formatExternalOrganization(agencyName, officeName);
      const filingDateStr = Utils.formatFilingDate(new Date());

      try {
        // Fresh live check against Approved reservations BEFORE consuming rate-limit quota
        const conflictRes = await checkConflictAndRender(
          'ext', facility, startDate, endDate, startTime, endTime,
          'extConflictWarning', 'extConflictText', classroom
        );
        if (conflictRes && conflictRes.hasApprovedConflict) {
          const warnEl = document.getElementById('extConflictWarning');
          if (warnEl && typeof warnEl.scrollIntoView === 'function') {
            warnEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
          }
          return;
        }

        let extEmailToken = '';
        if (window.RateLimitService && typeof RateLimitService.checkAndConsume === 'function') {
          const rl = await RateLimitService.checkAndConsume(email);
          if (!rl.allowed) {
            showRateLimitBanner('ext', rl.message);
            return;
          }
          extEmailToken = rl.emailToken || '';
        }

        const loiBase64DataUrl = await new Promise((resolve, reject) => {
          const reader = new FileReader();
          reader.onload = (ev) => {
            const rawResult = String(ev.target.result || '');
            // Normalize MIME prefix to data:application/pdf;base64,... in case browser used application/octet-stream
            const base64Part = rawResult.includes(',') ? rawResult.split(',')[1] : '';
            if (!base64Part) {
              reject(new Error('Could not read Letter of Intent PDF file.'));
              return;
            }
            resolve(`data:application/pdf;base64,${base64Part}`);
          };
          reader.onerror = () => reject(new Error('Failed to read Letter of Intent PDF file.'));
          reader.readAsDataURL(loiFile);
        });

        const refId = await BookingModel.create({
          userType:               'External',
          firstName,
          lastName,
          middleInitial,
          contactPerson:          combinedName,
          name:                   combinedName,
          agencyType,
          agencyName,
          officeName,
          organization:           combinedOrg,
          agency:                 agencyName,
          position,
          contactNumber:          contact,
          address,
          shortAddress,
          addressDetails:         addressInfo.parts,
          email,
          facility,
          classroom,
          date:                   startDate,
          startDate,
          endDate,
          startTime,
          endTime,
          numPersons,
          purpose,
          equipment,
          otherEquipment,
          considerations,
          hasLetterOfIntent:      true,
          letterOfIntentFileName: loiFile.name,
          dateSubmitted:          filingDateStr,
          status:                 'Pending Payment'
        }, {
          dataUrl:  loiBase64DataUrl,
          fileName: loiFile.name
        });

        const bookingData = {
          referenceId:   refId,
          userType:      'External',
          firstName,
          lastName,
          middleInitial,
          contactPerson: combinedName,
          name:          combinedName,
          agencyType,
          agencyName,
          officeName,
          agency:        agencyName,
          organization:  combinedOrg,
          position,
          contactNumber: contact,
          contact,
          address,
          shortAddress,
          addressDetails: addressInfo.parts,
          email,
          facility,
          classroom,
          startTime,
          endTime,
          numPersons,
          date:          Utils.formatDateRange(startDate, endDate),
          startDate,
          endDate,
          purpose,
          equipment,
          otherEquipment,
          considerations,
          dateSubmitted: filingDateStr,
          emailToken:    extEmailToken
        };

        PdfService.generateExternalBookingPDF(bookingData);
        EmailService.sendSubmissionConfirmation(bookingData);
        syncMissingRequesterProfile('External', {
          firstName,
          lastName,
          middleInitial,
          contactNumber: contact,
          position,
          agencyType,
          agencyName,
          officeName,
          address,
          shortAddress,
          addressDetails: addressInfo.parts
        });

        if (extBookingRefId) extBookingRefId.textContent = refId;
        if (extSuccessModal) extSuccessModal.classList.add('visible');
        extForm.reset();
        document.getElementById('extConflictWarning').classList.remove('visible', 'blocked');
        setSubmitConflictLock('ext', false);
        if (currentRequester) prefillRequesterFields(currentRequester, true);
        notifyPortalBookingsDirty();
      } catch (err) {
        Logger.error(LAYER, 'External submission error:', err);
        if (err && (err.status === 401 || err.code === 'unauthenticated')) {
          handleRequesterSignedOut(false, 'Your session expired. Please sign in again to submit your reservation.');
        } else if (err && err.code === 'account-inactive') {
          handleRequesterSignedOut(true);
        } else if (err && err.status === 409) {
          runExtConflictCheck();
          alert((err && err.message) || 'Schedule conflict detected. Please pick another date, time, or facility.');
        } else {
          alert((err && err.message) || 'Failed to submit reservation. Please review your details and try again.');
        }
      } finally {
        isExtSubmitting = false;
        btn.disabled = Boolean(approvedConflictBlocked.ext);
        btn.innerHTML = 'Submit Reservation';
        btn.classList.remove('loading');
      }
    });
  }

  // ---- PDF Re-Download Buttons ----
  if (downloadPdfBtn) {
    downloadPdfBtn.addEventListener('click', () => {
      PdfService.downloadLastExternalPDF(extBookingRefId ? extBookingRefId.textContent : 'booking');
    });
  }

  if (downloadInternalPdfBtn) {
    downloadInternalPdfBtn.addEventListener('click', () => {
      PdfService.downloadLastInternalPDF(bookingRefId ? bookingRefId.textContent : 'booking');
    });
  }

  // ---- Direct PDF Form Download / View Page from Approval Email Link (?form=... or ?pdf=...) ----
  (async function handleEmailPdfDownloadLink() {
    try {
      const params = new URLSearchParams(window.location.search);
      const formDocId = params.get('form');
      const formSig   = params.get('sig') || '';
      const pdfToken  = params.get('pdf');
      if (!formDocId && !pdfToken) return;

      const emailPdfSection      = document.getElementById('emailPdfDownloadSection');
      const userTypeToggleEl     = document.getElementById('userTypeToggle');
      const pageHeaderTitleEl    = document.querySelector('.page-header h1');
      const pageHeaderSubEl      = document.querySelector('.page-header p');
      const emailPdfRefIdEl      = document.getElementById('emailPdfRefId');
      const emailPdfSummaryBoxEl = document.getElementById('emailPdfSummaryBox');
      const emailDownloadPdfBtn  = document.getElementById('emailDownloadPdfBtn');
      const emailOpenPdfNewTabBtn = document.getElementById('emailOpenPdfNewTabBtn');
      const emailPdfCopyNoteEl   = document.getElementById('emailPdfCopyNote');

      // Switch page into dedicated PDF Form Download mode (no login required)
      if (requesterAuthGate) requesterAuthGate.style.display = 'none';
      if (requesterAccountBarWrap) requesterAccountBarWrap.style.display = 'none';
      if (userTypeToggleEl) userTypeToggleEl.style.display = 'none';
      if (internalForm) internalForm.style.display = 'none';
      if (externalForm) externalForm.style.display = 'none';
      if (receiptUploadSection) receiptUploadSection.style.display = 'none';
      if (myBookingsSection) myBookingsSection.style.display = 'none';
      if (emailPdfSection) emailPdfSection.style.display = 'block';
      if (pageHeaderTitleEl) pageHeaderTitleEl.textContent = 'Download Official Booking Form';
      if (pageHeaderSubEl) pageHeaderSubEl.textContent = 'View or download your official San Isidro College Request for the Use of Facilities, Vehicles & Equipment PDF.';

      let decodedBooking = null;
      if (pdfToken && window.PdfService && typeof PdfService.decodeBookingPdfLinkPayload === 'function') {
        decodedBooking = PdfService.decodeBookingPdfLinkPayload(pdfToken);
      }
      if (!decodedBooking && formDocId && window.BookingModel && typeof BookingModel.getApprovedPdfPayload === 'function') {
        decodedBooking = await BookingModel.getApprovedPdfPayload(formDocId, formSig);
      }

      if (!decodedBooking) {
        if (emailPdfSummaryBoxEl) {
          emailPdfSummaryBoxEl.innerHTML = '<p style="color:var(--danger); margin:0; text-align:center;">Could not load the booking form details from this link. Please check that you opened the complete link from your approval email.</p>';
        }
        if (emailDownloadPdfBtn) emailDownloadPdfBtn.disabled = true;
        if (emailOpenPdfNewTabBtn) emailOpenPdfNewTabBtn.disabled = true;
        return;
      }

      if (emailPdfRefIdEl) {
        emailPdfRefIdEl.textContent = decodedBooking.referenceId || '—';
      }

      const isExternal = decodedBooking.userType === 'External';
      const requester  = decodedBooking.name || decodedBooking.contactPerson || '—';
      const location   = Utils.getBookingLocation(decodedBooking, decodedBooking.facility || '—');
      const dateStr    = decodedBooking.date || Utils.formatDateRange(decodedBooking.startDate, decodedBooking.endDate) || '—';
      const timeStr    = (decodedBooking.startTime && decodedBooking.endTime)
        ? `${Utils.formatTime12(decodedBooking.startTime)} – ${Utils.formatTime12(decodedBooking.endTime)}`
        : '—';

      if (emailPdfSummaryBoxEl) {
        emailPdfSummaryBoxEl.innerHTML = `
          <div><strong>Requester:</strong> ${Utils.escapeHtml(requester)} (${Utils.escapeHtml(decodedBooking.userType || 'Internal')})</div>
          <div><strong>Facility / Vehicle:</strong> ${Utils.escapeHtml(location)}</div>
          <div><strong>Date &amp; Time:</strong> ${Utils.escapeHtml(dateStr)} | ${Utils.escapeHtml(timeStr)}</div>
          ${decodedBooking.purpose ? `<div><strong>Purpose:</strong> ${Utils.escapeHtml(decodedBooking.purpose)}</div>` : ''}
          ${decodedBooking.assignedDriverName ? `<div><strong>Assigned Driver:</strong> ${Utils.escapeHtml(decodedBooking.assignedDriverName)}${decodedBooking.assignedDriverPhone ? ' (' + Utils.escapeHtml(decodedBooking.assignedDriverPhone) + ')' : ''}</div>` : ''}
        `;
      }

      if (emailPdfCopyNoteEl) {
        emailPdfCopyNoteEl.innerHTML = isExternal
          ? 'Please print and accomplish <strong>FOUR (4) COPIES</strong> of this form (Requesting Person, School Guard, Facility In-Charge, Comptroller) and attach the <strong>ORIGINAL COPY of the Letter of Intent</strong>.'
          : 'Please print and accomplish <strong>TWO (2) COPIES</strong> of this form (Requesting Person, Facility In-Charge) and secure the necessary approvals before the scheduled use.';
      }

      if (emailDownloadPdfBtn) {
        emailDownloadPdfBtn.onclick = () => {
          PdfService.downloadBookingPdf(decodedBooking);
        };
      }
      if (emailOpenPdfNewTabBtn) {
        emailOpenPdfNewTabBtn.onclick = () => {
          PdfService.openBookingPdfInNewTab(decodedBooking);
        };
      }
    } catch (err) {
      Logger.warn(LAYER, 'Could not process email PDF download link:', err);
    }
  })();

  // ---- Receipt Upload ----
  const receiptFileInput = document.getElementById('receiptFileInput');
  const receiptDropZone  = document.getElementById('receiptDropZone');
  const receiptFileName  = document.getElementById('receiptFileName');

  if (receiptFileInput) {
    receiptFileInput.addEventListener('change', () => {
      const file = receiptFileInput.files[0];
      if (file) {
        if (receiptFileName) {
          receiptFileName.textContent = '✓ ' + file.name;
          receiptFileName.style.display = 'block';
        }
        if (receiptDropZone) receiptDropZone.classList.add('has-file');
        BookingFormView.clearFieldError('receiptFileError');
      }
    });
  }

  if (receiptDropZone) {
    receiptDropZone.addEventListener('dragover', (e) => {
      e.preventDefault();
      receiptDropZone.style.borderColor = 'var(--navy)';
    });
    receiptDropZone.addEventListener('dragleave', () => {
      receiptDropZone.style.borderColor = '';
    });
    receiptDropZone.addEventListener('drop', (e) => {
      e.preventDefault();
      receiptDropZone.style.borderColor = '';
      if (e.dataTransfer.files.length > 0) {
        receiptFileInput.files = e.dataTransfer.files;
        receiptFileInput.dispatchEvent(new Event('change'));
      }
    });
  }

  if (receiptForm) {
    receiptForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (isReceiptSubmitting) return;

      ['receiptRefIdError', 'receiptEmailError', 'receiptFileError'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.classList.remove('visible');
      });

      const refId = document.getElementById('receiptRefId').value.trim().toUpperCase();
      const email = document.getElementById('receiptEmail').value.trim();
      const file  = receiptFileInput ? receiptFileInput.files[0] : null;

      let valid = true;
      if (!refId) { BookingFormView.showError('receiptRefIdError'); valid = false; }
      if (!email || !Utils.isValidEmail(email)) { BookingFormView.showError('receiptEmailError'); valid = false; }
      if (!file) { BookingFormView.showError('receiptFileError'); valid = false; }

      if (file && !(/^image\/(jpeg|jpg|png|webp)$/i.test(file.type) || /\.(jpe?g|png|webp)$/i.test(file.name || ''))) {
        BookingFormView.showError('receiptFileError', 'Receipt must be an image file (JPG or PNG)');
        valid = false;
      } else if (file && file.size > 5 * 1024 * 1024) {
        BookingFormView.showError('receiptFileError', 'File size must be under 5MB');
        valid = false;
      }

      if (!valid) return;

      const btn = document.getElementById('receiptSubmitBtn');
      isReceiptSubmitting = true;
      btn.disabled = true;
      btn.innerHTML = '<span class="spinner"></span> Verifying...';
      btn.classList.add('loading');

      try {
        const bookingData = typeof BookingModel.findForReceipt === 'function'
          ? await BookingModel.findForReceipt(refId, email)
          : await BookingModel.findByReferenceAndEmail(refId, email);
        if (!bookingData) {
          alert('No booking found with that Reference ID and Email. Please check your details and try again.');
          return;
        }

        if (bookingData.status !== 'Pending Payment') {
          if (bookingData.status === 'Payment Under Review') {
            alert('A receipt has already been uploaded for this booking. Please wait for admin approval.');
          } else if (bookingData.status === 'Approved') {
            alert('This booking has already been approved.');
          } else {
            alert('This booking cannot accept a receipt upload at this time. Current status: ' + Utils.formatStatusLabel(bookingData.status));
          }
          return;
        }

        btn.innerHTML = '<span class="spinner"></span> Processing...';

        const base64DataUrl = await new Promise((resolve, reject) => {
          const reader = new FileReader();
          reader.onload = (ev) => {
            const img = new Image();
            img.onload = () => {
              const canvas = document.createElement('canvas');
              const MAX_WIDTH  = 800;
              const MAX_HEIGHT = 800;
              let width  = img.width;
              let height = img.height;

              if (width > height) {
                if (width > MAX_WIDTH) {
                  height *= MAX_WIDTH / width;
                  width = MAX_WIDTH;
                }
              } else if (height > MAX_HEIGHT) {
                width *= MAX_HEIGHT / height;
                height = MAX_HEIGHT;
              }
              canvas.width  = width;
              canvas.height = height;
              const ctx = canvas.getContext('2d');
              ctx.drawImage(img, 0, 0, width, height);
              resolve(canvas.toDataURL('image/jpeg', 0.7));
            };
            img.onerror = reject;
            img.src = ev.target.result;
          };
          reader.onerror = reject;
          reader.readAsDataURL(file);
        });

        await BookingModel.saveReceipt(bookingData.id, base64DataUrl);

        if (receiptSuccessModal) receiptSuccessModal.classList.add('visible');
        receiptForm.reset();
        if (currentRequester) {
          const receiptEmailEl = document.getElementById('receiptEmail');
          if (receiptEmailEl) {
            receiptEmailEl.value = currentRequester.email || '';
            receiptEmailEl.readOnly = true;
          }
        }
        if (receiptFileName) receiptFileName.style.display = 'none';
        if (receiptDropZone) receiptDropZone.classList.remove('has-file');
        notifyPortalBookingsDirty();
      } catch (err) {
        Logger.error(LAYER, 'Receipt upload error:', err);
        if (err && (err.status === 401 || err.code === 'unauthenticated')) {
          handleRequesterSignedOut(false, 'Your session expired. Please sign in again to upload your receipt.');
        } else if (err && err.code === 'account-inactive') {
          handleRequesterSignedOut(true);
        } else {
          alert((err && err.message) || 'Failed to upload receipt. Please try again.');
        }
      } finally {
        isReceiptSubmitting = false;
        btn.disabled = false;
        btn.innerHTML = 'Submit Receipt';
        btn.classList.remove('loading');
      }
    });
  }

  // ---- Close Modals on Overlay Click ----
  const regSuccessModal      = document.getElementById('regSuccessModal');
  const regSuccessEmailEl    = document.getElementById('regSuccessEmail');
  const regSuccessMessageEl  = document.getElementById('regSuccessMessage');
  const regSuccessResendBtn  = document.getElementById('regSuccessResendBtn');
  const regSuccessResendStat = document.getElementById('regSuccessResendStatus');
  const regSuccessGoLoginBtn = document.getElementById('regSuccessGoLoginBtn');
  const reqUnverifiedResendWrap = document.getElementById('reqUnverifiedResendWrap');
  const reqInlineResendBtn   = document.getElementById('reqInlineResendBtn');
  let pendingVerificationEmail = '';
  let modalResendTimer = null;
  let inlineResendTimer = null;

  [successModal, extSuccessModal, receiptSuccessModal, (!isEmbeddedInPortal ? regSuccessModal : null)].forEach(modal => {
    if (modal) {
      modal.addEventListener('click', (e) => {
        if (e.target === modal) modal.classList.remove('visible');
      });
    }
  });

  // ============================================================
  // REQUESTER AUTHENTICATION GATE, PROFILE AUTO-FILL & MY BOOKINGS
  // ============================================================

  function showRequesterAlert(message, type = 'error') {
    if (!requesterAuthAlert) return;
    if (!message) {
      requesterAuthAlert.style.display = 'none';
      requesterAuthAlert.textContent = '';
      requesterAuthAlert.classList.remove('is-info', 'is-warning', 'is-success');
      if (reqUnverifiedResendWrap) reqUnverifiedResendWrap.style.display = 'none';
      return;
    }
    requesterAuthAlert.textContent = message;
    requesterAuthAlert.classList.remove('is-info', 'is-warning', 'is-success');
    if (type === 'info') requesterAuthAlert.classList.add('is-info');
    else if (type === 'warning') requesterAuthAlert.classList.add('is-warning');
    else if (type === 'success') requesterAuthAlert.classList.add('is-success');
    requesterAuthAlert.style.display = 'block';
  }

  function showRegModalResendStatus(message, isSuccess) {
    if (!regSuccessResendStat) return;
    if (!message) {
      regSuccessResendStat.className = 'reg-success-status';
      regSuccessResendStat.textContent = '';
      return;
    }
    regSuccessResendStat.className = `reg-success-status ${isSuccess ? 'is-success' : 'is-error'}`;
    regSuccessResendStat.textContent = message;
  }

  function startReqResendCooldown(btn, seconds, isModal) {
    if (!btn) return;
    const existing = isModal ? modalResendTimer : inlineResendTimer;
    if (existing) clearInterval(existing);
    let remaining = Math.max(1, Number(seconds) || 60);
    btn.disabled = true;
    btn.textContent = `Resend in ${remaining}s`;
    const timer = setInterval(() => {
      remaining -= 1;
      if (remaining <= 0) {
        clearInterval(timer);
        if (isModal) modalResendTimer = null;
        else inlineResendTimer = null;
        btn.disabled = false;
        btn.textContent = 'Resend Verification Email';
      } else {
        btn.textContent = `Resend in ${remaining}s`;
      }
    }, 1000);
    if (isModal) modalResendTimer = timer;
    else inlineResendTimer = timer;
  }

  function resetModalResendState() {
    if (modalResendTimer) {
      clearInterval(modalResendTimer);
      modalResendTimer = null;
    }
    if (regSuccessResendBtn) {
      regSuccessResendBtn.disabled = false;
      regSuccessResendBtn.textContent = 'Resend Verification Email';
    }
    showRegModalResendStatus('', false);
  }

  function openBookingRegSuccessModal(email, regResult) {
    pendingVerificationEmail = String(email || '').trim().toLowerCase();
    resetModalResendState();
    if (regSuccessEmailEl) regSuccessEmailEl.textContent = pendingVerificationEmail || '—';
    if (regSuccessMessageEl) {
      regSuccessMessageEl.textContent = (regResult && regResult.emailSent === false)
        ? 'Your account was created, but we could not send the verification email right now. Please click Resend Verification Email shortly.'
        : 'We sent an email verification link to your inbox. Please verify your email address before signing in.';
    }
    if (regSuccessModal) regSuccessModal.classList.add('visible');
  }

  async function triggerBookingResendVerification(targetEmail, btn, isModal) {
    const cleanEmail = String(targetEmail || '').trim().toLowerCase();
    if (!cleanEmail || !Utils.isValidEmail(cleanEmail)) {
      const msg = 'Please enter your registered email address first.';
      if (isModal) showRegModalResendStatus(msg, false);
      else showRequesterAlert(msg, 'warning');
      return;
    }
    if (btn) {
      btn.disabled = true;
      btn.textContent = 'Sending...';
    }
    if (isModal) showRegModalResendStatus('', false);
    try {
      const res = await RequesterAuthModel.resendVerification(cleanEmail);
      const okMsg = (res && res.message) || 'A fresh verification link has been sent to your email.';
      if (isModal) showRegModalResendStatus(okMsg, true);
      else showRequesterAlert(okMsg, 'success');
      startReqResendCooldown(btn, 60, isModal);
    } catch (err) {
      const errMsg = (err && err.message) || 'Could not resend verification email right now.';
      if (isModal) showRegModalResendStatus(errMsg, false);
      else showRequesterAlert(errMsg, 'error');
      const retrySec = err && err.status === 429 && err.data && err.data.retryAfterSeconds
        ? Number(err.data.retryAfterSeconds)
        : 0;
      if (retrySec > 0) {
        startReqResendCooldown(btn, retrySec, isModal);
      } else if (btn) {
        btn.disabled = false;
        btn.textContent = 'Resend Verification Email';
      }
    }
  }

  if (!isEmbeddedInPortal && regSuccessResendBtn) {
    regSuccessResendBtn.addEventListener('click', () => {
      triggerBookingResendVerification(pendingVerificationEmail, regSuccessResendBtn, true);
    });
  }

  if (!isEmbeddedInPortal && reqInlineResendBtn) {
    reqInlineResendBtn.addEventListener('click', () => {
      const typed = reqLoginEmail ? reqLoginEmail.value.trim().toLowerCase() : '';
      triggerBookingResendVerification(typed || pendingVerificationEmail, reqInlineResendBtn, false);
    });
  }

  if (!isEmbeddedInPortal && regSuccessGoLoginBtn) {
    regSuccessGoLoginBtn.addEventListener('click', () => {
      if (regSuccessModal) regSuccessModal.classList.remove('visible');
      switchAuthGateTab('login');
      if (reqLoginEmail && pendingVerificationEmail) reqLoginEmail.value = pendingVerificationEmail;
      if (reqLoginPassword) reqLoginPassword.focus();
    });
  }

  function switchAuthGateTab(tab) {
    const isRegister = tab === 'register';
    if (reqAuthTabLogin) {
      reqAuthTabLogin.classList.toggle('active', !isRegister);
      reqAuthTabLogin.setAttribute('aria-selected', String(!isRegister));
    }
    if (reqAuthTabRegister) {
      reqAuthTabRegister.classList.toggle('active', isRegister);
      reqAuthTabRegister.setAttribute('aria-selected', String(isRegister));
    }
    if (reqLoginPanel) reqLoginPanel.style.display = isRegister ? 'none' : 'block';
    if (reqRegisterPanel) reqRegisterPanel.style.display = isRegister ? 'block' : 'none';
    showRequesterAlert('');
  }

  if (reqAuthTabLogin) reqAuthTabLogin.addEventListener('click', () => switchAuthGateTab('login'));
  if (reqAuthTabRegister) reqAuthTabRegister.addEventListener('click', () => switchAuthGateTab('register'));

  if (reqRegContact) {
    Utils.stripNonDigitsInput(reqRegContact);
    reqRegContact.addEventListener('input', () => {
      const cleaned = reqRegContact.value.replace(/\D+/g, '').slice(0, 11);
      if (reqRegContact.value !== cleaned) reqRegContact.value = cleaned;
    });
  }

  [reqRegFirstName, reqRegLastName, reqRegMiddleInitial, reqRegAgencyName, reqRegOfficeName, reqRegPosition].forEach(el => {
    if (!el) return;
    el.addEventListener('input', () => {
      const upper = el.value.toUpperCase();
      if (upper === el.value) return;
      const start = el.selectionStart;
      const end = el.selectionEnd;
      el.value = upper;
      try { el.setSelectionRange(start, end); } catch (_) {}
    });
  });

  function populateRegOffices() {
    if (!reqRegCollegeSchool || !reqRegOfficeGroup) return;
    const cat = reqRegDepartment ? reqRegDepartment.value : '';
    const isInternal = !reqRegType || reqRegType.value === 'Internal';
    if (!isInternal || !cat) {
      reqRegOfficeGroup.style.display = 'none';
      reqRegCollegeSchool.innerHTML = '<option value="">Select Office / School</option>';
      return;
    }

    const matches = (loadedDepartments || []).filter(d => d && d.status === 'Active' && d.category === cat && d.name);
    if (matches.length === 0) {
      reqRegOfficeGroup.style.display = 'none';
      reqRegCollegeSchool.innerHTML = '<option value="">Select Office / School</option>';
      return;
    }

    reqRegCollegeSchool.innerHTML = '<option value="">Select Office / School</option>' + matches
      .map(d => `<option value="${Utils.escapeHtml(d.name)}" data-head-name="${Utils.escapeHtml(d.headName || '')}">${Utils.escapeHtml(d.name)}</option>`)
      .join('');
    reqRegOfficeGroup.style.display = 'block';
  }

  function updateRegTypeVisibility() {
    const isExternal = reqRegType && reqRegType.value === 'External';
    if (reqRegDeptGroup) reqRegDeptGroup.style.display = isExternal ? 'none' : 'block';
    if (reqRegAgencyGroup) reqRegAgencyGroup.style.display = isExternal ? 'block' : 'none';
    if (reqRegExtOfficeGroup) reqRegExtOfficeGroup.style.display = isExternal ? 'block' : 'none';
    if (reqRegEmailHint) {
      reqRegEmailHint.innerHTML = isExternal
        ? 'Enter an active email address where your External booking updates and PDFs will be sent.'
        : 'Internal accounts typically use <strong>@sic.edu.ph</strong> or <strong>@gmail.com</strong>.';
    }
    populateRegOffices();
  }

  if (reqRegType) reqRegType.addEventListener('change', updateRegTypeVisibility);
  if (reqRegDepartment) reqRegDepartment.addEventListener('change', populateRegOffices);
  updateRegTypeVisibility();

  function getProfileData(requester) {
    return (requester && typeof requester.requesterProfile === 'object' && requester.requesterProfile)
      ? requester.requesterProfile
      : (requester || {});
  }

  function applyRequesterDepartmentDefaults(requester, forceResetDefaults = false) {
    if (!requester) return;
    const rp = getProfileData(requester);
    const intDeptEl = document.getElementById('intDepartment');
    const savedParent = rp.parentDepartment || rp.department || '';
    if (intDeptEl && (forceResetDefaults || !intDeptEl.value)) {
      const hasOption = Boolean(savedParent) && Array.from(intDeptEl.options).some(o => o.value === savedParent);
      if (hasOption) {
        intDeptEl.value = savedParent;
      } else if (forceResetDefaults) {
        intDeptEl.value = '';
      }
      BookingFormView.updateIntDepartmentSchoolVisibility();
    }
    if (intCollegeSchoolEl && (forceResetDefaults || !intCollegeSchoolEl.value)) {
      const hasOfficeOpt = Boolean(rp.collegeSchool) && Array.from(intCollegeSchoolEl.options).some(o => o.value === rp.collegeSchool);
      if (hasOfficeOpt) {
        intCollegeSchoolEl.value = rp.collegeSchool;
      } else if (forceResetDefaults) {
        intCollegeSchoolEl.value = '';
      }
    }
    updateExpressSavedProfileState(requester);
  }

  function expandProfileFields(prefix) {
    const isExt = prefix === 'ext';
    userExpandedProfile[isExt ? 'ext' : 'int'] = true;
    const wrap = isExt ? extProfileFieldsWrap : intProfileFieldsWrap;
    const btn = isExt ? extToggleProfileEditBtn : intToggleProfileEditBtn;
    if (wrap) {
      wrap.classList.remove('is-collapsed');
      wrap.querySelectorAll('.error-message.visible').forEach(msg => {
        const group = msg.closest('.form-group');
        const field = window.BookingFormView && typeof BookingFormView.findVisibleField === 'function'
          ? BookingFormView.findVisibleField(group)
          : null;
        if (field) {
          field.classList.add('error');
        } else if (group) {
          const grid = group.querySelector('.equipment-grid, .receipt-file-upload');
          if (grid) grid.classList.add('error');
        }
      });
    }
    if (btn) {
      btn.textContent = 'Hide Details';
      btn.setAttribute('aria-expanded', 'true');
    }
  }

  function collapseProfileFields(prefix) {
    const isExt = prefix === 'ext';
    userExpandedProfile[isExt ? 'ext' : 'int'] = false;
    const wrap = isExt ? extProfileFieldsWrap : intProfileFieldsWrap;
    const btn = isExt ? extToggleProfileEditBtn : intToggleProfileEditBtn;
    if (wrap) wrap.classList.add('is-collapsed');
    if (btn) {
      btn.textContent = 'Edit Details';
      btn.setAttribute('aria-expanded', 'false');
    }
  }

  function updateExpressSavedProfileState(requester) {
    if (!requester) {
      if (intSavedProfileCard) intSavedProfileCard.style.display = 'none';
      if (extSavedProfileCard) extSavedProfileCard.style.display = 'none';
      if (intProfileFieldsWrap) intProfileFieldsWrap.classList.remove('is-collapsed');
      if (extProfileFieldsWrap) extProfileFieldsWrap.classList.remove('is-collapsed');
      return;
    }

    // Internal Express Readiness
    const intFirst = (document.getElementById('intFirstName')?.value || '').trim();
    const intLast = (document.getElementById('intLastName')?.value || '').trim();
    const intDept = (document.getElementById('intDepartment')?.value || '').trim();
    const intHasOffices = intCollegeSchoolEl && intCollegeSchoolEl.dataset.hasOffices === '1';
    const intSchool = (intCollegeSchoolEl?.value || '').trim();
    const intPos = (document.getElementById('intPosition')?.value || '').trim();
    const intContact = (document.getElementById('intContact')?.value || '').trim();
    const intEmail = (document.getElementById('intEmail')?.value || '').trim();

    const intReady = Boolean(
      intFirst && intLast && intDept && (!intHasOffices || intSchool) &&
      intPos && Utils.isValidPhMobile(intContact) && Utils.isValidEmail(intEmail)
    );

    if (intSavedProfileCard) {
      if (intReady) {
        const parts = [
          requester.fullName || `${intLast}, ${intFirst}`,
          intSchool ? `${intDept} (${intSchool})` : intDept,
          intPos,
          intContact,
          intEmail
        ].filter(Boolean);
        if (intSavedProfileSummary) intSavedProfileSummary.textContent = parts.join(' · ');
        intSavedProfileCard.style.display = 'flex';
        if (!userExpandedProfile.int) {
          collapseProfileFields('int');
        }
      } else {
        intSavedProfileCard.style.display = 'none';
        if (intProfileFieldsWrap) intProfileFieldsWrap.classList.remove('is-collapsed');
      }
    }

    // External Express Readiness
    const extFirst = (document.getElementById('extFirstName')?.value || '').trim();
    const extLast = (document.getElementById('extLastName')?.value || '').trim();
    const extType = (document.getElementById('extAgencyType')?.value || '').trim();
    const extTypeOther = (document.getElementById('extAgencyTypeOther')?.value || '').trim();
    const extAgency = (document.getElementById('extAgencyName')?.value || '').trim();
    const extContact = (document.getElementById('extContact')?.value || '').trim();
    const extEmail = (document.getElementById('extEmail')?.value || '').trim();
    const hasSavedExtAddr = Boolean(window.AddressService && typeof AddressService.hasSavedAddress === 'function' && AddressService.hasSavedAddress());

    const extReady = Boolean(
      extFirst && extLast && extType && (!extType.startsWith('Other') || extTypeOther) &&
      Utils.isValidPhMobile(extContact) && Utils.isValidEmail(extEmail) && hasSavedExtAddr
    );

    if (extSavedProfileCard) {
      if (extReady) {
        const rp = getProfileData(requester);
        const parts = [
          requester.fullName || `${extLast}, ${extFirst}`,
          extAgency && extAgency !== 'N/A' ? extAgency : (extType.startsWith('Other') ? extTypeOther : extType),
          extContact,
          extEmail,
          rp.shortAddress || rp.address || ''
        ].filter(Boolean);
        if (extSavedProfileSummary) extSavedProfileSummary.textContent = parts.join(' · ');
        extSavedProfileCard.style.display = 'flex';
        if (!userExpandedProfile.ext) {
          collapseProfileFields('ext');
        }
      } else {
        extSavedProfileCard.style.display = 'none';
        if (extProfileFieldsWrap) extProfileFieldsWrap.classList.remove('is-collapsed');
      }
    }
  }

  if (intToggleProfileEditBtn && intProfileFieldsWrap) {
    intToggleProfileEditBtn.addEventListener('click', () => {
      if (intProfileFieldsWrap.classList.contains('is-collapsed')) {
        expandProfileFields('int');
      } else {
        collapseProfileFields('int');
      }
    });
  }

  if (extToggleProfileEditBtn && extProfileFieldsWrap) {
    extToggleProfileEditBtn.addEventListener('click', () => {
      if (extProfileFieldsWrap.classList.contains('is-collapsed')) {
        expandProfileFields('ext');
      } else {
        collapseProfileFields('ext');
      }
    });
  }

  function syncMissingRequesterProfile(kind, submitted) {
    if (!currentRequester || !window.RequesterAuthModel || typeof RequesterAuthModel.updateProfile !== 'function') return;
    const rp = getProfileData(currentRequester);
    const expectedType = rp.requesterType === 'External' ? 'External' : 'Internal';
    if (expectedType !== kind) return;

    const patch = {};
    const curPos = String(currentRequester.position || '').trim();
    const isDefaultPos = !curPos || curPos === 'Internal Requester' || curPos === 'External Requester';
    if (isDefaultPos && submitted.position && submitted.position !== 'N/A') {
      patch.position = submitted.position;
    }

    if (kind === 'Internal') {
      if (!rp.parentDepartment && submitted.parentDepartment) patch.parentDepartment = submitted.parentDepartment;
      if (!rp.department && submitted.department) patch.department = submitted.department;
      if (!rp.collegeSchool && submitted.collegeSchool) patch.collegeSchool = submitted.collegeSchool;
      if (!rp.officeHead && submitted.officeHead) patch.officeHead = submitted.officeHead;
    } else {
      if (!rp.agencyType && submitted.agencyType) patch.agencyType = submitted.agencyType;
      if (!rp.agencyName && submitted.agencyName && submitted.agencyName !== 'N/A') patch.agencyName = submitted.agencyName;
      if (!rp.officeName && submitted.officeName && submitted.officeName !== 'N/A') patch.officeName = submitted.officeName;
      if (!rp.address && submitted.address) {
        patch.address = submitted.address;
        patch.shortAddress = submitted.shortAddress || submitted.address;
        if (submitted.addressDetails) patch.addressDetails = submitted.addressDetails;
      }
    }

    if (Object.keys(patch).length === 0) return;

    RequesterAuthModel.updateProfile(patch)
      .then(updated => {
        if (updated) {
          currentRequester = updated;
          broadcastRequesterAuthChanged(updated);
          prefillRequesterFields(updated, true);
        }
      })
      .catch(err => Logger.warn(LAYER, 'Non-blocking profile default sync skipped:', err));
  }

  function prefillRequesterFields(requester, forceResetDefaults = false) {
    if (!requester) return;
    const rp = getProfileData(requester);

    const setField = (id, value, force = false) => {
      const el = document.getElementById(id);
      if (!el || value === undefined || value === null) return;
      const valStr = String(value);
      if (force || !String(el.value || '').trim()) {
        el.value = valStr;
      }
    };

    const setLockedEmail = (id, email) => {
      const el = document.getElementById(id);
      if (!el) return;
      el.value = String(email || '').trim();
      el.readOnly = true;
    };

    setLockedEmail('intEmail', requester.email);
    setLockedEmail('extEmail', requester.email);
    setLockedEmail('receiptEmail', requester.email);

    const mi = requester.middleInitial && requester.middleInitial !== 'N/A'
      ? requester.middleInitial
      : 'N/A';

    setField('intFirstName', (requester.firstName || '').toUpperCase(), forceResetDefaults);
    setField('intLastName', (requester.lastName || '').toUpperCase(), forceResetDefaults);
    setField('intMiddleInitial', mi, forceResetDefaults);
    setField('intContact', requester.contactNumber || '', forceResetDefaults);
    const hasCustomPos = Boolean(requester.position && requester.position !== 'Internal Requester' && requester.position !== 'External Requester');
    if (hasCustomPos) {
      setField('intPosition', requester.position.toUpperCase(), forceResetDefaults);
      setField('extPosition', requester.position.toUpperCase(), forceResetDefaults);
    } else if (forceResetDefaults) {
      setField('intPosition', '', true);
      setField('extPosition', '', true);
    }

    setField('extFirstName', (requester.firstName || '').toUpperCase(), forceResetDefaults);
    setField('extLastName', (requester.lastName || '').toUpperCase(), forceResetDefaults);
    setField('extMiddleInitial', mi, forceResetDefaults);
    setField('extContact', requester.contactNumber || '', forceResetDefaults);
    const extAgencyTypeEl = document.getElementById('extAgencyType');
    if (extAgencyTypeEl && (forceResetDefaults || !extAgencyTypeEl.value)) {
      if (rp.agencyType) {
        const hasOpt = Array.from(extAgencyTypeEl.options).some(o => o.value === rp.agencyType);
        if (hasOpt) {
          extAgencyTypeEl.value = rp.agencyType;
          setField('extAgencyTypeOther', '', true);
        } else {
          extAgencyTypeEl.value = 'Other Private Organization';
          setField('extAgencyTypeOther', rp.agencyType, true);
        }
      } else if (forceResetDefaults) {
        extAgencyTypeEl.value = '';
        setField('extAgencyTypeOther', '', true);
      }
      BookingFormView.updateExtAgencyOtherVisibility();
    }
    if (rp.agencyName) setField('extAgencyName', String(rp.agencyName).toUpperCase(), forceResetDefaults);
    else if (forceResetDefaults) setField('extAgencyName', '', true);
    if (rp.officeName) setField('extOfficeName', String(rp.officeName).toUpperCase(), forceResetDefaults);
    else if (forceResetDefaults) setField('extOfficeName', '', true);
    if (window.AddressService && typeof AddressService.applySavedAddress === 'function') {
      if (forceResetDefaults || (typeof AddressService.hasSavedAddress !== 'function' || !AddressService.hasSavedAddress())) {
        AddressService.applySavedAddress(
          rp.address ? (rp.addressDetails || null) : null,
          rp.address || '',
          rp.shortAddress || rp.address || ''
        );
      }
    }

    applyRequesterDepartmentDefaults(requester, forceResetDefaults);
    updateExpressSavedProfileState(requester);
  }

  function applyAuthenticatedRequester(requester, options = {}) {
    const wasSignedOut = !currentRequester;
    const accountChanged = Boolean(currentRequester && requester && String(currentRequester.uid) !== String(requester.uid));
    currentRequester = requester;
    if (!options.fromPortalEvent) {
      broadcastRequesterAuthChanged(requester);
    }
    if (isEmailPdfMode) return;

    if (requesterAuthGate) requesterAuthGate.style.display = 'none';
    if (requesterAccountBarWrap) requesterAccountBarWrap.style.display = 'block';
    if (userTypeToggleEl) userTypeToggleEl.style.display = 'flex';

    const reqType = getRequesterAccountType(requester);
    if (reqBarTypeBadge) {
      reqBarTypeBadge.textContent = reqType;
      reqBarTypeBadge.className = `user-badge ${reqType === 'External' ? 'external' : 'internal'}`;
    }
    if (reqBarName) reqBarName.textContent = requester.fullName || requester.email || 'Requester';
    if (reqBarEmail) reqBarEmail.textContent = requester.email || '';

    applyRequesterRoleLocks(requester);
    prefillRequesterFields(requester, Boolean(options.forcePrefill || wasSignedOut || accountChanged));

    const defaultTab = reqType === 'External' ? 'external' : 'internal';
    if (options.autoSwitchTab && !hasExplicitTab && !userSelectedBookingTab) {
      switchBookingTab(defaultTab);
    } else if (wasSignedOut || options.autoSwitchTab) {
      switchBookingTab(resolveAllowedTab(activeBookingTab, requester));
    } else {
      switchBookingTab(resolveAllowedTab(activeBookingTab, requester));
    }

    if (prefillFacility) applyPrefillFacilityIfNeeded();
    if (prefillRef && reqType === 'External') applyPrefillReceiptRefIfNeeded();
  }

  function handleRequesterSignedOut(revoked = false, customMsg = '', options = {}) {
    currentRequester = null;
    userSelectedBookingTab = false;
    userExpandedProfile = { int: false, ext: false };
    window._myRequesterBookings = [];
    if (intForm) intForm.reset();
    if (extForm) extForm.reset();
    if (receiptForm) receiptForm.reset();
    applyRequesterRoleLocks(null);
    if (window.AddressService && typeof AddressService.applySavedAddress === 'function') {
      AddressService.applySavedAddress(null, '', '');
    }
    if (!options.fromPortalEvent) {
      broadcastRequesterAuthChanged(null);
    }
    updateExpressSavedProfileState(null);
    if (isEmailPdfMode) return;

    if (requesterAccountBarWrap) requesterAccountBarWrap.style.display = 'none';
    if (userTypeToggleEl) userTypeToggleEl.style.display = 'none';
    if (internalForm) internalForm.style.display = 'none';
    if (externalForm) externalForm.style.display = 'none';
    if (receiptUploadSection) receiptUploadSection.style.display = 'none';
    if (myBookingsSection) myBookingsSection.style.display = 'none';
    if (requesterAuthGate) requesterAuthGate.style.display = 'block';

    if (revoked) {
      showRequesterAlert('Your requester account has been deactivated by an administrator. Please contact the Facility-In-Charge.', 'warning');
    } else if (customMsg) {
      showRequesterAlert(customMsg, 'error');
    }
  }

  async function loadMyBookings() {
    if (!myBookingsBody || !currentRequester || !window.RequesterAuthModel) return;
    myBookingsBody.innerHTML = '<p style="color:var(--gray-400); text-align:center; padding:var(--space-lg) 0;">Loading your reservations...</p>';

    try {
      const bookings = await RequesterAuthModel.getMyBookings();
      if (!bookings || bookings.length === 0) {
        const formLabel = getRequesterAccountType(currentRequester) === 'External' ? 'External User' : 'Internal User';
        myBookingsBody.innerHTML = `
          <div class="my-bookings-empty">
            <p style="margin-bottom:var(--space-sm); color:var(--p-ink); font-weight:600;">No reservations submitted under your account yet.</p>
            <p style="font-size:0.86rem; color:var(--p-muted);">Switch to the ${formLabel} tab above to create your first reservation request.</p>
          </div>
        `;
        return;
      }

      myBookingsBody.innerHTML = bookings.map(b => {
        const refId      = Utils.escapeHtml(b.referenceId || b.id || '—');
        const typeLabel  = b.userType === 'External' ? 'External' : 'Internal';
        const typeClass  = typeLabel === 'External' ? 'external' : 'internal';
        const locLabel   = Utils.escapeHtml(Utils.getBookingLocation(b, b.facility || '—'));
        const sDate      = b.startDate || b.date || '';
        const eDate      = b.endDate || sDate;
        const dateText   = Utils.escapeHtml(Utils.formatDateRange(sDate, eDate) || '—');
        const timeText   = Utils.escapeHtml(Utils.formatTimeRange12(b.startTime, b.endTime));
        const purposeTxt = Utils.escapeHtml(b.purpose || '');
        const statusRaw  = String(b.status || 'Pending');
        const statusLbl  = Utils.escapeHtml(Utils.formatStatusLabel(statusRaw));
        const badgeClass = statusRaw === 'Approved'
          ? 'approved'
          : (statusRaw === 'Rejected' ? 'rejected' : 'pending');

        let extraHtml = '';
        if (statusRaw === 'Approved' && b.assignedDriverName) {
          extraHtml += `<div class="my-booking-note is-approved"><strong>Assigned Driver:</strong> ${Utils.escapeHtml(b.assignedDriverName)}${b.assignedDriverPhone ? ' (' + Utils.escapeHtml(b.assignedDriverPhone) + ')' : ''}</div>`;
        }
        if (statusRaw === 'Rejected' && b.denialReason) {
          extraHtml += `<div class="my-booking-note is-rejected"><strong>Reason for Denial:</strong> ${Utils.escapeHtml(b.denialReason)}</div>`;
        }

        const safeId = Utils.escapeHtml(b.id);
        let actionsHtml = '';
        if (statusRaw === 'Pending Payment') {
          actionsHtml += `<button type="button" class="btn btn-primary btn-sm my-booking-receipt-btn" data-ref="${refId}">Upload Receipt</button>`;
        }
        if (statusRaw === 'Approved') {
          actionsHtml += `<button type="button" class="btn btn-outline btn-sm my-booking-pdf-btn" data-booking-id="${safeId}">Download Official PDF</button>`;
        }

        return `
          <div class="my-booking-card">
            <div class="my-booking-top">
              <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                <span class="my-booking-ref">${refId}</span>
                <span class="user-badge ${typeClass}" style="font-size:0.72rem;">${typeLabel}</span>
              </div>
              <span class="status-badge ${badgeClass}"><span class="status-dot"></span> ${statusLbl}</span>
            </div>
            <div class="my-booking-meta">
              <div><strong>Venue / Vehicle:</strong> ${locLabel}</div>
              <div><strong>Schedule:</strong> ${dateText} &middot; ${timeText}</div>
              ${purposeTxt ? `<div><strong>Purpose:</strong> ${purposeTxt}</div>` : ''}
            </div>
            ${extraHtml}
            ${actionsHtml ? `<div class="my-booking-actions">${actionsHtml}</div>` : ''}
          </div>
        `;
      }).join('');

      window._myRequesterBookings = bookings;
    } catch (err) {
      Logger.warn(LAYER, 'Could not load My Bookings:', err);
      if (err && (err.status === 401 || err.code === 'unauthenticated')) {
        handleRequesterSignedOut(false, 'Please sign in to view your bookings.');
        return;
      }
      myBookingsBody.innerHTML = `<p style="color:var(--danger); text-align:center; padding:var(--space-md) 0;">${Utils.escapeHtml((err && err.message) || 'Could not load your reservations right now. Please try again.')}</p>`;
    }
  }

  if (myBookingsBody) {
    myBookingsBody.addEventListener('click', (e) => {
      const receiptBtn = e.target.closest('.my-booking-receipt-btn');
      if (receiptBtn) {
        const ref = receiptBtn.dataset.ref || '';
        switchBookingTab('receipt', true);
        const refInput = document.getElementById('receiptRefId');
        const emailInput = document.getElementById('receiptEmail');
        if (refInput && ref) refInput.value = ref;
        if (emailInput && currentRequester) {
          emailInput.value = currentRequester.email || '';
          emailInput.readOnly = true;
        }
        if (receiptUploadSection) receiptUploadSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
        return;
      }

      const pdfBtn = e.target.closest('.my-booking-pdf-btn');
      if (pdfBtn) {
        const bookingId = pdfBtn.dataset.bookingId;
        const list = window._myRequesterBookings || [];
        const match = list.find(item => String(item.id) === String(bookingId));
        if (match && window.PdfService && typeof PdfService.downloadBookingPdf === 'function') {
          PdfService.downloadBookingPdf(match);
        }
      }
    });
  }

  if (refreshMyBookingsBtn) {
    refreshMyBookingsBtn.addEventListener('click', () => loadMyBookings());
  }

  if (requesterLoginForm) {
    requesterLoginForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const email = reqLoginEmail ? reqLoginEmail.value.trim().toLowerCase() : '';
      const password = reqLoginPassword ? reqLoginPassword.value : '';

      if (!email || !Utils.isValidEmail(email)) {
        showRequesterAlert('Please enter a valid email address.');
        if (reqLoginEmail) reqLoginEmail.focus();
        return;
      }
      if (!password) {
        showRequesterAlert('Please enter your password.');
        if (reqLoginPassword) reqLoginPassword.focus();
        return;
      }

      showRequesterAlert('');
      if (reqLoginSubmitBtn) {
        reqLoginSubmitBtn.disabled = true;
        reqLoginSubmitBtn.innerHTML = '<span class="spinner"></span> Signing In...';
      }

      try {
        const user = await RequesterAuthModel.login(email, password);
        if (user) {
          applyAuthenticatedRequester(user, { autoSwitchTab: true, forcePrefill: true });
          requesterLoginForm.reset();
        }
      } catch (err) {
        if (err && err.code === 'email-unverified') {
          pendingVerificationEmail = (err.data && err.data.email) ? String(err.data.email).trim().toLowerCase() : email;
          showRequesterAlert(err.message || 'Please verify your email address before signing in.', 'warning');
          if (reqUnverifiedResendWrap) reqUnverifiedResendWrap.style.display = 'flex';
        } else {
          showRequesterAlert((err && err.message) || 'Invalid email or password. Please try again.');
        }
      } finally {
        if (reqLoginSubmitBtn) {
          reqLoginSubmitBtn.disabled = false;
          reqLoginSubmitBtn.innerHTML = 'Sign In &amp; Continue';
        }
      }
    });
  }

  if (requesterRegisterForm) {
    requesterRegisterForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const requesterType = reqRegType && reqRegType.value === 'External' ? 'External' : 'Internal';
      const firstName     = reqRegFirstName ? reqRegFirstName.value.trim().toUpperCase() : '';
      const lastName      = reqRegLastName ? reqRegLastName.value.trim().toUpperCase() : '';
      const rawMi         = reqRegMiddleInitial ? reqRegMiddleInitial.value.trim().replace(/\.+$/, '') : '';
      const middleInitial = Utils.orNA(rawMi);
      const email         = reqRegEmail ? reqRegEmail.value.trim().toLowerCase() : '';
      const contactNumber = reqRegContact ? reqRegContact.value.trim() : '';
      const password      = reqRegPassword ? reqRegPassword.value : '';
      const pwdConfirm    = reqRegPasswordConfirm ? reqRegPasswordConfirm.value : '';
      const position      = reqRegPosition ? reqRegPosition.value.trim().toUpperCase() : '';

      if (!firstName) { showRequesterAlert('Please enter your first name.'); if (reqRegFirstName) reqRegFirstName.focus(); return; }
      if (!lastName)  { showRequesterAlert('Please enter your last name.'); if (reqRegLastName) reqRegLastName.focus(); return; }
      if (!email || !Utils.isValidEmail(email)) { showRequesterAlert('Please enter a valid email address.'); if (reqRegEmail) reqRegEmail.focus(); return; }
      if (requesterType === 'Internal' && !Utils.isAllowedInternalEmail(email)) {
        showRequesterAlert('Internal requester accounts require an @sic.edu.ph or @gmail.com email address.');
        if (reqRegEmail) reqRegEmail.focus();
        return;
      }
      if (!Utils.isValidPhMobile(contactNumber)) {
        showRequesterAlert('Contact number must be an 11-digit Philippine mobile number starting with 09 (e.g. 09171234567).');
        if (reqRegContact) reqRegContact.focus();
        return;
      }
      if (!password || password.length < 8 || !/[A-Za-z]/.test(password) || !/\d/.test(password)) {
        showRequesterAlert('Password must be at least 8 characters and include at least one letter and one number.');
        if (reqRegPassword) reqRegPassword.focus();
        return;
      }
      if (password !== pwdConfirm) {
        showRequesterAlert('Passwords do not match.');
        if (reqRegPasswordConfirm) reqRegPasswordConfirm.focus();
        return;
      }

      const payload = {
        requesterType,
        firstName,
        lastName,
        middleInitial,
        email,
        contactNumber,
        password,
        passwordConfirmation: pwdConfirm,
        position
      };

      if (requesterType === 'Internal') {
        const dept = reqRegDepartment ? reqRegDepartment.value : '';
        const office = reqRegCollegeSchool ? reqRegCollegeSchool.value : '';
        let officeHead = '';
        if (reqRegCollegeSchool && reqRegCollegeSchool.selectedIndex >= 0) {
          const opt = reqRegCollegeSchool.options[reqRegCollegeSchool.selectedIndex];
          officeHead = opt && opt.dataset ? String(opt.dataset.headName || '').trim().toUpperCase() : '';
        }
        if (dept) {
          payload.parentDepartment = dept;
          payload.department = office || dept;
        }
        if (office) payload.collegeSchool = office;
        if (officeHead) payload.officeHead = officeHead;
      } else {
        const agencyName = reqRegAgencyName ? reqRegAgencyName.value.trim().toUpperCase() : '';
        const officeName = reqRegOfficeName ? reqRegOfficeName.value.trim().toUpperCase() : '';
        if (agencyName) payload.agencyName = agencyName;
        if (officeName) payload.officeName = officeName;
      }

      showRequesterAlert('');
      if (reqRegisterSubmitBtn) {
        reqRegisterSubmitBtn.disabled = true;
        reqRegisterSubmitBtn.innerHTML = '<span class="spinner"></span> Creating Account...';
      }

      try {
        const regResult = await RequesterAuthModel.register(payload);
        if (regResult && regResult.user) {
          requesterRegisterForm.reset();
          updateRegTypeVisibility();
          if (regResult.requiresVerification) {
            openBookingRegSuccessModal(regResult.user.email || email, regResult);
            return;
          }
          applyAuthenticatedRequester(regResult.user, { autoSwitchTab: true, forcePrefill: true });
        }
      } catch (err) {
        showRequesterAlert((err && err.message) || 'Could not register account. Please review your details and try again.');
      } finally {
        if (reqRegisterSubmitBtn) {
          reqRegisterSubmitBtn.disabled = false;
          reqRegisterSubmitBtn.innerHTML = 'Create Account &amp; Continue';
        }
      }
    });
  }

  if (reqSignOutBtn) {
    reqSignOutBtn.addEventListener('click', async () => {
      reqSignOutBtn.disabled = true;
      try {
        await RequesterAuthModel.logout();
      } finally {
        reqSignOutBtn.disabled = false;
        userSelectedBookingTab = false;
        handleRequesterSignedOut(false);
        showRequesterAlert('You have signed out of your requester account.', 'info');
      }
    });
  }

  window.PortalBookingBridge = {
    prepareNewBooking({ date = '', facility = '' } = {}) {
      showBookingRoleNotice('');
      if (currentRequester) {
        switchBookingTab(getRequesterAccountType(currentRequester) === 'External' ? 'external' : 'internal');
      }
      if (date) {
        ['intStartDate', 'intEndDate', 'extStartDate', 'extEndDate'].forEach(id => {
          const el = document.getElementById(id);
          if (el) el.value = date;
        });
      }
      if (facility) {
        pendingBridgeFacility = loadedFacilities.length > 0 ? '' : facility;
        applyFacilitySelection(facility);
      } else {
        pendingBridgeFacility = '';
      }
      applyDateRangeMinConstraints('intStartDate', 'intEndDate');
      applyDateRangeMinConstraints('extStartDate', 'extEndDate');
      if (currentRequester && getRequesterAccountType(currentRequester) === 'External') {
        runExtConflictCheck();
      } else {
        runIntConflictCheck();
      }
    },
    prepareReceiptUpload(refId = '') {
      const receiptRefEl = document.getElementById('receiptRefId');
      if (receiptRefEl && refId) {
        receiptRefEl.value = String(refId).trim().toUpperCase();
      }
      if (currentRequester) {
        const receiptEmailEl = document.getElementById('receiptEmail');
        if (receiptEmailEl) {
          receiptEmailEl.value = currentRequester.email || '';
          receiptEmailEl.readOnly = true;
        }
      }
    }
  };

  window.addEventListener('sic:requester-revoked', () => {
    handleRequesterSignedOut(true, '', { fromPortalEvent: isEmbeddedInPortal });
  });

  if (isEmbeddedInPortal) {
    window.addEventListener('sic:requester-auth-changed', (ev) => {
      const detail = ev && ev.detail ? ev.detail : {};
      if (detail.source === 'booking') return;
      const user = detail.user || null;
      if (user) {
        applyAuthenticatedRequester(user, {
          autoSwitchTab: !currentRequester,
          forcePrefill: Boolean(detail.profileUpdated),
          fromPortalEvent: true
        });
      } else {
        handleRequesterSignedOut(false, '', { fromPortalEvent: true });
      }
    });
  } else if (!isEmailPdfMode && window.RequesterAuthModel) {
    RequesterAuthModel.listenSession((user, meta = {}) => {
      if (meta && meta.revoked) {
        handleRequesterSignedOut(true);
        return;
      }
      if (user) {
        applyAuthenticatedRequester(user, { autoSwitchTab: !currentRequester });
      } else {
        handleRequesterSignedOut(false);
      }
    });
  }
})();

