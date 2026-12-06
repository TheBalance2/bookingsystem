const assert = require('assert');
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const ROOT = 'c:/xampp/htdocs/bookingsystem';

function loadIntoSandbox(sandbox, relPath) {
  const fullPath = path.join(ROOT, relPath);
  const code = fs.readFileSync(fullPath, 'utf8');
  vm.runInContext(code, sandbox, { filename: relPath });
}

function makeElement(id, initialValue = '') {
  const listeners = {};
  const classes = new Set();
  return {
    id,
    value: initialValue,
    disabled: false,
    type: 'text',
    innerHTML: '',
    textContent: '',
    style: {},
    focused: false,
    classList: {
      add(c) { classes.add(c); },
      remove(c) { classes.delete(c); },
      contains(c) { return classes.has(c); },
      toggle(c, force) {
        if (force === undefined) {
          if (classes.has(c)) classes.delete(c); else classes.add(c);
        } else if (force) classes.add(c); else classes.delete(c);
      }
    },
    addEventListener(evt, fn) {
      if (!listeners[evt]) listeners[evt] = [];
      listeners[evt].push(fn);
    },
    async dispatch(evt, eventObj = {}) {
      const fns = listeners[evt] || [];
      for (const fn of fns) {
        await fn({ preventDefault() {}, stopPropagation() {}, ...eventObj });
      }
    },
    focus() { this.focused = true; },
    select() {},
    reset() {},
    setAttribute() {},
    querySelector() { return null; },
    querySelectorAll() { return []; }
  };
}

