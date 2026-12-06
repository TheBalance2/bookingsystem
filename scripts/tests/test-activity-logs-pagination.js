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
    innerHTML: '',
    textContent: '',
    style: {},
    _pageButtons: [],
    addEventListener(evt, fn) {
      if (!listeners[evt]) listeners[evt] = [];
      listeners[evt].push(fn);
    },
    async dispatch(evt, ev = {}) {
      for (const fn of (listeners[evt] || [])) {
        await fn({ preventDefault() {}, stopPropagation() {}, ...ev });
      }
    },
    querySelectorAll(sel) {
      if (sel === 'button[data-page]') return this._pageButtons;
      return [];
    }
  };
}

function wirePaginationButtons(pagEl) {
  // Parse <button ... data-page="N" [disabled] ...> from rendered HTML so test can click real pages
  const btns = [];
  const regex = /<button\b([^>]*)>/gi;
  let m;
  while ((m = regex.exec(pagEl.innerHTML)) !== null) {
    const attrs = m[1];
    const pageMatch = /data-page="(\d+)"/i.exec(attrs);
    if (!pageMatch) continue;
    const btnListeners = {};
    btns.push({
      disabled: /\bdisabled\b/i.test(attrs),
      getAttribute(k) { return k === 'data-page' ? pageMatch[1] : null; },
      addEventListener(evt, fn) {
        if (!btnListeners[evt]) btnListeners[evt] = [];
        btnListeners[evt].push(fn);
      },
      click() {
        (btnListeners.click || []).forEach(fn => fn());
      }
    });
  }
  pagEl._pageButtons = btns;
}

