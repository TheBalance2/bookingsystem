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

function makeEl(id, val = '') {
  const listeners = {};
  return {
    id,
    value: val,
    disabled: false,
    innerHTML: '',
    textContent: '',
    style: {},
    dataset: {},
    classList: { add() {}, remove() {}, contains: () => false },
    addEventListener(evt, fn) {
      if (!listeners[evt]) listeners[evt] = [];
      listeners[evt].push(fn);
    },
    async dispatch(evt, ev = {}) {
      for (const fn of (listeners[evt] || [])) {
        await fn({ preventDefault() {}, stopPropagation() {}, ...ev });
      }
    },
    reset() {},
    focus() {}
  };
}

(async () => {
  const els = {
    specialBookingBtn: makeEl('specialBookingBtn'),
    specialBookingModal: makeEl('specialBookingModal'),
    specialBookingForm: makeEl('specialBookingForm'),
    sbFacility: makeEl('sbFacility', 'Gymnasium'),
    sbClassroom: makeEl('sbClassroom', ''),
    sbVehicleGroup: makeEl('sbVehicleGroup'),
    sbDestinationGroup: makeEl('sbDestinationGroup'),
    sbClassroomGroup: makeEl('sbClassroomGroup'),
    sbDepartment: makeEl('sbDepartment', 'Administration'),
    sbCollegeSchoolGroup: makeEl('sbCollegeSchoolGroup'),
    sbCollegeSchool: makeEl('sbCollegeSchool', ''),
    sbOfficeHead: makeEl('sbOfficeHead', 'DR. OFFICE HEAD'),
    sbFirstName: makeEl('sbFirstName', 'JUAN'),
    sbLastName: makeEl('sbLastName', 'DELA CRUZ'),
    sbMiddleInitial: makeEl('sbMiddleInitial', 'P'),
    sbPosition: makeEl('sbPosition', 'DEAN'),
    sbContact: makeEl('sbContact', '09171234567'),
    sbEmail: makeEl('sbEmail', 'jdelacruz@sic.edu.ph'),
    sbAddress: makeEl('sbAddress', 'San Isidro College'),
    sbStartDate: makeEl('sbStartDate', '2026-12-20'),
    sbEndDate: makeEl('sbEndDate', '2026-12-20'),
    sbStartTime: makeEl('sbStartTime', '08:00'),
    sbEndTime: makeEl('sbEndTime', '10:00'),
    sbNumPersons: makeEl('sbNumPersons', '50'),
    sbPurpose: makeEl('sbPurpose', 'Institutional General Assembly'),
    sbConsiderations: makeEl('sbConsiderations', ''),
    sbDestination: makeEl('sbDestination', ''),
    sbEquipmentOptions: makeEl('sbEquipmentOptions'),
    sbSubmitBtn: makeEl('sbSubmitBtn')
  };
  els.sbCollegeSchoolGroup.style.display = 'none';

  const emailCalls = [];
  const toastCalls = [];

  const box = vm.createContext({
    console, Date, Math, Array, Object, String, Number, Boolean, Promise, Set, Map, RegExp,
    alert(msg) { throw new Error('Unexpected validation alert: ' + msg); },
    Logger: { info() {}, warn() {}, error() {} },
    Session: { requireStaff: () => true, isStaff: () => true, isAdmin: () => true },
    UiView: { showToast(type, title, msg) { toastCalls.push({ type, title, msg }); } },
    ActivityLogModel: { log() {} },
    BookingModel: {
      getApprovedConflictsLive: async () => [],
      create: async () => 'SIC-2026-099'
    },
    EmailService: {
      sendStatusNotification: async (bookingData, status) => {
        emailCalls.push({ bookingData: JSON.parse(JSON.stringify(bookingData)), status });
      }
    },
    document: {
      getElementById(id) { return els[id] || null; },
      querySelectorAll() { return []; },
      createElement() { return makeEl('dyn'); },
      createTextNode(t) { return { textContent: t }; }
    }
  });
  box.window = box;
  loadIntoSandbox(box, 'js/core/utils.js');
  loadIntoSandbox(box, 'js/controllers/special-booking-controller.js');

  await els.specialBookingForm.dispatch('submit');

  assert.strictEqual(emailCalls.length, 1, 'Special Booking must call EmailService.sendStatusNotification once');
  assert.strictEqual(emailCalls[0].status, 'Approved', 'Special Booking email status must be Approved');
  assert.strictEqual(emailCalls[0].bookingData.referenceId, 'SIC-2026-099');
  assert.strictEqual(emailCalls[0].bookingData.email, 'jdelacruz@sic.edu.ph');
  assert.strictEqual(emailCalls[0].bookingData.userType, 'Internal');
  assert.strictEqual(emailCalls[0].bookingData.facility, 'Gymnasium');
  assert.strictEqual(emailCalls[0].bookingData.status, 'Approved');

  console.log('ALL_SPECIAL_BOOKING_EMAIL_TESTS_PASSED');
})().catch(err => {
  console.error(err);
  process.exit(1);
});