// ============================================================
// TASK 1: Add & Edit Facility — Require all fields except Photos
// ============================================================
async function testFacilityValidation() {
  const els = {
    facilityModal: makeElement('facilityModal'),
    facilityForm: makeElement('facilityForm'),
    facilityModalTitle: makeElement('facilityModalTitle'),
    addFacilityBtn: makeElement('addFacilityBtn'),
    amenityInput: makeElement('amenityInput', ''),
    amenitiesWrapper: makeElement('amenitiesWrapper'),
    facImagesPreview: makeElement('facImagesPreview'),
    facImagesUpload: makeElement('facImagesUpload'),
    facName: makeElement('facName', ''),
    facDescription: makeElement('facDescription', ''),
    facCapacity: makeElement('facCapacity', ''),
    facStatus: makeElement('facStatus', 'Active'),
    facVisibility: makeElement('facVisibility', 'both'),
    facilitySubmitBtn: makeElement('facilitySubmitBtn')
  };
  els.facilityForm.reset = () => {
    els.facName.value = '';
    els.facDescription.value = '';
    els.facCapacity.value = '';
    els.facStatus.value = 'Active';
    els.facVisibility.value = 'both';
    els.amenityInput.value = '';
  };

  const alerts = [];
  const savedCalls = [];
  let facilitiesListenerCb = null;

  const box = vm.createContext({
    console, Date, Math, Array, Object, String, Number, Boolean, Promise, Set, Map, RegExp,
    alert(msg) { alerts.push(String(msg)); },
    Logger: { info() {}, warn() {}, error() {} },
    Session: { requireAdmin: () => true, isAdmin: () => true },
    UiView: { showToast() {} },
    AdminCrudView: {
      renderAmenityTags() {},
      renderImagePreviews() {},
      renderFacilitiesTable() {},
      renderClassroomsTable() {}
    },
    ActivityLogModel: { log() {} },
    FacilityModel: {
      listenAll(cb) { facilitiesListenerCb = cb; },
      async getImages() { return []; },
      async save(editingId, data, images, nextOrder) {
        savedCalls.push({ editingId, data: JSON.parse(JSON.stringify(data)), images: Array.from(images || []), nextOrder });
        return editingId || 'fac-new-1';
      }
    },
    document: {
      getElementById(id) { return els[id] || null; },
      querySelector() { return null; },
      querySelectorAll() { return []; }
    }
  });
  box.window = box;
  loadIntoSandbox(box, 'js/core/utils.js');
  loadIntoSandbox(box, 'js/controllers/facility-controller.js');
  box.FacilityController.startListening();
  facilitiesListenerCb([
    { id: 'fac-existing', name: 'Auditorium', description: 'Main hall', capacity: '300 seats', status: 'Active', visibility: 'both', amenities: ['Aircon'], images: [] },
    { id: 'fac-no-amenities', name: 'Old Room', description: 'Needs update', capacity: '30 seats', status: 'Active', visibility: 'both', amenities: [], images: [] }
  ]);

  // 1a. Missing description -> blocked
  await els.addFacilityBtn.dispatch('click');
  els.facName.value = 'Conference Room';
  els.facDescription.value = '';
  els.facCapacity.value = '50 seats';
  els.facStatus.value = 'Active';
  els.facVisibility.value = 'both';
  els.amenityInput.value = 'Aircon';
  await els.facilityForm.dispatch('submit');
  assert.strictEqual(savedCalls.length, 0, 'Save must be blocked when description is empty');
  assert(alerts.some(a => /description/i.test(a)), 'Alert must mention description');

  // 1b. Missing capacity -> blocked
  alerts.length = 0;
  els.facDescription.value = 'Spacious meeting room';
  els.facCapacity.value = '   ';
  await els.facilityForm.dispatch('submit');
  assert.strictEqual(savedCalls.length, 0, 'Save must be blocked when capacity is empty');
  assert(alerts.some(a => /capacity/i.test(a)), 'Alert must mention capacity');

  // 1c. Missing amenities -> blocked
  alerts.length = 0;
  await els.addFacilityBtn.dispatch('click');
  els.facName.value = 'Conference Room';
  els.facDescription.value = 'Spacious meeting room';
  els.facCapacity.value = '50 seats';
  els.facStatus.value = 'Active';
  els.facVisibility.value = 'both';
  els.amenityInput.value = '';
  await els.facilityForm.dispatch('submit');
  assert.strictEqual(savedCalls.length, 0, 'Save must be blocked when no amenities are added');
  assert(alerts.some(a => /amenit/i.test(a)), 'Alert must mention amenity/amenities');

  // 1d. Amenity typed without pressing Enter + 0 photos -> flushes & saves!
  alerts.length = 0;
  els.amenityInput.value = 'Aircon, Projector';
  await els.facilityForm.dispatch('submit');
  assert.strictEqual(savedCalls.length, 1, 'Save must succeed with flushed amenityInput and 0 photos');
  assert.deepStrictEqual(savedCalls[0].data.amenities, ['Aircon', 'Projector']);
  assert.deepStrictEqual(savedCalls[0].images, []);

  // 1e. Edit Facility with missing capacity -> blocked
  alerts.length = 0;
  await box.editFacility('fac-existing');
  els.facCapacity.value = '';
  await els.facilityForm.dispatch('submit');
  assert.strictEqual(savedCalls.length, 1, 'Edit must also block save when capacity is cleared');
  assert(alerts.some(a => /capacity/i.test(a)), 'Edit alert must mention capacity');

  // 1f. Stale amenityInput must be cleared on closeFacilityModal() & editFacility() (Review Finding #3)
  els.amenityInput.value = 'StaleLeak';
  box.closeFacilityModal();
  assert.strictEqual(els.amenityInput.value, '', 'closeFacilityModal must clear stale amenityInput');

  els.amenityInput.value = 'StaleLeak';
  await box.editFacility('fac-no-amenities');
  assert.strictEqual(els.amenityInput.value, '', 'editFacility must clear stale amenityInput');
  alerts.length = 0;
  await els.facilityForm.dispatch('submit');
  assert.strictEqual(savedCalls.length, 1, 'Stale amenityInput must not leak onto edited facility with 0 amenities');
  assert(alerts.some(a => /amenit/i.test(a)), 'Empty-amenity facility must still be blocked');

  console.log('TASK_1_FACILITY_VALIDATION_PASSED');
}

