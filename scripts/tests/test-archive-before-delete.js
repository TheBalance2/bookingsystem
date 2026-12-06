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

(async () => {
  // ============================================================
  // 1. BookingModel: archiveOne() & archive-required remove()
  // ============================================================
  const docs = new Map([
    ['b-app', { referenceId: 'SIC-2026-001', status: 'Approved', archived: false, startDate: '2026-12-10' }],
    ['b-den-active', { referenceId: 'SIC-2026-002', status: 'Rejected', archived: false, startDate: '2026-12-11' }],
    ['b-den-archived', { referenceId: 'SIC-2026-003', status: 'Rejected', archived: true, archiveYear: 2026, startDate: '2026-12-12' }]
  ]);
  const updated = {};
  const deleted = [];

  const bmBox = vm.createContext({
    console, Date, Math, Array, Object, String, Number, Boolean, Promise, Set, Map, RegExp,
    Logger: { info() {}, warn() {}, error() {} },
    firebase: { firestore: { FieldValue: { serverTimestamp: () => 'SERVER_TS' } } },
    db: {
      collection(col) {
        return {
          doc(id) {
            return {
              _path: `${col}/${id}`,
              async get() {
                if (col === 'bookings' && docs.has(id)) {
                  return { exists: true, data: () => ({ ...docs.get(id) }) };
                }
                return { exists: false, data: () => null };
              },
              async update(patch) {
                updated[`${col}/${id}`] = { ...(updated[`${col}/${id}`] || {}), ...patch };
                if (col === 'bookings' && docs.has(id)) {
                  docs.set(id, { ...docs.get(id), ...patch });
                }
              },
              async set(patch) {
                updated[`${col}/${id}`] = { ...(updated[`${col}/${id}`] || {}), ...patch };
              }
            };
          }
        };
      },
      batch() {
        const ops = [];
        return {
          delete(ref) { ops.push({ type: 'delete', path: ref._path }); },
          update(ref, data) { ops.push({ type: 'update', path: ref._path, data }); },
          set(ref, data) { ops.push({ type: 'set', path: ref._path, data }); },
          async commit() {
            ops.forEach(op => {
              if (op.type === 'delete') deleted.push(op.path);
              else updated[op.path] = { ...(updated[op.path] || {}), ...op.data };
            });
          }
        };
      }
    }
  });
  bmBox.window = bmBox;
  loadIntoSandbox(bmBox, 'js/core/utils.js');
  loadIntoSandbox(bmBox, 'js/models/booking-model.js');
  const { BookingModel } = bmBox;

  // 1a. remove() MUST refuse an active (unarchived) Denied booking
  let threwUnarchived = false;
  try {
    await BookingModel.remove('b-den-active', false, false, '', 'Rejected', false);
  } catch (err) {
    threwUnarchived = /archive/i.test(err.message);
  }
  assert.strictEqual(threwUnarchived, true, 'BookingModel.remove must refuse unarchived Denied bookings');
  assert(!deleted.includes('bookings/b-den-active'), 'Unarchived Denied booking must NOT be deleted');

  // 1b. archiveOne() must exist, refuse Approved booking, and archive active Denied booking
  assert.strictEqual(typeof BookingModel.archiveOne, 'function', 'BookingModel.archiveOne must exist');
  let threwArchiveApproved = false;
  try {
    await BookingModel.archiveOne({ id: 'b-app', ...docs.get('b-app') }, 'admin@sic.edu.ph');
  } catch (err) {
    threwArchiveApproved = /Denied/i.test(err.message);
  }
  assert.strictEqual(threwArchiveApproved, true, 'archiveOne must refuse non-Denied bookings');

  const archivedRes = await BookingModel.archiveOne({ id: 'b-den-active', ...docs.get('b-den-active') }, 'admin@sic.edu.ph');
  assert.strictEqual(archivedRes.archived, true);
  assert.strictEqual(archivedRes.archiveYear, 2026);
  assert.strictEqual(updated['bookings/b-den-active'].archived, true);
  assert.strictEqual(updated['public_schedule/b-den-active'].archived, true);

  // 1c. Once archived, remove() succeeds for Archived Denied booking
  await BookingModel.remove('b-den-archived', false, false, '', 'Rejected', true);
  assert(deleted.includes('bookings/b-den-archived'), 'Archived Denied booking must be permanently deletable');

  // ============================================================
  // 2. DashboardView: table buttons & details modal labels
  // ============================================================
  const makeMockBtn = () => ({ style: { display: '' }, textContent: '', onclick: null, classList: { add() {}, remove() {} } });
  const modalApproveBtn = makeMockBtn();
  const modalRejectBtn  = makeMockBtn();
  const modalDeleteBtn  = makeMockBtn();
  const detailsModal    = { classList: { add() {}, remove() {} } };
  const detailsContent  = { innerHTML: '' };
  const bookingsTableBody = { innerHTML: '' };

  const viewBox = vm.createContext({
    console, Date, Math, Array, Object, String, Number, Boolean, Set, Map,
    BookingModel: { findApprovedConflicts: () => [] },
    Session: { isAdmin: () => true, isFacilityInCharge: () => false, isStaff: () => true, profile: { role: 'admin', status: 'Active' } },
    document: {
      getElementById(id) {
        const map = {
          bookingsTableBody,
          emptyState: { style: {} },
          detailsModal,
          detailsContent,
          modalApproveBtn,
          modalRejectBtn,
          modalDeleteBookingBtn: modalDeleteBtn
        };
        return map[id] || null;
      }
    }
  });
  viewBox.window = viewBox;
  loadIntoSandbox(viewBox, 'js/core/utils.js');
  loadIntoSandbox(viewBox, 'js/views/dashboard-view.js');

  const sampleList = [
    { id: 'd-active', referenceId: 'SIC-2026-010', status: 'Rejected', archived: false, facility: 'Gymnasium', name: 'Juan', userType: 'Internal', startDate: '2026-12-10' },
    { id: 'ar-app',   referenceId: 'SIC-2025-001', status: 'Approved', archived: true, archiveYear: 2025, facility: 'Chapel', name: 'Ana', userType: 'Internal', startDate: '2025-05-10' },
    { id: 'ar-den',   referenceId: 'SIC-2026-011', status: 'Rejected', archived: true, archiveYear: 2026, facility: 'Gymnasium', name: 'Pedro', userType: 'Internal', startDate: '2026-12-11' }
  ];

  viewBox.DashboardView.renderBookingsTable(sampleList, sampleList.length, false, { currentPage: 1, pageSize: 10 });
  const html = bookingsTableBody.innerHTML;
  assert(html.includes("deleteBooking('d-active')"), 'Active Denied row must show archive/delete button');
  assert(/Move Denied Reservation to Archive/i.test(html), 'Active Denied delete button tooltip must explain moving to Archive');
  assert(html.includes("restoreBooking('ar-app')") && !html.includes("deleteBooking('ar-app')"), 'Archived Approved row must show Restore only (NO delete)');
  assert(html.includes("restoreBooking('ar-den')") && html.includes("deleteBooking('ar-den')"), 'Archived Denied row must show BOTH Restore and Permanently Delete');
  assert(/Permanently Delete Archived Denied Reservation/i.test(html), 'Archived Denied delete button tooltip must explain permanent deletion');

  // Details modal labels
  viewBox.DashboardView.renderBookingDetailsModal(sampleList[0], null, {});
  assert.strictEqual(modalDeleteBtn.style.display, 'inline-flex');
  assert.strictEqual(modalDeleteBtn.textContent, 'Move to Archive');

  viewBox.DashboardView.renderBookingDetailsModal(sampleList[2], null, {});
  assert.strictEqual(modalDeleteBtn.style.display, 'inline-flex');
  assert.strictEqual(modalDeleteBtn.textContent, 'Permanently Delete');

  viewBox.DashboardView.renderBookingDetailsModal(sampleList[1], null, {});
  assert.strictEqual(modalDeleteBtn.style.display, 'none');

  // ============================================================
  // 3. ActivityLogController: single-booking archive plain-English
  // ============================================================
  const alBox = vm.createContext({
    console, Date, Math, Array, Object, String, Number, Boolean, Promise, Set, Map, RegExp,
    Logger: { info() {}, warn() {}, error() {} },
    Session: { isAdmin: () => true, requireAdmin: () => true },
    UiView: { showToast() {} },
    ActivityLogModel: { getCurrentMonthKey: () => '2026-12', listByMonth: async () => [] },
    document: { getElementById: () => null, createElement: () => ({ value: '', textContent: '' }) }
  });
  alBox.window = alBox;
  loadIntoSandbox(alBox, 'js/core/utils.js');
  loadIntoSandbox(alBox, 'js/controllers/activity-log-controller.js');

  const singleArchMsg = alBox.ActivityLogController.formatDetailsSummary({
    action: 'BOOKING_ARCHIVE',
    details: { referenceId: 'SIC-2026-010', requester: 'Dela Cruz, Juan', archiveYear: 2026 }
  });
  assert(singleArchMsg.includes('SIC-2026-010') && /Archive/i.test(singleArchMsg), `Unexpected single archive summary: ${singleArchMsg}`);

  const yearArchMsg = alBox.ActivityLogController.formatDetailsSummary({
    action: 'BOOKING_ARCHIVE',
    details: { year: 2025, count: 12 }
  });
  assert.strictEqual(yearArchMsg, 'Archived 12 bookings from year 2025');

  // ============================================================
  // 4. firestore.rules enforces resource.data.archived == true for Admin delete
  // ============================================================
  const rulesText = fs.readFileSync(path.join(ROOT, 'firestore.rules'), 'utf8');
  assert(
    /isSuperAdmin\(\)\s*&&\s*resource\.data\.archived\s*==\s*true/.test(rulesText),
    'firestore.rules must enforce resource.data.archived == true for Admin booking deletion'
  );

  console.log('ALL_ARCHIVE_BEFORE_DELETE_TESTS_PASSED');
})().catch(err => {
  console.error(err);
  process.exit(1);
});
