/* ============================================================
   Requester Portal Controller — San Isidro College Reservation System
   Controller Layer (resources/js/controllers/portal-controller.js)
   Manages Requester Sign-In/Register, My Reservations (KPIs,
   search, status filters, Upload Receipt, Official PDF, Book Again),
   Embedded Live Calendar (All Campus vs My Bookings), and
   Profile & Password updates on /portal.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'PortalController';

  // ---- State ----
  let currentRequester = null;
  let loadedDepartments = [];
  let myBookings = [];
  let activeStatusFilter = 'all';
  let searchQuery = '';
  let activePortalTab = 'reservations';

  // Embedded Calendar State
  let portalCalendar = null;
  let activeFacilities = [];
  let calendarColorMap = null;
  let campusScheduleBookings = [];
  let calendarScope = 'all'; // 'all' | 'mine'
  let bookingPolicy = (window.SettingsModel && typeof SettingsModel.normalizeBookingPolicy === 'function')
    ? SettingsModel.normalizeBookingPolicy(window.SIC_BOOKING_POLICY)
    : { enforceWorkingHours: true, enforceAdvanceNotice: true, allowBackdateBooking: false };
  let unsubCampusSchedule = null;

  // ---- Safe Post-Login Redirect Whitelist & Deep-Link Params ----
  const urlParams = new URLSearchParams(window.location.search);
  const nextParam = String(urlParams.get('next') || '').trim().toLowerCase();
  const verifiedParam = String(urlParams.get('verified') || '').trim().toLowerCase();
  const initialTabParam = String(urlParams.get('tab') || '').trim().toLowerCase();
  const initialDateParam = String(urlParams.get('date') || '').trim();
  const initialFacilityParam = String(urlParams.get('facility') || '').trim();
  const initialRefParam = String(urlParams.get('ref') || '').trim().toUpperCase();
  let initialDeepLinkApplied = false;
  let pendingVerificationEmail = '';
  let modalResendTimer = null;
  let inlineResendTimer = null;

  function redirectIfRequested() {
    if (nextParam === 'booking') {
      window.location.href = window.ApiClient ? ApiClient.url('booking') : '/booking';
      return true;
    }
    return false;
  }

  function getProfileData(user) {
    return (user && typeof user.requesterProfile === 'object' && user.requesterProfile)
      ? user.requesterProfile
      : (user || {});
  }

  function broadcastAuthChanged(user, meta = {}) {
    try {
      window.dispatchEvent(new CustomEvent('sic:requester-auth-changed', {
        detail: {
          user,
          source: 'portal',
          profileUpdated: Boolean(meta && meta.profileUpdated)
        }
      }));
    } catch (_) {}
  }

  // ---- DOM References ----
  const authGate              = document.getElementById('portalAuthGate');
  const dashboardEl           = document.getElementById('portalDashboard');
  const headerActionsEl       = document.getElementById('portalHeaderActions');
  const authAlertEl           = document.getElementById('portalAuthAlert');
  const unverifiedResendWrap  = document.getElementById('portalUnverifiedResendWrap');
  const inlineResendBtn       = document.getElementById('portalInlineResendBtn');
  const regSuccessModal       = document.getElementById('regSuccessModal');
  const regSuccessEmailEl     = document.getElementById('regSuccessEmail');
  const regSuccessMessageEl   = document.getElementById('regSuccessMessage');
  const regSuccessResendBtn   = document.getElementById('regSuccessResendBtn');
  const regSuccessResendStat  = document.getElementById('regSuccessResendStatus');
  const regSuccessGoLoginBtn  = document.getElementById('regSuccessGoLoginBtn');

  const tabLoginBtn      = document.getElementById('portalAuthTabLogin');
  const tabRegisterBtn   = document.getElementById('portalAuthTabRegister');
  const loginPanel       = document.getElementById('portalLoginPanel');
  const registerPanel    = document.getElementById('portalRegisterPanel');
  const loginForm        = document.getElementById('portalLoginForm');
  const registerForm     = document.getElementById('portalRegisterForm');

  const regTypeEl        = document.getElementById('portalRegType');
  const regFirstEl       = document.getElementById('portalRegFirstName');
  const regLastEl        = document.getElementById('portalRegLastName');
  const regMidEl         = document.getElementById('portalRegMiddleInitial');
  const regEmailEl       = document.getElementById('portalRegEmail');
  const regEmailHintEl   = document.getElementById('portalRegEmailHint');
  const regContactEl     = document.getElementById('portalRegContact');
  const regDeptGroup     = document.getElementById('portalRegDeptGroup');
  const regDeptEl        = document.getElementById('portalRegDepartment');
  const regOfficeGroup   = document.getElementById('portalRegOfficeGroup');
  const regSchoolEl      = document.getElementById('portalRegCollegeSchool');
  const regAgencyGroup   = document.getElementById('portalRegAgencyGroup');
  const regAgencyEl      = document.getElementById('portalRegAgencyName');
  const regExtOfficeGrp  = document.getElementById('portalRegExtOfficeGroup');
  const regExtOfficeEl   = document.getElementById('portalRegOfficeName');
  const regPosEl         = document.getElementById('portalRegPosition');
  const regPwdEl         = document.getElementById('portalRegPassword');
  const regPwdConfEl     = document.getElementById('portalRegPasswordConfirm');

  const welcomeNameEl         = document.getElementById('portalWelcomeName');
  const accountEmailEl        = document.getElementById('portalAccountEmail');
  const typeBadgeEl           = document.getElementById('portalTypeBadge');
  const signOutBtn            = document.getElementById('portalSignOutBtn');
  const portalSidebarEl       = document.getElementById('portalSidebar');
  const portalBackdropEl      = document.getElementById('portalSidebarBackdrop');
  const portalMobileMenuBtn   = document.getElementById('portalMobileMenuBtn');
  const portalSidebarReceipt  = document.getElementById('portalSidebarReceiptLink');
  const portalTopbarTitle     = document.getElementById('portalTopbarTitle');
  const portalTopbarSubtitle  = document.getElementById('portalTopbarSubtitle');
  const kpiPaymentCard        = document.getElementById('kpiPaymentCard');
  const externalOnlyFilters   = document.querySelectorAll('.portal-external-only');

  const kpiTotalEl       = document.getElementById('kpiTotal');
  const kpiPendingEl     = document.getElementById('kpiPending');
  const kpiPaymentEl     = document.getElementById('kpiPendingPayment');
  const kpiApprovedEl    = document.getElementById('kpiApproved');
  const kpiRejectedEl    = document.getElementById('kpiRejected');

  const portalTabBtns     = document.querySelectorAll('.portal-tab-btn');
  const portalNewBookBtn  = document.getElementById('portalNewBookingBtn');
  const panelReservations = document.getElementById('portalReservationsPanel');
  const panelNewBooking   = document.getElementById('portalNewBookingPanel');
  const panelReceipt      = document.getElementById('portalReceiptPanel');
  const panelCalendar     = document.getElementById('portalCalendarPanel');
  const panelProfile      = document.getElementById('portalProfilePanel');

  const searchInput      = document.getElementById('portalSearchInput');
  const filterPillsWrap  = document.getElementById('portalStatusFilters');
  const refreshBtn       = document.getElementById('portalRefreshBookingsBtn');
  const bookingsListEl   = document.getElementById('portalBookingsList');

  const calScopeAllBtn   = document.getElementById('portalCalScopeAll');
  const calScopeMineBtn  = document.getElementById('portalCalScopeMine');

  // Profile & Password DOM
  const profileForm      = document.getElementById('portalProfileForm');
  const profileFeedback  = document.getElementById('portalProfileFeedback');
  const profEmailEl      = document.getElementById('profEmail');
  const profTypeEl       = document.getElementById('profType');
  const profFirstEl      = document.getElementById('profFirstName');
  const profLastEl       = document.getElementById('profLastName');
  const profMidEl        = document.getElementById('profMiddleInitial');
  const profContactEl    = document.getElementById('profContact');
  const profPosEl        = document.getElementById('profPosition');
  const profIntDeptGrp   = document.getElementById('profIntDeptGroup');
  const profDeptEl       = document.getElementById('profDepartment');
  const profIntSchoolGrp = document.getElementById('profIntSchoolGroup');
  const profSchoolEl     = document.getElementById('profCollegeSchool');
  const profIntEmpGrp    = document.getElementById('profIntEmpIdGroup');
  const profEmpIdEl      = document.getElementById('profEmployeeId');
  const profIntHeadGrp   = document.getElementById('profIntOfficeHeadGroup');
  const profOfficeHeadEl = document.getElementById('profOfficeHead');
  const profExtTypeGrp      = document.getElementById('profExtAgencyTypeGroup');
  const profAgencyTypeEl    = document.getElementById('profAgencyType');
  const profExtTypeOtherGrp = document.getElementById('profExtAgencyTypeOtherGroup');
  const profAgencyTypeOther = document.getElementById('profAgencyTypeOther');
  const profExtAgencyGrp    = document.getElementById('profExtAgencyNameGroup');
  const profAgencyNameEl = document.getElementById('profAgencyName');
  const profExtOfficeGrp = document.getElementById('profExtOfficeNameGroup');
  const profOfficeNameEl = document.getElementById('profOfficeName');
  const profExtAddrGrp   = document.getElementById('profExtAddressGroup');
  const profAddressEl    = document.getElementById('profAddress');

  const passwordForm     = document.getElementById('portalPasswordForm');
  const passwordFeedback = document.getElementById('portalPasswordFeedback');
  const profCurPwdEl     = document.getElementById('profCurrentPassword');
  const profNewPwdEl     = document.getElementById('profNewPassword');
  const profConfPwdEl    = document.getElementById('profConfirmPassword');

  // Initialize signatories & booking policy
  if (window.PdfService && typeof PdfService.initSignatoriesListener === 'function') {
    PdfService.initSignatoriesListener();
  }
  if (window.SettingsModel && typeof SettingsModel.listenSystemConfig === 'function') {
    SettingsModel.listenSystemConfig(cfg => {
      bookingPolicy = SettingsModel.normalizeBookingPolicy(cfg);
    });
  }

  // ---- Input Sanitization Helpers ----
  [regContactEl, profContactEl].forEach(el => {
    if (!el) return;
    Utils.stripNonDigitsInput(el);
    el.addEventListener('input', () => {
      const cleaned = el.value.replace(/\D+/g, '').slice(0, 11);
      if (el.value !== cleaned) el.value = cleaned;
    });
  });

  [
    regFirstEl, regLastEl, regMidEl, regAgencyEl, regExtOfficeEl, regPosEl,
    profFirstEl, profLastEl, profMidEl, profPosEl, profOfficeHeadEl, profAgencyNameEl, profOfficeNameEl
  ].forEach(el => {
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

  function showAuthAlert(message, type = 'error') {
    if (!authAlertEl) return;
    if (!message) {
      authAlertEl.style.display = 'none';
      authAlertEl.textContent = '';
      authAlertEl.classList.remove('is-info', 'is-warning', 'is-success');
      if (unverifiedResendWrap) unverifiedResendWrap.style.display = 'none';
      return;
    }
    authAlertEl.textContent = message;
    authAlertEl.classList.remove('is-info', 'is-warning', 'is-success');
    if (type === 'info') authAlertEl.classList.add('is-info');
    else if (type === 'warning') authAlertEl.classList.add('is-warning');
    else if (type === 'success') authAlertEl.classList.add('is-success');
    authAlertEl.style.display = 'block';
  }

  function showModalResendStatus(message, isSuccess) {
    if (!regSuccessResendStat) return;
    if (!message) {
      regSuccessResendStat.className = 'reg-success-status';
      regSuccessResendStat.textContent = '';
      return;
    }
    regSuccessResendStat.className = `reg-success-status ${isSuccess ? 'is-success' : 'is-error'}`;
    regSuccessResendStat.textContent = message;
  }

  function startResendCooldown(btn, seconds, isModal) {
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
    showModalResendStatus('', false);
  }

  function openRegSuccessModal(email, regResult) {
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

  async function triggerResendVerification(targetEmail, btn, isModal) {
    const cleanEmail = String(targetEmail || '').trim().toLowerCase();
    if (!cleanEmail || !Utils.isValidEmail(cleanEmail)) {
      const msg = 'Please enter your registered email address in the Email Address field first.';
      if (isModal) showModalResendStatus(msg, false);
      else showAuthAlert(msg, 'warning');
      return;
    }
    if (btn) {
      btn.disabled = true;
      btn.textContent = 'Sending...';
    }
    if (isModal) showModalResendStatus('', false);
    try {
      const res = await RequesterAuthModel.resendVerification(cleanEmail);
      const okMsg = (res && res.message) || 'A fresh verification link has been sent to your email.';
      if (isModal) showModalResendStatus(okMsg, true);
      else showAuthAlert(okMsg, 'success');
      startResendCooldown(btn, 60, isModal);
    } catch (err) {
      const errMsg = (err && err.message) || 'Could not resend verification email right now.';
      if (isModal) showModalResendStatus(errMsg, false);
      else showAuthAlert(errMsg, 'error');
      const retrySec = err && err.status === 429 && err.data && err.data.retryAfterSeconds
        ? Number(err.data.retryAfterSeconds)
        : 0;
      if (retrySec > 0) {
        startResendCooldown(btn, retrySec, isModal);
      } else if (btn) {
        btn.disabled = false;
        btn.textContent = 'Resend Verification Email';
      }
    }
  }

  if (regSuccessResendBtn) {
    regSuccessResendBtn.addEventListener('click', () => {
      triggerResendVerification(pendingVerificationEmail, regSuccessResendBtn, true);
    });
  }

  if (inlineResendBtn) {
    inlineResendBtn.addEventListener('click', () => {
      const loginEmailInput = document.getElementById('portalLoginEmail');
      const typed = loginEmailInput ? loginEmailInput.value.trim().toLowerCase() : '';
      triggerResendVerification(typed || pendingVerificationEmail, inlineResendBtn, false);
    });
  }

  if (regSuccessGoLoginBtn) {
    regSuccessGoLoginBtn.addEventListener('click', () => {
      if (regSuccessModal) regSuccessModal.classList.remove('visible');
      switchAuthTab('login');
      const loginEmailInput = document.getElementById('portalLoginEmail');
      const loginPwdInput = document.getElementById('portalLoginPassword');
      if (loginEmailInput && pendingVerificationEmail) loginEmailInput.value = pendingVerificationEmail;
      if (loginPwdInput) loginPwdInput.focus();
    });
  }

  if (regSuccessModal) {
    regSuccessModal.addEventListener('click', (e) => {
      if (e.target === regSuccessModal) regSuccessModal.classList.remove('visible');
    });
  }

  function showFeedback(el, message, isSuccess) {
    if (!el) return;
    if (!message) {
      el.className = 'portal-feedback-banner';
      el.textContent = '';
      return;
    }
    el.className = `portal-feedback-banner ${isSuccess ? 'is-success' : 'is-error'}`;
    el.textContent = message;
  }

  // ---- Auth Tabs ----
  function switchAuthTab(tab) {
    const isReg = tab === 'register';
    if (tabLoginBtn) {
      tabLoginBtn.classList.toggle('active', !isReg);
      tabLoginBtn.setAttribute('aria-selected', String(!isReg));
    }
    if (tabRegisterBtn) {
      tabRegisterBtn.classList.toggle('active', isReg);
      tabRegisterBtn.setAttribute('aria-selected', String(isReg));
    }
    if (loginPanel) loginPanel.style.display = isReg ? 'none' : 'block';
    if (registerPanel) registerPanel.style.display = isReg ? 'block' : 'none';
    showAuthAlert('');
  }

  if (tabLoginBtn) tabLoginBtn.addEventListener('click', () => switchAuthTab('login'));
  if (tabRegisterBtn) tabRegisterBtn.addEventListener('click', () => switchAuthTab('register'));

  // ---- Dynamic Department / Office Selects ----
  function populateOfficeDropdown(cat, selectEl, groupEl, currentValue = '') {
    if (!selectEl || !groupEl) return;
    if (!cat) {
      groupEl.style.display = 'none';
      selectEl.innerHTML = '<option value="">Select Office / School</option>';
      return;
    }
    const matches = (loadedDepartments || []).filter(d => d && d.status === 'Active' && d.category === cat && d.name);
    if (matches.length === 0) {
      groupEl.style.display = 'none';
      selectEl.innerHTML = '<option value="">Select Office / School</option>';
      return;
    }
    selectEl.innerHTML = '<option value="">Select Office / School</option>' + matches
      .map(d => `<option value="${Utils.escapeHtml(d.name)}" data-id="${Utils.escapeHtml(d.id || '')}" data-head-name="${Utils.escapeHtml(d.headName || '')}">${Utils.escapeHtml(d.name)}</option>`)
      .join('');
    if (currentValue) {
      const hasMatch = matches.some(d => d.name === currentValue);
      if (hasMatch) selectEl.value = currentValue;
    }
    groupEl.style.display = 'block';
  }

  function updateRegTypeVisibility() {
    const isExternal = regTypeEl && regTypeEl.value === 'External';
    if (regDeptGroup) regDeptGroup.style.display = isExternal ? 'none' : 'block';
    if (regAgencyGroup) regAgencyGroup.style.display = isExternal ? 'block' : 'none';
    if (regExtOfficeGrp) regExtOfficeGrp.style.display = isExternal ? 'block' : 'none';
    if (regEmailHintEl) {
      regEmailHintEl.innerHTML = isExternal
        ? 'Enter an active email address for your External booking updates and PDFs.'
        : 'Internal accounts typically use <strong>@sic.edu.ph</strong> or <strong>@gmail.com</strong>.';
    }
    if (isExternal) {
      if (regOfficeGroup) regOfficeGroup.style.display = 'none';
    } else {
      populateOfficeDropdown(regDeptEl ? regDeptEl.value : '', regSchoolEl, regOfficeGroup);
    }
  }

  if (regTypeEl) regTypeEl.addEventListener('change', updateRegTypeVisibility);
  if (regDeptEl) regDeptEl.addEventListener('change', () => populateOfficeDropdown(regDeptEl.value, regSchoolEl, regOfficeGroup));
  if (profDeptEl) {
    profDeptEl.addEventListener('change', () => {
      populateOfficeDropdown(profDeptEl.value, profSchoolEl, profIntSchoolGrp);
    });
  }
  if (profSchoolEl) {
    profSchoolEl.addEventListener('change', () => {
      const opt = profSchoolEl.options[profSchoolEl.selectedIndex];
      const head = opt ? String(opt.dataset.headName || '').trim() : '';
      if (head && profOfficeHeadEl) {
        profOfficeHeadEl.value = head.toUpperCase();
      }
    });
  }

  function loadDepartments() {
    if (!window.DepartmentModel || typeof DepartmentModel.getActive !== 'function') return Promise.resolve();
    return DepartmentModel.getActive()
      .then(items => {
        loadedDepartments = Array.isArray(items) ? items : [];
        updateRegTypeVisibility();
        if (currentRequester) populateProfileForm(currentRequester);
      })
      .catch(err => Logger.warn(LAYER, 'Could not load departments:', err));
  }

  // ---- Mobile Sidebar Drawer Controls ----
  function setPortalSidebarOpen(open) {
    if (!portalSidebarEl) return;
    portalSidebarEl.classList.toggle('open', open);
    if (portalBackdropEl) portalBackdropEl.classList.toggle('visible', open);
    if (portalMobileMenuBtn) portalMobileMenuBtn.setAttribute('aria-expanded', String(open));
  }

  if (portalMobileMenuBtn && portalSidebarEl) {
    portalMobileMenuBtn.addEventListener('click', () => {
      setPortalSidebarOpen(!portalSidebarEl.classList.contains('open'));
    });
  }
  if (portalBackdropEl) {
    portalBackdropEl.addEventListener('click', () => setPortalSidebarOpen(false));
  }

  // ---- Portal Tabs (Sidebar Navigation) ----
  const PORTAL_VIEW_META = {
    reservations: {
      title: 'My Reservations',
      subtitle: 'Track your booking requests, status updates, and approved forms.'
    },
    newBooking: {
      title: 'New Reservation',
      subtitle: 'Submit a new facility, classroom, equipment, or vehicle booking using your saved requester profile.'
    },
    receipt: {
      title: 'Upload Payment Receipt',
      subtitle: 'Submit your Business Office official payment receipt for External reservation review.'
    },
    calendar: {
      title: 'Live Calendar',
      subtitle: 'Browse campus availability and click any open date for an express reservation.'
    },
    profile: {
      title: 'Profile & Security',
      subtitle: 'Manage your saved requester profile for express booking and update your password.'
    }
  };

  function isCurrentRequesterExternal() {
    if (!currentRequester) return false;
    return getProfileData(currentRequester).requesterType === 'External';
  }

  function switchPortalTab(tab, options = {}) {
    let targetTab = tab;
    if (targetTab === 'receipt' && !isCurrentRequesterExternal()) {
      targetTab = 'newBooking';
    }
    activePortalTab = targetTab;

    portalTabBtns.forEach(btn => {
      const match = btn.dataset.portalTab === targetTab;
      btn.classList.toggle('active', match);
      if (match) btn.setAttribute('aria-current', 'page');
      else btn.removeAttribute('aria-current');
    });

    if (panelReservations) panelReservations.style.display = targetTab === 'reservations' ? 'block' : 'none';
    if (panelNewBooking) panelNewBooking.style.display = targetTab === 'newBooking' ? 'block' : 'none';
    if (panelReceipt) panelReceipt.style.display = targetTab === 'receipt' ? 'block' : 'none';
    if (panelCalendar) panelCalendar.style.display = targetTab === 'calendar' ? 'block' : 'none';
    if (panelProfile) panelProfile.style.display = targetTab === 'profile' ? 'block' : 'none';

    const meta = PORTAL_VIEW_META[targetTab] || PORTAL_VIEW_META.reservations;
    if (portalTopbarTitle) portalTopbarTitle.textContent = meta.title;
    if (portalTopbarSubtitle) portalTopbarSubtitle.textContent = meta.subtitle;
    if (portalNewBookBtn) {
      portalNewBookBtn.style.display = targetTab === 'newBooking' ? 'none' : '';
    }

    if (window.innerWidth <= 1024) {
      setPortalSidebarOpen(false);
    }

    if (targetTab === 'newBooking' && window.PortalBookingBridge && typeof window.PortalBookingBridge.prepareNewBooking === 'function') {
      window.PortalBookingBridge.prepareNewBooking({
        date: options.date || '',
        facility: options.facility || ''
      });
    } else if (targetTab === 'receipt' && window.PortalBookingBridge && typeof window.PortalBookingBridge.prepareReceiptUpload === 'function') {
      window.PortalBookingBridge.prepareReceiptUpload(options.ref || '');
    } else if (targetTab === 'calendar') {
      ensureCalendarInitialized();
      if (portalCalendar && typeof portalCalendar.updateSize === 'function') {
        setTimeout(() => {
          if (portalCalendar) portalCalendar.updateSize();
        }, 30);
      }
    }

    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  window.switchPortalTab = switchPortalTab;

  portalTabBtns.forEach(btn => {
    btn.addEventListener('click', () => switchPortalTab(btn.dataset.portalTab));
  });

  if (portalNewBookBtn) {
    portalNewBookBtn.addEventListener('click', () => switchPortalTab('newBooking'));
  }

  // ---- KPI & My Reservations Rendering ----
  function updateKpis(bookings) {
    const list = Array.isArray(bookings) ? bookings : [];
    const counts = { total: list.length, pending: 0, payment: 0, approved: 0, rejected: 0 };
    list.forEach(b => {
      const st = String(b.status || '');
      if (st === 'Pending' || st === 'Payment Under Review') counts.pending++;
      if (st === 'Pending Payment') counts.payment++;
      if (st === 'Approved') counts.approved++;
      if (st === 'Rejected') counts.rejected++;
    });
    if (kpiTotalEl) kpiTotalEl.textContent = String(counts.total);
    if (kpiPendingEl) kpiPendingEl.textContent = String(counts.pending);
    if (kpiPaymentEl) kpiPaymentEl.textContent = String(counts.payment);
    if (kpiApprovedEl) kpiApprovedEl.textContent = String(counts.approved);
    if (kpiRejectedEl) kpiRejectedEl.textContent = String(counts.rejected);
  }

  function updateProfAgencyOtherVisibility() {
    if (!profAgencyTypeEl || !profExtTypeOtherGrp) return;
    const val = String(profAgencyTypeEl.value || '');
    const showOther = val.startsWith('Other');
    profExtTypeOtherGrp.style.display = showOther ? 'block' : 'none';
    if (!showOther && profAgencyTypeOther) profAgencyTypeOther.value = '';
  }

  if (profAgencyTypeEl) {
    profAgencyTypeEl.addEventListener('change', updateProfAgencyOtherVisibility);
  }

  function statusBadgeClass(status) {
    if (status === 'Approved') return 'approved';
    if (status === 'Rejected') return 'rejected';
    if (status === 'Pending Payment') return 'pending-payment';
    if (status === 'Payment Under Review') return 'payment-under-review';
    return 'pending';
  }

  function renderReservations() {
    if (!bookingsListEl) return;
    const q = searchQuery.trim().toLowerCase();

    const filtered = (myBookings || []).filter(b => {
      if (activeStatusFilter !== 'all' && String(b.status || '') !== activeStatusFilter) {
        return false;
      }
      if (!q) return true;
      const haystack = [
        b.referenceId,
        b.facility,
        b.classroom,
        Array.isArray(b.vehicle) ? b.vehicle.join(' ') : '',
        b.purpose,
        b.status
      ].join(' ').toLowerCase();
      return haystack.includes(q);
    });

    if (filtered.length === 0) {
      const hasAny = (myBookings || []).length > 0;
      bookingsListEl.innerHTML = hasAny
        ? `<div class="portal-empty-state"><h3>No Matching Reservations</h3><p>Try clearing your search text or selecting another status filter.</p></div>`
        : `<div class="portal-empty-state"><h3>No Reservations Yet</h3><p style="margin-bottom:var(--space-md);">Submit your first campus facility, classroom, vehicle, or equipment request right inside your portal.</p><button type="button" class="btn btn-primary" data-portal-action="new-booking">+ Make a Reservation</button></div>`;
      return;
    }

    bookingsListEl.innerHTML = filtered.map(b => {
      const refId = String(b.referenceId || '—');
      const status = String(b.status || 'Pending');
      const venue = Utils.getBookingLocation(b, 'Facility');
      const sDate = b.startDate || b.date || '';
      const eDate = b.endDate || sDate;
      const dateDisplay = sDate ? (Utils.formatDateRange(sDate, eDate) || sDate) : '—';
      const timeDisplay = (b.startTime && b.endTime)
        ? `${Utils.formatTime12(b.startTime)} – ${Utils.formatTime12(b.endTime)}`
        : '—';

      const driverHtml = b.assignedDriverName
        ? `<span><strong>Driver:</strong> ${Utils.escapeHtml(b.assignedDriverName)}${b.assignedDriverPhone ? ' (' + Utils.escapeHtml(b.assignedDriverPhone) + ')' : ''}</span>`
        : '';

      const denialHtml = status === 'Rejected' && b.denialReason
        ? `<p style="font-size:0.84rem; color:#991b1b; background:#fef2f2; border:1px solid rgba(220,38,38,0.25); border-radius:var(--radius-sm); padding:8px 12px; margin:0 0 10px;"><strong>Reason for Denial:</strong> ${Utils.escapeHtml(b.denialReason)}</p>`
        : '';

      const actions = [];
      if (status === 'Pending Payment') {
        actions.push(`<button type="button" class="btn btn-primary btn-sm" data-portal-action="upload-receipt" data-ref="${Utils.escapeHtml(refId)}">Upload Payment Receipt</button>`);
      }
      if (status === 'Approved') {
        actions.push(`<button type="button" class="btn btn-primary btn-sm" data-portal-action="download-pdf" data-booking-id="${Utils.escapeHtml(b.id)}">Download Official PDF</button>`);
      }
      if (b.facility) {
        actions.push(`<button type="button" class="btn btn-outline btn-sm" data-portal-action="book-again" data-facility="${Utils.escapeHtml(b.facility)}">Book Again</button>`);
      }

      return `
        <article class="portal-booking-card">
          <div class="portal-booking-top">
            <span class="portal-booking-ref">${Utils.escapeHtml(refId)}</span>
            <span class="status-badge ${statusBadgeClass(status)}">${Utils.escapeHtml(status)}</span>
          </div>
          <div class="portal-booking-meta">
            <span><strong>Venue / Resource:</strong> ${Utils.escapeHtml(venue)}</span>
            <span><strong>Date:</strong> ${Utils.escapeHtml(dateDisplay)}</span>
            <span><strong>Time:</strong> ${Utils.escapeHtml(timeDisplay)}</span>
            ${driverHtml}
          </div>
          ${b.purpose ? `<p class="portal-booking-purpose"><strong>Purpose:</strong> ${Utils.escapeHtml(b.purpose)}</p>` : ''}
          ${denialHtml}
          ${actions.length > 0 ? `<div class="portal-booking-actions">${actions.join('')}</div>` : ''}
        </article>
      `;
    }).join('');
  }

  async function loadMyBookings() {
    if (!currentRequester) return;
    if (myBookings.length === 0 && bookingsListEl) {
      bookingsListEl.innerHTML = '<p class="portal-loading-text">Loading your reservations&hellip;</p>';
    }
    try {
      const list = await RequesterAuthModel.getMyBookings();
      myBookings = Array.isArray(list) ? list : [];
      updateKpis(myBookings);
      renderReservations();
      refreshCalendarEvents();
    } catch (err) {
      if (err && err.code === 'account-inactive') {
        handleSignedOut(true);
        return;
      }
      if (err && (err.status === 401 || err.code === 'unauthenticated')) {
        handleSignedOut(false, 'Your session expired. Please sign in again.');
        return;
      }
      Logger.warn(LAYER, 'Failed to load requester bookings:', err);
      if (bookingsListEl) {
        bookingsListEl.innerHTML = `<div class="portal-empty-state"><p style="color:#991b1b;">${Utils.escapeHtml((err && err.message) || 'Could not load reservations. Please try again.')}</p></div>`;
      }
    }
  }

  if (searchInput) {
    searchInput.addEventListener('input', () => {
      searchQuery = searchInput.value || '';
      renderReservations();
    });
  }

  if (filterPillsWrap) {
    filterPillsWrap.addEventListener('click', (e) => {
      const pill = e.target.closest('[data-status]');
      if (!pill) return;
      activeStatusFilter = pill.dataset.status || 'all';
      filterPillsWrap.querySelectorAll('[data-status]').forEach(p => {
        p.classList.toggle('active', p === pill);
      });
      renderReservations();
    });
  }

  if (refreshBtn) {
    refreshBtn.addEventListener('click', () => loadMyBookings());
  }

  if (bookingsListEl) {
    bookingsListEl.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-portal-action]');
      if (!btn) return;
      const action = btn.dataset.portalAction;

      if (action === 'new-booking') {
        switchPortalTab('newBooking');
        return;
      }

      if (action === 'upload-receipt') {
        const ref = btn.dataset.ref || '';
        switchPortalTab('receipt', { ref });
        return;
      }

      if (action === 'book-again') {
        const fac = btn.dataset.facility || '';
        switchPortalTab('newBooking', { facility: fac });
        return;
      }

      if (action === 'download-pdf') {
        const bookingId = btn.dataset.bookingId || '';
        const match = (myBookings || []).find(item => String(item.id) === String(bookingId));
        if (match && window.PdfService && typeof PdfService.downloadBookingPdf === 'function') {
          PdfService.downloadBookingPdf(match);
        }
      }
    });
  }

  // ---- Embedded Live Calendar ----
  function closeEventModal() {
    const el = document.getElementById('eventModal');
    if (el) el.classList.remove('visible');
  }

  function closeDateAvailModal() {
    const el = document.getElementById('dateAvailModal');
    if (el) el.classList.remove('visible');
  }

  window.closeEventModal = closeEventModal;
  window.closeDateAvailModal = closeDateAvailModal;

  window.goToBooking = function (date, facilityEncoded) {
    const facility = decodeURIComponent(facilityEncoded || '');
    closeDateAvailModal();
    switchPortalTab('newBooking', { date, facility });
  };

  ['eventModal', 'dateAvailModal'].forEach(id => {
    const modal = document.getElementById(id);
    if (modal) {
      modal.addEventListener('click', (e) => {
        if (e.target === modal) modal.classList.remove('visible');
      });
    }
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      closeEventModal();
      closeDateAvailModal();
      if (regSuccessModal && regSuccessModal.classList.contains('visible')) {
        regSuccessModal.classList.remove('visible');
      }
      if (portalSidebarEl && portalSidebarEl.classList.contains('open')) {
        setPortalSidebarOpen(false);
        if (portalMobileMenuBtn) portalMobileMenuBtn.focus();
      }
    }
  });

  function refreshCalendarEvents() {
    if (!portalCalendar || !window.CalendarView) return;
    const cmap = calendarColorMap || CalendarView.buildFacilityColorMap(activeFacilities);

    if (calendarScope === 'mine') {
      portalCalendar.getEvents().forEach(ev => ev.remove());
      (myBookings || []).forEach(b => {
        if (b.archived === true) return;
        const sDate = b.startDate || b.date;
        if (!sDate || !b.startTime || !b.endTime) return;
        const eDate = b.endDate || sDate;
        const color = CalendarView.resolveBookingColor(b, cmap);
        const location = Utils.getBookingLocation(b, 'Vehicle');
        portalCalendar.addEvent({
          id: b.id,
          title: `${location} (${b.status || 'Pending'})`,
          start: `${sDate}T${b.startTime}`,
          end: `${eDate}T${b.endTime}`,
          backgroundColor: color,
          borderColor: color,
          textColor: '#ffffff',
          extendedProps: {
            facility: `${location} — ${b.referenceId || ''}`,
            userType: `${b.userType || 'Internal'} · ${b.status || 'Pending'}`,
            startDate: sDate,
            endDate: eDate,
            startTime: b.startTime,
            endTime: b.endTime
          }
        });
      });
    } else {
      CalendarView.renderApprovedEvents(portalCalendar, campusScheduleBookings, cmap);
    }
  }

  function ensureCalendarInitialized() {
    if (portalCalendar) {
      refreshCalendarEvents();
      return;
    }
    const calEl = document.getElementById('portalCalendar');
    if (!calEl || !window.CalendarView || typeof FullCalendar === 'undefined') return;

    calendarColorMap = CalendarView.buildFacilityColorMap(activeFacilities);
    portalCalendar = CalendarView.createCalendar(calEl, {
      onEventClick(event) {
        CalendarView.renderEventDetailsModal(event);
      },
      onDateClick(dateStr) {
        const approvedCampus = campusScheduleBookings.filter(b => b && b.status === 'Approved' && b.archived !== true);
        CalendarView.renderDateAvailabilityModal(dateStr, approvedCampus, activeFacilities, calendarColorMap, bookingPolicy);
      }
    });

    if (window.FacilityModel && typeof FacilityModel.getActive === 'function') {
      FacilityModel.getActive()
        .then(facilities => {
          activeFacilities = Array.isArray(facilities) ? facilities : [];
          calendarColorMap = CalendarView.buildFacilityColorMap(activeFacilities);
          CalendarView.renderCalendarLegend(activeFacilities, calendarColorMap);
          refreshCalendarEvents();
        })
        .catch(err => Logger.warn(LAYER, 'Could not load facilities for portal calendar:', err));
    }

    if (!unsubCampusSchedule && window.BookingModel && typeof BookingModel.listenApprovedAndPending === 'function') {
      unsubCampusSchedule = BookingModel.listenApprovedAndPending(bookings => {
        campusScheduleBookings = Array.isArray(bookings) ? bookings : [];
        refreshCalendarEvents();
      });
    }
  }

  function setCalendarScope(scope) {
    calendarScope = scope === 'mine' ? 'mine' : 'all';
    if (calScopeAllBtn) calScopeAllBtn.classList.toggle('active', calendarScope === 'all');
    if (calScopeMineBtn) calScopeMineBtn.classList.toggle('active', calendarScope === 'mine');
    refreshCalendarEvents();
  }

  if (calScopeAllBtn) calScopeAllBtn.addEventListener('click', () => setCalendarScope('all'));
  if (calScopeMineBtn) calScopeMineBtn.addEventListener('click', () => setCalendarScope('mine'));

  // ---- Profile & Password Editing ----
  function populateProfileForm(user) {
    if (!user) return;
    const rp = getProfileData(user);
    const isExternal = rp.requesterType === 'External';

    if (profEmailEl) profEmailEl.value = user.email || '';
    if (profTypeEl) profTypeEl.value = isExternal ? 'External' : 'Internal';
    if (profFirstEl) profFirstEl.value = (user.firstName || '').toUpperCase();
    if (profLastEl) profLastEl.value = (user.lastName || '').toUpperCase();
    if (profMidEl) profMidEl.value = user.middleInitial || 'N/A';
    if (profContactEl) profContactEl.value = user.contactNumber || '';
    if (profPosEl) {
      const pos = String(user.position || '').trim();
      profPosEl.value = (pos && pos !== 'Internal Requester' && pos !== 'External Requester') ? pos.toUpperCase() : '';
    }

    if (profIntDeptGrp) profIntDeptGrp.style.display = isExternal ? 'none' : 'block';
    if (profIntEmpGrp) profIntEmpGrp.style.display = isExternal ? 'none' : 'block';
    if (profIntHeadGrp) profIntHeadGrp.style.display = isExternal ? 'none' : 'block';
    if (profExtTypeGrp) profExtTypeGrp.style.display = isExternal ? 'block' : 'none';
    if (profExtAgencyGrp) profExtAgencyGrp.style.display = isExternal ? 'block' : 'none';
    if (profExtOfficeGrp) profExtOfficeGrp.style.display = isExternal ? 'block' : 'none';
    if (profExtAddrGrp) profExtAddrGrp.style.display = isExternal ? 'block' : 'none';

    if (isExternal) {
      if (profIntSchoolGrp) profIntSchoolGrp.style.display = 'none';
      if (profAgencyTypeEl) {
        const savedType = String(rp.agencyType || '').trim();
        const hasOpt = savedType && Array.from(profAgencyTypeEl.options).some(o => o.value === savedType);
        if (!savedType) {
          profAgencyTypeEl.value = '';
          if (profAgencyTypeOther) profAgencyTypeOther.value = '';
        } else if (hasOpt) {
          profAgencyTypeEl.value = savedType;
          if (profAgencyTypeOther) profAgencyTypeOther.value = '';
        } else {
          profAgencyTypeEl.value = 'Other Private Organization';
          if (profAgencyTypeOther) profAgencyTypeOther.value = savedType;
        }
        updateProfAgencyOtherVisibility();
      }
      if (profAgencyNameEl) profAgencyNameEl.value = (rp.agencyName || '').toUpperCase();
      if (profOfficeNameEl) profOfficeNameEl.value = (rp.officeName || '').toUpperCase();
      if (profAddressEl) profAddressEl.value = rp.address || '';
    } else {
      if (profExtTypeOtherGrp) profExtTypeOtherGrp.style.display = 'none';
      const parentCat = rp.parentDepartment || rp.department || '';
      if (profDeptEl) {
        const hasOpt = Array.from(profDeptEl.options).some(o => o.value === parentCat);
        profDeptEl.value = hasOpt ? parentCat : '';
      }
      populateOfficeDropdown(profDeptEl ? profDeptEl.value : '', profSchoolEl, profIntSchoolGrp, rp.collegeSchool || '');
      if (profEmpIdEl) profEmpIdEl.value = rp.employeeId || '';
      if (profOfficeHeadEl) profOfficeHeadEl.value = (rp.officeHead || '').toUpperCase();
    }
  }

  if (profileForm) {
    profileForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!currentRequester) return;
      showFeedback(profileFeedback, '', false);

      const firstName = (profFirstEl ? profFirstEl.value : '').trim().toUpperCase();
      const lastName = (profLastEl ? profLastEl.value : '').trim().toUpperCase();
      const middleInitial = ((profMidEl ? profMidEl.value : '').trim().toUpperCase()) || 'N/A';
      const contactNumber = (profContactEl ? profContactEl.value : '').trim();
      const position = (profPosEl ? profPosEl.value : '').trim().toUpperCase();

      if (!firstName || !lastName) {
        showFeedback(profileFeedback, 'First name and last name are required.', false);
        return;
      }
      if (!Utils.isValidPhMobile(contactNumber)) {
        showFeedback(profileFeedback, 'Contact number must be 11 digits starting with 09 (e.g. 09171234567).', false);
        return;
      }

      const rp = getProfileData(currentRequester);
      const isExternal = rp.requesterType === 'External';
      const payload = {
        firstName,
        lastName,
        middleInitial,
        contactNumber,
        position: position || (isExternal ? 'External Requester' : 'Internal Requester')
      };

      if (isExternal) {
        const rawAgencyType = profAgencyTypeEl ? String(profAgencyTypeEl.value || '').trim() : '';
        const customAgencyType = profAgencyTypeOther ? String(profAgencyTypeOther.value || '').trim() : '';
        payload.agencyType = (rawAgencyType.startsWith('Other') && customAgencyType) ? customAgencyType : rawAgencyType;
        payload.agencyName = (profAgencyNameEl ? profAgencyNameEl.value : '').trim().toUpperCase();
        payload.officeName = (profOfficeNameEl ? profOfficeNameEl.value : '').trim().toUpperCase();
        const addrText = (profAddressEl ? profAddressEl.value : '').trim();
        payload.address = addrText;
        payload.shortAddress = addrText;
        if (addrText !== String(rp.address || '').trim()) {
          payload.addressDetails = null;
        }
      } else {
        const parentDept = profDeptEl ? profDeptEl.value : '';
        const selectedOpt = profSchoolEl && profSchoolEl.selectedIndex > 0 ? profSchoolEl.options[profSchoolEl.selectedIndex] : null;
        const collegeSchool = selectedOpt ? selectedOpt.value : '';
        const deptIdRaw = selectedOpt ? selectedOpt.dataset.id : '';
        payload.parentDepartment = parentDept;
        payload.department = collegeSchool || parentDept;
        payload.collegeSchool = collegeSchool;
        payload.departmentId = deptIdRaw ? Number(deptIdRaw) : null;
        payload.employeeId = (profEmpIdEl ? profEmpIdEl.value : '').trim();
        payload.officeHead = (profOfficeHeadEl ? profOfficeHeadEl.value : '').trim().toUpperCase();
      }

      const saveBtn = document.getElementById('portalSaveProfileBtn');
      if (saveBtn) {
        saveBtn.disabled = true;
        saveBtn.textContent = 'Saving...';
      }

      try {
        const updated = await RequesterAuthModel.updateProfile(payload);
        if (updated) {
          currentRequester = updated;
          renderWelcomeHeader(updated);
          populateProfileForm(updated);
          broadcastAuthChanged(updated, { profileUpdated: true });
        }
        showFeedback(profileFeedback, 'Profile saved! Your updated details will auto-fill on your next booking.', true);
      } catch (err) {
        if (err && err.code === 'account-inactive') {
          handleSignedOut(true);
          return;
        }
        showFeedback(profileFeedback, (err && err.message) || 'Could not update profile.', false);
      } finally {
        if (saveBtn) {
          saveBtn.disabled = false;
          saveBtn.textContent = 'Save Profile Changes';
        }
      }
    });
  }

  if (passwordForm) {
    passwordForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!currentRequester) return;
      showFeedback(passwordFeedback, '', false);

      const currentPassword = profCurPwdEl ? profCurPwdEl.value : '';
      const newPassword = profNewPwdEl ? profNewPwdEl.value : '';
      const confirmPassword = profConfPwdEl ? profConfPwdEl.value : '';

      if (!currentPassword) {
        showFeedback(passwordFeedback, 'Please enter your current password.', false);
        return;
      }
      if (newPassword.length < 8 || !/[A-Za-z]/.test(newPassword) || !/\d/.test(newPassword)) {
        showFeedback(passwordFeedback, 'New password must be at least 8 characters and include letters and numbers.', false);
        return;
      }
      if (newPassword !== confirmPassword) {
        showFeedback(passwordFeedback, 'New password confirmation does not match.', false);
        return;
      }

      const btn = document.getElementById('portalSavePasswordBtn');
      if (btn) {
        btn.disabled = true;
        btn.textContent = 'Updating...';
      }

      try {
        await RequesterAuthModel.updateProfile({
          currentPassword,
          password: newPassword,
          passwordConfirmation: confirmPassword
        });
        passwordForm.reset();
        showFeedback(passwordFeedback, 'Password updated successfully.', true);
      } catch (err) {
        if (err && err.code === 'account-inactive') {
          handleSignedOut(true);
          return;
        }
        showFeedback(passwordFeedback, (err && err.message) || 'Could not update password.', false);
      } finally {
        if (btn) {
          btn.disabled = false;
          btn.textContent = 'Update Password';
        }
      }
    });
  }

  // ---- Auth Lifecycle ----
  function renderWelcomeHeader(user) {
    const rp = getProfileData(user);
    const isExternal = rp.requesterType === 'External';
    if (welcomeNameEl) welcomeNameEl.textContent = user.fullName || user.email || 'Requester';
    if (accountEmailEl) accountEmailEl.textContent = user.email || '';
    if (typeBadgeEl) {
      typeBadgeEl.textContent = isExternal ? 'External' : 'Internal';
      typeBadgeEl.className = `user-badge ${isExternal ? 'external' : 'internal'}`;
    }
    // Show Upload Payment Receipt shortcut & payment filters only for External accounts
    if (portalSidebarReceipt) portalSidebarReceipt.style.display = isExternal ? 'flex' : 'none';
    if (kpiPaymentCard) kpiPaymentCard.style.display = isExternal ? 'flex' : 'none';
    externalOnlyFilters.forEach(el => {
      el.style.display = isExternal ? '' : 'none';
    });
    if (!isExternal && (activeStatusFilter === 'Pending Payment' || activeStatusFilter === 'Payment Under Review')) {
      activeStatusFilter = 'all';
      if (filterPillsWrap) {
        filterPillsWrap.querySelectorAll('.portal-filter-pill').forEach(pill => {
          pill.classList.toggle('active', pill.dataset.status === 'all');
        });
      }
    }
  }

  function applyAuthenticated(user) {
    currentRequester = user;
    broadcastAuthChanged(user);

    document.body.classList.add('portal-authenticated');
    if (authGate) authGate.style.display = 'none';
    if (dashboardEl) dashboardEl.style.display = 'flex';
    if (headerActionsEl) headerActionsEl.style.display = 'flex';
    showAuthAlert('');

    renderWelcomeHeader(user);
    populateProfileForm(user);
    loadMyBookings();

    if (!initialDeepLinkApplied) {
      initialDeepLinkApplied = true;
      if (initialTabParam === 'newbooking' || initialDateParam || initialFacilityParam) {
        switchPortalTab('newBooking', { date: initialDateParam, facility: initialFacilityParam });
      } else if (initialTabParam === 'receipt' && isCurrentRequesterExternal()) {
        switchPortalTab('receipt', { ref: initialRefParam });
      } else if (initialTabParam === 'calendar') {
        switchPortalTab('calendar');
      } else if (initialTabParam === 'profile') {
        switchPortalTab('profile');
      }
    }
  }

  function handleSignedOut(revoked = false, customMsg = '') {
    currentRequester = null;
    myBookings = [];
    searchQuery = '';
    activeStatusFilter = 'all';
    setPortalSidebarOpen(false);
    document.body.classList.remove('portal-authenticated');
    updateKpis([]);
    if (bookingsListEl) {
      bookingsListEl.innerHTML = '<p class="portal-loading-text">Loading your reservations&hellip;</p>';
    }
    if (searchInput) searchInput.value = '';
    if (filterPillsWrap) {
      filterPillsWrap.querySelectorAll('.portal-filter-pill').forEach(pill => {
        pill.classList.toggle('active', pill.dataset.status === 'all');
      });
    }
    showFeedback(profileFeedback, '', false);
    showFeedback(passwordFeedback, '', false);
    if (profileForm) profileForm.reset();
    if (passwordForm) passwordForm.reset();
    switchPortalTab('reservations');
    setCalendarScope('all');

    broadcastAuthChanged(null);

    if (dashboardEl) dashboardEl.style.display = 'none';
    if (headerActionsEl) headerActionsEl.style.display = 'none';
    if (authGate) authGate.style.display = 'block';

    if (revoked) {
      showAuthAlert('Your requester account has been deactivated. Please contact the Administrator.', 'warning');
    } else if (customMsg) {
      showAuthAlert(customMsg, 'info');
    }
  }

  if (loginForm) {
    loginForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      showAuthAlert('');
      const emailEl = document.getElementById('portalLoginEmail');
      const pwdEl = document.getElementById('portalLoginPassword');
      const email = emailEl ? emailEl.value.trim().toLowerCase() : '';
      const password = pwdEl ? pwdEl.value : '';

      if (!email || !password) {
        showAuthAlert('Please enter your email address and password.');
        return;
      }

      const btn = document.getElementById('portalLoginSubmitBtn');
      if (btn) {
        btn.disabled = true;
        btn.textContent = 'Signing in...';
      }

      try {
        const user = await RequesterAuthModel.login(email, password);
        if (!user) {
          showAuthAlert('Sign-in failed. Please try again.');
          return;
        }
        loginForm.reset();
        broadcastAuthChanged(user);
        if (!redirectIfRequested()) {
          applyAuthenticated(user);
        }
      } catch (err) {
        if (err && err.code === 'email-unverified') {
          pendingVerificationEmail = (err.data && err.data.email) ? String(err.data.email).trim().toLowerCase() : email;
          showAuthAlert(err.message || 'Please verify your email address before signing in.', 'warning');
          if (unverifiedResendWrap) unverifiedResendWrap.style.display = 'flex';
        } else {
          showAuthAlert((err && err.message) || 'Invalid email or password.');
        }
      } finally {
        if (btn) {
          btn.disabled = false;
          btn.textContent = 'Sign In to Portal';
        }
      }
    });
  }

  if (registerForm) {
    registerForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      showAuthAlert('');

      const requesterType = regTypeEl ? regTypeEl.value : 'Internal';
      const firstName = (regFirstEl ? regFirstEl.value : '').trim().toUpperCase();
      const lastName = (regLastEl ? regLastEl.value : '').trim().toUpperCase();
      const middleInitial = ((regMidEl ? regMidEl.value : '').trim().toUpperCase()) || 'N/A';
      const email = (regEmailEl ? regEmailEl.value : '').trim().toLowerCase();
      const contactNumber = (regContactEl ? regContactEl.value : '').trim();
      const password = regPwdEl ? regPwdEl.value : '';
      const passwordConfirmation = regPwdConfEl ? regPwdConfEl.value : '';

      if (!firstName || !lastName) {
        showAuthAlert('Please enter your first name and last name.');
        return;
      }
      if (!Utils.isValidEmail(email)) {
        showAuthAlert('Please enter a valid email address.');
        return;
      }
      if (requesterType === 'Internal' && !Utils.isAllowedInternalEmail(email)) {
        showAuthAlert('Internal requester accounts require an @sic.edu.ph or @gmail.com email address.');
        return;
      }
      if (!Utils.isValidPhMobile(contactNumber)) {
        showAuthAlert('Contact number must be 11 digits starting with 09 (e.g. 09171234567).');
        return;
      }
      if (password.length < 8 || !/[A-Za-z]/.test(password) || !/\d/.test(password)) {
        showAuthAlert('Password must be at least 8 characters and include both letters and numbers.');
        return;
      }
      if (password !== passwordConfirmation) {
        showAuthAlert('Password confirmation does not match.');
        return;
      }

      const payload = {
        requesterType,
        firstName,
        lastName,
        middleInitial,
        email,
        contactNumber,
        position: (regPosEl ? regPosEl.value : '').trim().toUpperCase() || (requesterType === 'External' ? 'External Requester' : 'Internal Requester'),
        password,
        passwordConfirmation
      };

      if (requesterType === 'Internal') {
        const parentDept = regDeptEl ? regDeptEl.value : '';
        const opt = regSchoolEl && regSchoolEl.selectedIndex > 0 ? regSchoolEl.options[regSchoolEl.selectedIndex] : null;
        if (parentDept) {
          payload.parentDepartment = parentDept;
          payload.department = (opt && opt.value) ? opt.value : parentDept;
        }
        if (opt && opt.value) {
          payload.collegeSchool = opt.value;
          if (opt.dataset.id) payload.departmentId = Number(opt.dataset.id);
          if (opt.dataset.headName) payload.officeHead = opt.dataset.headName;
        }
      } else {
        const agencyName = (regAgencyEl ? regAgencyEl.value : '').trim().toUpperCase();
        const officeName = (regExtOfficeEl ? regExtOfficeEl.value : '').trim().toUpperCase();
        if (agencyName) payload.agencyName = agencyName;
        if (officeName) payload.officeName = officeName;
      }

      const btn = document.getElementById('portalRegSubmitBtn');
      if (btn) {
        btn.disabled = true;
        btn.textContent = 'Creating Account...';
      }

      try {
        const regResult = await RequesterAuthModel.register(payload);
        if (!regResult || !regResult.user) {
          showAuthAlert('Account registration failed. Please try again.');
          return;
        }
        registerForm.reset();
        updateRegTypeVisibility();
        if (regResult.requiresVerification) {
          openRegSuccessModal(regResult.user.email || email, regResult);
          return;
        }
        broadcastAuthChanged(regResult.user);
        if (!redirectIfRequested()) {
          applyAuthenticated(regResult.user);
        }
      } catch (err) {
        showAuthAlert((err && err.message) || 'Could not create requester account.');
      } finally {
        if (btn) {
          btn.disabled = false;
          btn.textContent = 'Create Requester Account';
        }
      }
    });
  }

  if (signOutBtn) {
    signOutBtn.addEventListener('click', async () => {
      signOutBtn.disabled = true;
      try {
        await RequesterAuthModel.logout();
      } finally {
        signOutBtn.disabled = false;
        handleSignedOut(false, 'You have been signed out.');
      }
    });
  }

  window.addEventListener('sic:requester-revoked', () => {
    handleSignedOut(true);
  });

  window.addEventListener('sic:portal-bookings-dirty', () => {
    if (currentRequester) {
      loadMyBookings();
    }
  });

  window.addEventListener('sic:requester-auth-changed', (ev) => {
    const detail = ev && ev.detail ? ev.detail : {};
    if (detail.source !== 'booking' || !detail.user) return;
    currentRequester = detail.user;
    renderWelcomeHeader(detail.user);
    populateProfileForm(detail.user);
  });

  // ---- Boot ----
  loadDepartments();

  if (verifiedParam === '1') {
    showAuthAlert('Your email address has been verified! You can now sign in below.', 'success');
  } else if (verifiedParam === 'already') {
    showAuthAlert('Your email address is already verified. Sign in below.', 'info');
  } else if (verifiedParam === 'expired') {
    showAuthAlert('That verification link has expired or is invalid. Enter your email address below and click Resend Verification Email to get a new link.', 'warning');
    if (unverifiedResendWrap) unverifiedResendWrap.style.display = 'flex';
  }

  if (window.RequesterAuthModel && typeof RequesterAuthModel.listenSession === 'function') {
    RequesterAuthModel.listenSession((user, meta) => {
      if (user) {
        if (!currentRequester) {
          applyAuthenticated(user);
        } else {
          currentRequester = user;
          renderWelcomeHeader(user);
          broadcastAuthChanged(user);
        }
      } else {
        handleSignedOut(Boolean(meta && meta.revoked));
      }
    }, 15000);
  }
})();