// ============================================================
// TASK 2: Split Staff Account Names (Last, First, M.I. Default N/A)
//         & 11-digit 09XXXXXXXXX Philippine Mobile Validation
// ============================================================
async function testAccountNamesAndPhone() {
  // 2a. Utils.parseFullNameParts & UserModel persistence
  const storedUsers = {};
  const umBox = vm.createContext({
    console, Date, Math, Array, Object, String, Number, Boolean, Promise, Set, Map, RegExp,
    Logger: { info() {}, warn() {}, error() {} },
    Session: { profile: { uid: 'admin-1' } },
    auth: { currentUser: { uid: 'admin-1' } },
    firebase: { firestore: { FieldValue: { serverTimestamp: () => 'TS' } } },
    db: {
      collection() {
        return {
          doc(id) {
            return {
              async set(data) { storedUsers[id] = { ...data }; },
              async update(patch) { storedUsers[id] = { ...(storedUsers[id] || {}), ...patch }; }
            };
          }
        };
      }
    }
  });
  umBox.window = umBox;
  loadIntoSandbox(umBox, 'js/core/utils.js');
  loadIntoSandbox(umBox, 'js/models/user-model.js');

  assert.strictEqual(typeof umBox.Utils.parseFullNameParts, 'function', 'Utils.parseFullNameParts must be exported');
  assert.deepStrictEqual(
    JSON.parse(JSON.stringify(umBox.Utils.parseFullNameParts('Dela Cruz, Juan P.'))),
    { lastName: 'Dela Cruz', firstName: 'Juan', middleInitial: 'P' }
  );
  assert.deepStrictEqual(
    JSON.parse(JSON.stringify(umBox.Utils.parseFullNameParts('Santos, Maria'))),
    { lastName: 'Santos', firstName: 'Maria', middleInitial: 'N/A' }
  );
  assert.deepStrictEqual(
    JSON.parse(JSON.stringify(umBox.Utils.parseFullNameParts('CHRISTIAN JAY A. PANCHACALA'))),
    { lastName: 'PANCHACALA', firstName: 'CHRISTIAN JAY', middleInitial: 'A' }
  );
  assert.deepStrictEqual(
    JSON.parse(JSON.stringify(umBox.Utils.parseFullNameParts('JOHN PAUL LEONES'))),
    { lastName: 'LEONES', firstName: 'JOHN PAUL', middleInitial: 'N/A' }
  );

  // Review Finding #1: '-', 'none', 'n.a.', 'N.A' must normalize cleanly to 'N/A' and never leak into fullName
  for (const blankish of ['', '-', 'none', 'NONE', 'n/a', 'N/A', 'n.a.', 'N.A']) {
    assert.strictEqual(umBox.Utils.orNA(blankish), 'N/A', `Utils.orNA(${JSON.stringify(blankish)}) must return N/A`);
    assert.strictEqual(umBox.Utils.formatCombinedName('Santos', 'Maria', blankish), 'Santos, Maria', `formatCombinedName must omit ${JSON.stringify(blankish)}`);
  }
  assert.deepStrictEqual(
    JSON.parse(JSON.stringify(umBox.Utils.parseFullNameParts('Santos, Maria N.A.'))),
    { lastName: 'Santos', firstName: 'Maria', middleInitial: 'N/A' }
  );
  assert.deepStrictEqual(
    JSON.parse(JSON.stringify(umBox.Utils.parseFullNameParts('Santos, Maria -'))),
    { lastName: 'Santos', firstName: 'Maria', middleInitial: 'N/A' }
  );

  // Review Finding #2: account modals must use responsive .name-grid (no inline 3-col override)
  const dashHtmlForAcc = fs.readFileSync(path.join(ROOT, 'dashboard.html'), 'utf8');
  assert(!dashHtmlForAcc.includes('grid-template-columns:1fr 1fr 110px'), 'Account modals must not hardcode inline 3-col grid over mobile media query');
  assert(
    dashHtmlForAcc.includes('<div class="name-grid">') &&
    dashHtmlForAcc.includes('id="accLastName"') &&
    dashHtmlForAcc.includes('id="regLastName"'),
    'Account modals must use responsive .name-grid class'
  );

  await umBox.UserModel.createProfile('u-1', {
    email: 'maria@sic.edu.ph',
    lastName: 'Santos',
    firstName: 'Maria',
    middleInitial: '',
    contactNumber: '09171234567',
    position: 'FIC',
    role: 'facility_incharge',
    status: 'Active'
  });
  assert.strictEqual(storedUsers['u-1'].middleInitial, 'N/A');
  assert.strictEqual(storedUsers['u-1'].fullName, 'Santos, Maria');

  await umBox.UserModel.createProfile('u-2', {
    email: 'juan@sic.edu.ph',
    lastName: 'Dela Cruz',
    firstName: 'Juan',
    middleInitial: 'p.',
    contactNumber: '09171234567',
    position: 'Admin',
    role: 'admin',
    status: 'Active'
  });
  assert.strictEqual(storedUsers['u-2'].middleInitial, 'P');
  assert.strictEqual(storedUsers['u-2'].fullName, 'Dela Cruz, Juan P.');

  // 2b. AccountController Create, Edit (legacy), and Register Existing validation
  const accEls = {
    accountsTableBody: makeElement('accountsTableBody'),
    accountsEmptyState: makeElement('accountsEmptyState'),
    addAccountBtn: makeElement('addAccountBtn'),
    registerExistingLoginBtn: makeElement('registerExistingLoginBtn'),
    accountModal: makeElement('accountModal'),
    accountModalTitle: makeElement('accountModalTitle'),
    accountForm: makeElement('accountForm'),
    accLastName: makeElement('accLastName', ''),
    accFirstName: makeElement('accFirstName', ''),
    accMiddleInitial: makeElement('accMiddleInitial', 'N/A'),
    accEmail: makeElement('accEmail', ''),
    accContact: makeElement('accContact', ''),
    accPosition: makeElement('accPosition', ''),
    accRole: makeElement('accRole', 'facility_incharge'),
    accStatus: makeElement('accStatus', 'Active'),
    accPasswordGroup: makeElement('accPasswordGroup'),
    accPassword: makeElement('accPassword', ''),
    accPasswordConfirm: makeElement('accPasswordConfirm', ''),
    toggleAccPasswordBtn: makeElement('toggleAccPasswordBtn'),
    accountSubmitBtn: makeElement('accountSubmitBtn'),
    registerExistingModal: makeElement('registerExistingModal'),
    registerExistingForm: makeElement('registerExistingForm'),
    regUid: makeElement('regUid', ''),
    regEmail: makeElement('regEmail', ''),
    regLastName: makeElement('regLastName', ''),
    regFirstName: makeElement('regFirstName', ''),
    regMiddleInitial: makeElement('regMiddleInitial', 'N/A'),
    regContact: makeElement('regContact', ''),
    regPosition: makeElement('regPosition', ''),
    regRole: makeElement('regRole', 'facility_incharge'),
    regStatus: makeElement('regStatus', 'Active'),
    registerExistingSubmitBtn: makeElement('registerExistingSubmitBtn'),
    deleteAccountConfirmModal: makeElement('deleteAccountConfirmModal'),
    deleteAccountName: makeElement('deleteAccountName'),
    confirmDeleteAccountBtn: makeElement('confirmDeleteAccountBtn')
  };
  accEls.accountForm.reset = () => {
    accEls.accLastName.value = '';
    accEls.accFirstName.value = '';
    accEls.accMiddleInitial.value = 'N/A';
    accEls.accEmail.value = '';
    accEls.accContact.value = '';
    accEls.accPosition.value = '';
    accEls.accPassword.value = '';
    accEls.accPasswordConfirm.value = '';
  };
  accEls.registerExistingForm.reset = () => {
    accEls.regUid.value = '';
    accEls.regEmail.value = '';
    accEls.regLastName.value = '';
    accEls.regFirstName.value = '';
    accEls.regMiddleInitial.value = 'N/A';
    accEls.regContact.value = '';
    accEls.regPosition.value = '';
  };

  const alerts = [];
  const createdProfiles = [];
  const updatedProfiles = [];
  let usersCb = null;

  const acBox = vm.createContext({
    console, Date, Math, Array, Object, String, Number, Boolean, Promise, Set, Map, RegExp,
    alert(msg) { alerts.push(String(msg)); },
    confirm: () => true,
    Logger: { info() {}, warn() {}, error() {} },
    Session: { requireAdmin: () => true, isAdmin: () => true, profile: { uid: 'admin-self' } },
    UiView: { showToast() {}, requirePassword: async () => true },
    ActivityLogModel: { log() {} },
    AuthModel: { createLoginWithSecondaryApp: async () => 'new-uid-1' },
    UserModel: {
      listenAll(cb) { usersCb = cb; return () => {}; },
      async createProfile(uid, payload) { createdProfiles.push({ uid, ...JSON.parse(JSON.stringify(payload)) }); },
      async update(uid, payload) { updatedProfiles.push({ uid, ...JSON.parse(JSON.stringify(payload)) }); }
    },
    document: {
      getElementById(id) { return accEls[id] || null; }
    }
  });
  acBox.window = acBox;
  loadIntoSandbox(acBox, 'js/core/utils.js');
  loadIntoSandbox(acBox, 'js/controllers/account-controller.js');
  acBox.AccountController.startListening();
  usersCb([
    { uid: 'legacy-1', fullName: 'CHRISTIAN JAY A. PANCHACALA', email: 'cj@sic.edu.ph', contactNumber: '09171234567', position: 'Administrator', role: 'admin', status: 'Active' }
  ]);

  // Invalid PH numbers must be blocked on Create
  for (const badPhone of ['08171234567', '0917123456', '091712345678', '639171234567']) {
    alerts.length = 0;
    await accEls.addAccountBtn.dispatch('click');
    accEls.accLastName.value = 'Reyes';
    accEls.accFirstName.value = 'Ana';
    accEls.accMiddleInitial.value = 'n/a';
    accEls.accEmail.value = 'ana@sic.edu.ph';
    accEls.accContact.value = badPhone;
    accEls.accPosition.value = 'FIC';
    accEls.accPassword.value = 'Pass1234';
    accEls.accPasswordConfirm.value = 'Pass1234';
    await accEls.accountForm.dispatch('submit');
    assert.strictEqual(createdProfiles.length, 0, `Bad phone ${badPhone} must be blocked on Create`);
    assert(alerts.some(a => /09/.test(a) && /11/.test(a)), `Alert for ${badPhone} must mention 09 and 11 digits`);
  }

  // Valid Create with lowercase "n/a" M.I. and 11-digit 09 phone
  alerts.length = 0;
  accEls.accContact.value = '09171234567';
  await accEls.accountForm.dispatch('submit');
  assert.strictEqual(createdProfiles.length, 1);
  assert.strictEqual(createdProfiles[0].lastName, 'Reyes');
  assert.strictEqual(createdProfiles[0].firstName, 'Ana');
  assert.strictEqual(createdProfiles[0].middleInitial, 'N/A');
  assert.strictEqual(createdProfiles[0].fullName, 'Reyes, Ana');
  assert.strictEqual(createdProfiles[0].contactNumber, '09171234567');

  // Legacy Edit pre-fill & phone check
  acBox.editAccount('legacy-1');
  assert.strictEqual(accEls.accLastName.value, 'PANCHACALA');
  assert.strictEqual(accEls.accFirstName.value, 'CHRISTIAN JAY');
  assert.strictEqual(accEls.accMiddleInitial.value, 'A');
  alerts.length = 0;
  accEls.accContact.value = '0917123';
  await accEls.accountForm.dispatch('submit');
  assert.strictEqual(updatedProfiles.length, 0, 'Bad phone must be blocked on Edit');

  accEls.accContact.value = '09181234567';
  await accEls.accountForm.dispatch('submit');
  assert.strictEqual(updatedProfiles.length, 1);
  assert.strictEqual(updatedProfiles[0].fullName, 'PANCHACALA, CHRISTIAN JAY A.');

  // Register Existing Login: bad phone blocked, valid phone & blank M.I. saves N/A
  alerts.length = 0;
  await accEls.registerExistingLoginBtn.dispatch('click');
  assert.strictEqual(accEls.regMiddleInitial.value, 'N/A');
  accEls.regUid.value = 'ext-uid-1';
  accEls.regEmail.value = 'pedro@sic.edu.ph';
  accEls.regLastName.value = 'Cruz';
  accEls.regFirstName.value = 'Pedro';
  accEls.regMiddleInitial.value = '';
  accEls.regContact.value = '08171234567';
  accEls.regPosition.value = 'FIC';
  await accEls.registerExistingForm.dispatch('submit');
  assert.strictEqual(createdProfiles.length, 1, 'Bad phone must be blocked on Register Existing');

  accEls.regContact.value = '09981234567';
  await accEls.registerExistingForm.dispatch('submit');
  assert.strictEqual(createdProfiles.length, 2);
  assert.strictEqual(createdProfiles[1].fullName, 'Cruz, Pedro');
  assert.strictEqual(createdProfiles[1].middleInitial, 'N/A');

  console.log('TASK_2_ACCOUNT_NAMES_AND_PHONE_PASSED');
}