(async () => {
  // 25 synthetic activity log entries
  const mockLogs = Array.from({ length: 25 }, (_, i) => ({
    id: `log-${i + 1}`,
    action: 'AUTH_LOGIN',
    category: i < 12 ? 'Auth' : 'Booking',
    actorUid: 'u1',
    actorName: `Staff ${i + 1}`,
    actorEmail: `staff${i + 1}@sic.edu.ph`,
    actorRole: 'admin',
    targetLabel: `TARGET-${String(i + 1).padStart(2, '0')}`,
    details: { role: 'admin', fullName: `Staff ${i + 1}` },
    _createdMs: Date.UTC(2026, 11, 6, 8, 0, 0) - i * 60000
  }));

  const els = {
    logMonthFilter: makeEl('logMonthFilter', '2026-12'),
    logAccountFilter: makeEl('logAccountFilter', 'all'),
    logCategoryFilter: makeEl('logCategoryFilter', 'all'),
    logSearchInput: makeEl('logSearchInput', ''),
    activityLogsTableBody: makeEl('activityLogsTableBody'),
    activityLogsEmptyState: makeEl('activityLogsEmptyState'),
    activityLogsPagination: makeEl('activityLogsPagination'),
    logStatTotal: makeEl('logStatTotal'),
    logStatApprovals: makeEl('logStatApprovals'),
    logStatRejections: makeEl('logStatRejections'),
    logStatTopActor: makeEl('logStatTopActor')
  };
  els.logAccountFilter.appendChild = () => {};

  // Automatically parse pagination buttons whenever innerHTML is assigned
  let _pagHtml = '';
  Object.defineProperty(els.activityLogsPagination, 'innerHTML', {
    get() { return _pagHtml; },
    set(v) { _pagHtml = String(v || ''); wirePaginationButtons(els.activityLogsPagination); }
  });

  const box = vm.createContext({
    console, Date, Math, Array, Object, String, Number, Boolean, Promise, Set, Map, RegExp,
    Logger: { info() {}, warn() {}, error() {} },
    Session: { isAdmin: () => true, requireAdmin: () => true },
    UiView: { showToast() {} },
    ActivityLogModel: {
      getCurrentMonthKey: () => '2026-12',
      listByMonth: async () => mockLogs
    },
    document: {
      getElementById(id) { return els[id] || null; },
      createElement() { return { value: '', textContent: '' }; }
    }
  });
  box.window = box;
  loadIntoSandbox(box, 'js/core/utils.js');
  loadIntoSandbox(box, 'js/controllers/activity-log-controller.js');

  await box.ActivityLogController.loadMonthLogs('2026-12');

  const countRows = (html) => (html.match(/<tr>/g) || []).length;

  // Page 1: exactly 10 rows (TARGET-01 .. TARGET-10), NOT 25!
  assert.strictEqual(countRows(els.activityLogsTableBody.innerHTML), 10, 'Page 1 must display exactly 10 activity logs');
  assert(els.activityLogsTableBody.innerHTML.includes('TARGET-01') && els.activityLogsTableBody.innerHTML.includes('TARGET-10'));
  assert(!els.activityLogsTableBody.innerHTML.includes('TARGET-11'), 'Row 11 must not appear on Page 1');
  assert.strictEqual(els.activityLogsPagination.style.display, 'flex', 'Pagination bar must be visible');
  assert(els.activityLogsPagination.innerHTML.includes('1&ndash;10') && els.activityLogsPagination.innerHTML.includes('25'), 'Summary must show 1-10 of 25');
  assert(els.activityLogsPagination.innerHTML.includes('Page 1 of 3'));
  // Stats still reflect full month (25)
  assert.strictEqual(els.logStatTotal.textContent, '25');

  // Click Page 2 -> rows 11..20
  const page2Btn = els.activityLogsPagination._pageButtons.find(b => b.getAttribute('data-page') === '2' && !b.disabled);
  assert(page2Btn, 'Page 2 button must exist');
  page2Btn.click();
  assert.strictEqual(countRows(els.activityLogsTableBody.innerHTML), 10, 'Page 2 must display 10 activity logs');
  assert(els.activityLogsTableBody.innerHTML.includes('TARGET-11') && els.activityLogsTableBody.innerHTML.includes('TARGET-20'));
  assert(els.activityLogsPagination.innerHTML.includes('Page 2 of 3'));

  // Click Page 3 -> remaining 5 rows (21..25)
  const page3Btn = els.activityLogsPagination._pageButtons.find(b => b.getAttribute('data-page') === '3' && !b.disabled);
  assert(page3Btn, 'Page 3 button must exist');
  page3Btn.click();
  assert.strictEqual(countRows(els.activityLogsTableBody.innerHTML), 5, 'Page 3 must display remaining 5 activity logs');
  assert(els.activityLogsTableBody.innerHTML.includes('TARGET-21') && els.activityLogsTableBody.innerHTML.includes('TARGET-25'));
  assert(els.activityLogsPagination.innerHTML.includes('Page 3 of 3'));

  // Changing category filter from Page 3 resets cleanly back to Page 1 (12 Auth items -> 10 on Page 1 of 2)
  els.logCategoryFilter.value = 'Auth';
  await els.logCategoryFilter.dispatch('change');
  assert.strictEqual(countRows(els.activityLogsTableBody.innerHTML), 10, 'Filtered Page 1 must show 10 of 12 Auth logs');
  assert(els.activityLogsPagination.innerHTML.includes('Page 1 of 2'));

  // Search yielding 0 matches hides pagination
  els.logSearchInput.value = 'DOES_NOT_EXIST_XYZ';
  await els.logSearchInput.dispatch('input');
  assert.strictEqual(countRows(els.activityLogsTableBody.innerHTML), 0);
  assert.strictEqual(els.activityLogsPagination.style.display, 'none', 'Pagination must hide on empty results');

  // Verify dashboard.html has #activityLogsPagination container
  const dashHtml = fs.readFileSync(path.join(ROOT, 'dashboard.html'), 'utf8');
  assert(dashHtml.includes('id="activityLogsPagination"'), 'dashboard.html must contain #activityLogsPagination');

  console.log('ALL_ACTIVITY_LOGS_PAGINATION_TESTS_PASSED');
})().catch(err => {
  console.error(err);
  process.exit(1);
});