// ============================================================
// TASK 3: Rename "Admin Portal" links & login subtitle
// ============================================================
function testPortalNaming() {
  const indexHtml   = fs.readFileSync(path.join(ROOT, 'index.html'), 'utf8');
  const bookingHtml = fs.readFileSync(path.join(ROOT, 'booking.html'), 'utf8');
  const adminHtml   = fs.readFileSync(path.join(ROOT, 'admin.html'), 'utf8');

  assert(indexHtml.includes('<a href="admin.html">FIC and Admin Portal</a>'), 'index.html must label portal link FIC and Admin Portal');
  assert(!indexHtml.includes('>Admin Portal<'), 'index.html must not contain old Admin Portal label');
  assert(bookingHtml.includes('<a href="admin.html">FIC and Admin Portal</a>'), 'booking.html must label portal link FIC and Admin Portal');
  assert(!bookingHtml.includes('>Admin Portal<'), 'booking.html must not contain old Admin Portal label');
  assert(adminHtml.includes('<p class="login-subtitle">FIC and Admin Portal</p>'), 'admin.html subtitle must say FIC and Admin Portal');

  console.log('TASK_3_PORTAL_NAMING_PASSED');
}

// ============================================================
// TASK 4: Plain-English Activity Logs Details Formatter
// ============================================================
function testActivityLogPlainEnglish() {
  const alBox = vm.createContext({
    console, Date, Math, Array, Object, String, Number, Boolean, Promise, Set, Map, RegExp,
    Logger: { info() {}, warn() {}, error() {} },
    Session: { isAdmin: () => true, requireAdmin: () => true },
    UiView: { showToast() {} },
    ActivityLogModel: {
      getCurrentMonthKey: () => '2026-12',
      listByMonth: async () => []
    },
    document: {
      getElementById: () => null,
      createElement: () => ({ value: '', textContent: '' })
    }
  });
  alBox.window = alBox;
  loadIntoSandbox(alBox, 'js/core/utils.js');
  loadIntoSandbox(alBox, 'js/controllers/activity-log-controller.js');

  assert.strictEqual(
    typeof alBox.ActivityLogController.formatDetailsSummary,
    'function',
    'ActivityLogController.formatDetailsSummary must be exported'
  );

  const fmt = (action, details, targetLabel = '') =>
    alBox.ActivityLogController.formatDetailsSummary({ action, details, targetLabel });

  const assertNoRawTokens = (str, ctx) => {
    for (const forbidden of ['fullName:', 'role:', 'facility_incharge', 'idle_timeout', 'maxQty:', 'nextSequence:', 'ficContactEmail:', 'contactNumber:', 'previousStatus:', 'newStatus:']) {
      assert(!str.includes(forbidden), `[${ctx}] must not leak raw token "${forbidden}", got: "${str}"`);
    }
  };

  // Auth logs (exact shape from user's screenshot!)
  const loginAdmin = fmt('AUTH_LOGIN', { role: 'admin', fullName: 'CHRISTIAN JAY A. PANCHACALA' });
  assert.strictEqual(loginAdmin, 'Signed in as Administrator');
  assertNoRawTokens(loginAdmin, 'AUTH_LOGIN admin');

  const loginFic = fmt('AUTH_LOGIN', { fullName: 'JOHN PAUL LEONES', role: 'facility_incharge' });
  assert.strictEqual(loginFic, 'Signed in as Facility-In-Charge');
  assertNoRawTokens(loginFic, 'AUTH_LOGIN fic');

  const logoutIdle = fmt('AUTH_LOGOUT', { role: 'admin', fullName: 'Admin', reason: 'idle_timeout' });
  assert.strictEqual(logoutIdle, 'Signed out automatically due to inactivity (Administrator)');
  assertNoRawTokens(logoutIdle, 'AUTH_LOGOUT idle');

  const logoutManual = fmt('AUTH_LOGOUT', { role: 'facility_incharge', fullName: 'Staff' });
  assert.strictEqual(logoutManual, 'Signed out manually (Facility-In-Charge)');

  // Bookings
  const approveStr = fmt('BOOKING_APPROVE', {
    requester: 'Dela Cruz, Juan',
    location: 'Gymnasium',
    startDate: '2026-12-10',
    endDate: '2026-12-10',
    driverName: 'Pedro Santos'
  });
  assert(approveStr.includes('Dela Cruz, Juan') && approveStr.includes('Gymnasium') && approveStr.includes('Dec 10, 2026') && approveStr.includes('Pedro Santos'), approveStr);
  assertNoRawTokens(approveStr, 'BOOKING_APPROVE');

  const rejectStr = fmt('BOOKING_REJECT', {
    requester: 'Dela Cruz, Juan',
    location: 'Gymnasium',
    denialReason: 'Schedule conflict'
  });
  assert(rejectStr.includes('Dela Cruz, Juan') && rejectStr.includes('Reason: Schedule conflict'), rejectStr);
  assertNoRawTokens(rejectStr, 'BOOKING_REJECT');

  // Account creation
  const accCreate = fmt('ACCOUNT_CREATE', {
    email: 'fic@sic.edu.ph',
    fullName: 'Santos, Maria',
    contactNumber: '09171234567',
    position: 'FIC Staff',
    role: 'facility_incharge',
    status: 'Active'
  });
  assert(accCreate.includes('Facility-In-Charge') && accCreate.includes('FIC Staff') && accCreate.includes('09171234567'), accCreate);
  assertNoRawTokens(accCreate, 'ACCOUNT_CREATE');

  // Equipment creation
  const eqCreate = fmt('EQUIPMENT_CREATE', { name: 'Projector', visibility: 'both', maxQty: 5, status: 'Active' });
  assert(eqCreate.includes('Internal & External') && eqCreate.includes('Max Qty: 5') && eqCreate.includes('Active'), eqCreate);
  assertNoRawTokens(eqCreate, 'EQUIPMENT_CREATE');

  // Settings
  const idUpdate = fmt('SETTINGS_BOOKING_ID_UPDATE', { prefix: 'SIC', year: '2026', nextSequence: 12 });
  assert.strictEqual(idUpdate, 'Updated next Booking ID to SIC-2026-012');
  assertNoRawTokens(idUpdate, 'SETTINGS_BOOKING_ID_UPDATE');

  const sigUpdate = fmt('SETTINGS_SIGNATORIES_UPDATE', {
    facilitiesInCharge: 'Engr. Cruz',
    comptroller: 'Ms. Reyes',
    ficContactEmail: 'fic@sic.edu.ph'
  });
  assert(sigUpdate.includes('Engr. Cruz') && sigUpdate.includes('fic@sic.edu.ph'), sigUpdate);
  assertNoRawTokens(sigUpdate, 'SETTINGS_SIGNATORIES_UPDATE');

  const testToggle = fmt('SETTINGS_TESTING_MODE_TOGGLE', { testingMode: false });
  assert(testToggle.includes('Production') || testToggle.includes('Disabled'), testToggle);

  // Reports
  const reportPdf = fmt('REPORT_EXPORT', {
    format: 'PDF (Print-Only)',
    count: 14,
    verificationCode: 'ABCD-1234-EF56'
  });
  assert.strictEqual(reportPdf, 'Downloaded PDF (Print-Only) report with 14 records (Verification Code: ABCD-1234-EF56)');

  // Unknown future action fallback must humanize camelCase keys & enum slugs
  const unknownStr = fmt('FUTURE_CUSTOM_ACTION', { customFieldName: 'facility_incharge', maxLimit: 3 });
  assert(unknownStr.includes('Custom Field Name: Facility-In-Charge') && unknownStr.includes('Max Limit: 3'), unknownStr);
  assert(!unknownStr.includes('customFieldName') && !unknownStr.includes('facility_incharge'), unknownStr);

  console.log('TASK_4_ACTIVITY_LOG_DETAILS_PASSED');
}

// ============================================================
// TASK 5: Notifications — "Read All" alongside "Clear"
// ============================================================
async function testNotificationsReadAllAndClear() {
  const nEls = {
    notifWrapper: makeElement('notifWrapper'),
    notifBellBtn: makeElement('notifBellBtn'),
    notifBadge: makeElement('notifBadge'),
    notifStatusDot: makeElement('notifStatusDot'),
    notifDropdown: makeElement('notifDropdown'),
    notifPermBanner: makeElement('notifPermBanner'),
    notifMuteBtn: makeElement('notifMuteBtn'),
    notifReadAllBtn: makeElement('notifReadAllBtn'),
    notifClearBtn: makeElement('notifClearBtn'),
    notifList: makeElement('notifList')
  };
  nEls.notifReadAllBtn.style.display = 'none';
  nEls.notifClearBtn.style.display = 'none';
  nEls.notifBadge.style.display = 'none';

  const storage = {};
  const nBox = vm.createContext({
    console, Date, Math, Array, Object, String, Number, Boolean, Promise, Set, Map, RegExp, JSON,
    Logger: { info() {}, warn() {}, error() {} },
    localStorage: { getItem: (k) => storage['l_' + k] || null, setItem: (k, v) => { storage['l_' + k] = String(v); } },
    sessionStorage: { getItem: (k) => storage['s_' + k] || null, setItem: (k, v) => { storage['s_' + k] = String(v); } },
    document: {
      title: 'Dashboard',
      hidden: false,
      hasFocus: () => true,
      getElementById(id) { return nEls[id] || null; },
      addEventListener() {},
      removeEventListener() {},
      querySelector() { return null; },
      querySelectorAll() { return []; }
    },
    addEventListener() {}
  });
  nBox.window = nBox;
  loadIntoSandbox(nBox, 'js/core/utils.js');
  loadIntoSandbox(nBox, 'js/services/notification-service.js');

  nBox.BookingNotifier.init();

  // Initially empty: both Read All & Clear hidden
  assert.strictEqual(nEls.notifReadAllBtn.style.display, 'none', 'Read All must start hidden when 0 unread');
  assert.strictEqual(nEls.notifClearBtn.style.display, 'none', 'Clear must start hidden when 0 items');

  // Notify 2 bookings
  nBox.BookingNotifier.notify({ id: 'b-1', referenceId: 'SIC-2026-001', name: 'Juan Dela Cruz', facility: 'Gymnasium', startDate: '2026-12-10' }, 'new_internal');
  nBox.BookingNotifier.notify({ id: 'b-2', referenceId: 'SIC-2026-002', name: 'Maria Santos', facility: 'Auditorium', startDate: '2026-12-12' }, 'receipt_uploaded');

  assert.strictEqual(nEls.notifBadge.textContent, '2');
  assert.strictEqual(nEls.notifBadge.style.display, 'inline-flex');
  assert.strictEqual(nEls.notifReadAllBtn.style.display, 'inline-flex', 'Read All must appear when unread > 0');
  assert.strictEqual(nEls.notifClearBtn.style.display, 'inline-flex', 'Clear must appear when items > 0');
  assert.strictEqual(nBox.BookingNotifier.isUnreadBooking('b-1'), true);

  // Click Read All -> marks all read, hides badge & Read All, KEEPS items & Clear visible
  await nEls.notifReadAllBtn.dispatch('click');
  assert.strictEqual(nEls.notifBadge.style.display, 'none', 'Badge must hide after Read All');
  assert.strictEqual(nEls.notifReadAllBtn.style.display, 'none', 'Read All must hide when 0 unread remain');
  assert.strictEqual(nEls.notifClearBtn.style.display, 'inline-flex', 'Clear must remain visible after Read All');
  assert.strictEqual(nBox.BookingNotifier.isUnreadBooking('b-1'), false);
  assert(nEls.notifList.innerHTML.includes('SIC-2026-001') && nEls.notifList.innerHTML.includes('SIC-2026-002'), 'Read All must keep notification history items');
  assert(!nEls.notifList.innerHTML.includes('notif-item unread'), 'Items must no longer carry unread class after Read All');

  // Click Clear -> removes all items and hides Clear
  await nEls.notifClearBtn.dispatch('click');
  assert.strictEqual(nEls.notifClearBtn.style.display, 'none', 'Clear must hide when history is empty');
  assert.strictEqual(nEls.notifReadAllBtn.style.display, 'none');
  assert(nEls.notifList.innerHTML.includes('No recent booking alerts'), 'Clear must show empty alerts message');

  // Verify dashboard.html contains both buttons
  const dashHtml = fs.readFileSync(path.join(ROOT, 'dashboard.html'), 'utf8');
  assert(dashHtml.includes('id="notifReadAllBtn"') && dashHtml.includes('id="notifClearBtn"'), 'dashboard.html must have both Read All and Clear buttons');

  console.log('TASK_5_NOTIFICATIONS_READ_ALL_PASSED');
}

(async () => {
  await testFacilityValidation();
  await testAccountNamesAndPhone();
  testPortalNaming();
  testActivityLogPlainEnglish();
  await testNotificationsReadAllAndClear();
  console.log('ALL_ADMIN_UX_IMPROVEMENTS_TESTS_PASSED');
})().catch(err => {
  console.error(err);
  process.exit(1);
});
