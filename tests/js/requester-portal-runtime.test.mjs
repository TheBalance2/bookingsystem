import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const ROOT = path.resolve(__dirname, '..', '..');

function loadScript(relPath, sandbox) {
  const code = fs.readFileSync(path.join(ROOT, relPath), 'utf8');
  vm.runInNewContext(code, sandbox, { filename: relPath });
}

class FakeClassList {
  constructor() { this.set = new Set(); }
  add(...names) { names.forEach(n => this.set.add(n)); }
  remove(...names) { names.forEach(n => this.set.delete(n)); }
  toggle(name, force) {
    if (force === undefined) {
      if (this.set.has(name)) { this.set.delete(name); return false; }
      this.set.add(name); return true;
    }
    if (force) { this.set.add(name); return true; }
    this.set.delete(name); return false;
  }
  contains(name) { return this.set.has(name); }
}

class FakeElement {
  constructor(tag = 'div', id = '') {
    this.tagName = tag.toUpperCase();
    this.id = id;
    this.value = '';
    this.textContent = '';
    this._innerHTML = '';
    this.disabled = false;
    this.style = { display: '' };
    this.dataset = {};
    this.attributes = {};
    this.classList = new FakeClassList();
    this.listeners = {};
    this.options = [];
    this.selectedIndex = -1;
  }
  get innerHTML() { return this._innerHTML; }
  set innerHTML(val) {
    this._innerHTML = String(val);
    if (this.tagName === 'SELECT') {
      this.options = [];
      this.selectedIndex = -1;
      this.value = '';
    }
  }
  appendChild(child) {
    if (this.tagName === 'SELECT' && child.tagName === 'OPTION') {
      this.options.push(child);
      if (this.selectedIndex === -1) {
        this.selectedIndex = 0;
        this.value = child.value;
      }
    }
    return child;
  }
  setAttribute(k, v) { this.attributes[k] = String(v); }
  getAttribute(k) { return this.attributes[k] ?? null; }
  addEventListener(type, fn) {
    (this.listeners[type] ||= []).push(fn);
  }
  dispatchEvent(ev) {
    (this.listeners[ev.type] || []).forEach(fn => fn(ev));
  }
  selectValue(val) {
    const idx = this.options.findIndex(o => o.value === val);
    if (idx >= 0) {
      this.selectedIndex = idx;
      this.value = val;
    }
  }
  reset() {
    this.dispatchEvent({ type: 'reset' });
  }
}

function createApiClientSandbox({ pathname, baseUrl, fetchImpl }) {
  const events = [];
  let sessionCleared = false;
  const locationObj = {
    origin: 'http://localhost',
    pathname,
    href: `http://localhost${pathname}`
  };
  const metas = {
    'app-base-url': baseUrl,
    'csrf-token': 'test-csrf-token'
  };
  const documentObj = {
    querySelector(sel) {
      const m = sel.match(/meta\[name="([^"]+)"\]/);
      if (m && Object.prototype.hasOwnProperty.call(metas, m[1])) {
        return {
          getAttribute: () => metas[m[1]],
          setAttribute: (_k, v) => { metas[m[1]] = v; }
        };
      }
      return null;
    },
    createElement: (tag) => new FakeElement(tag),
    head: { appendChild: () => {} }
  };

  class FakeCustomEvent {
    constructor(type, init = {}) {
      this.type = type;
      this.detail = init.detail;
    }
  }

  const sandbox = {
    console,
    URL,
    CustomEvent: FakeCustomEvent,
    fetch: fetchImpl,
    setTimeout,
    clearTimeout,
    document: documentObj,
    window: null
  };
  sandbox.window = sandbox;
  sandbox.window.location = locationObj;
  sandbox.window.Session = { clear: () => { sessionCleared = true; } };
  sandbox.window.dispatchEvent = (ev) => { events.push(ev); };

  loadScript('resources/js/core/api-client.js', sandbox);
  return {
    ApiClient: sandbox.window.ApiClient,
    getEvents: () => events,
    wasSessionCleared: () => sessionCleared,
    getHref: () => locationObj.href
  };
}

test('Critical #3: ApiClient under /bookingsystem/dashboard redirects deactivated Staff to admin.html?reason=revoked (not sic:requester-revoked)', async () => {
  const ctx = createApiClientSandbox({
    pathname: '/bookingsystem/dashboard',
    baseUrl: 'http://localhost/bookingsystem',
    fetchImpl: async () => ({
      ok: false,
      status: 403,
      headers: { get: () => 'application/json' },
      text: async () => JSON.stringify({ code: 'account-inactive', message: 'Deactivated' })
    })
  });

  await assert.rejects(() => ctx.ApiClient.get('/api/bookings'));
  assert.equal(ctx.wasSessionCleared(), true, 'Staff Session.clear() must be called on /bookingsystem/dashboard');
  assert.equal(ctx.getHref(), 'http://localhost/bookingsystem/admin.html?reason=revoked');
  assert.equal(ctx.getEvents().filter(e => e.type === 'sic:requester-revoked').length, 0);
});

test('Critical #3b: ApiClient under /bookingsystem/portal fires sic:requester-revoked and never redirects to admin.html', async () => {
  const ctx = createApiClientSandbox({
    pathname: '/bookingsystem/portal',
    baseUrl: 'http://localhost/bookingsystem',
    fetchImpl: async () => ({
      ok: false,
      status: 403,
      headers: { get: () => 'application/json' },
      text: async () => JSON.stringify({ code: 'account-inactive', message: 'Deactivated' })
    })
  });

  await assert.rejects(() => ctx.ApiClient.get('/api/requester/bookings'));
  assert.equal(ctx.wasSessionCleared(), false);
  assert.equal(ctx.getHref(), 'http://localhost/bookingsystem/portal');
  assert.equal(ctx.getEvents().filter(e => e.type === 'sic:requester-revoked').length, 1);
});

test('Critical #2: Utils exposes formatDateRange (not formatDate)', () => {
  const sandbox = { window: null, document: { createElement: () => ({}) }, console };
  sandbox.window = sandbox;
  loadScript('resources/js/core/utils.js', sandbox);
  assert.equal(typeof sandbox.window.Utils.formatDate, 'undefined');
  assert.equal(typeof sandbox.window.Utils.formatDateRange, 'function');
  assert.match(sandbox.window.Utils.formatDateRange('2026-12-20', '2026-12-20'), /2026/);
});

test('Important #6 & #11a: navbar.js skips duplicate me() on /portal & /booking and reflects updated firstName safely via textContent', async () => {
  function runNavbarScenario({ hasAuthGate, meResult }) {
    let meCalls = 0;
    const navBtn = new FakeElement('a', 'navPortalBtn');
    const authGateEl = hasAuthGate ? new FakeElement('div', hasAuthGate) : null;
    const elements = { navPortalBtn: navBtn };
    if (authGateEl) elements[hasAuthGate] = authGateEl;
    const winListeners = {};

    const sandbox = {
      console,
      document: {
        readyState: 'complete',
        getElementById: (id) => elements[id] || null,
        addEventListener: () => {}
      },
      window: null
    };
    sandbox.window = sandbox;
    sandbox.window.addEventListener = (type, fn) => {
      (winListeners[type] ||= []).push(fn);
    };
    sandbox.window.RequesterAuthModel = {
      me: async () => {
        meCalls++;
        return meResult;
      }
    };

    loadScript('resources/js/core/navbar.js', sandbox);
    return {
      navBtn,
      getMeCalls: () => meCalls,
      emit: (type, detail) => (winListeners[type] || []).forEach(fn => fn({ detail }))
    };
  }

  // On /portal (has #portalAuthGate): must NOT call RequesterAuthModel.me() directly
  const portalCtx = runNavbarScenario({ hasAuthGate: 'portalAuthGate', meResult: { user: null } });
  await new Promise(r => setTimeout(r, 10));
  assert.equal(portalCtx.getMeCalls(), 0, 'navbar.js must not duplicate /api/requester/me on /portal');

  // On /booking (has #requesterAuthGate): must NOT call RequesterAuthModel.me() directly
  const bookingCtx = runNavbarScenario({ hasAuthGate: 'requesterAuthGate', meResult: { user: null } });
  await new Promise(r => setTimeout(r, 10));
  assert.equal(bookingCtx.getMeCalls(), 0, 'navbar.js must not duplicate /api/requester/me on /booking');

  // On / (public landing): calls me() once, shows first name, updates on profile edit via textContent, resets on revocation
  const homeCtx = runNavbarScenario({
    hasAuthGate: null,
    meResult: { user: { uid: '5', firstName: 'Juan', fullName: 'Juan Dela Cruz', email: 'juan@sic.edu.ph' } }
  });
  await new Promise(r => setTimeout(r, 10));
  assert.equal(homeCtx.getMeCalls(), 1);
  assert.equal(homeCtx.navBtn.classList.contains('is-authenticated'), true);
  assert.match(homeCtx.navBtn.textContent, /My Portal/);
  assert.match(homeCtx.navBtn.textContent, /Juan/);

  homeCtx.emit('sic:requester-auth-changed', {
    user: { uid: '5', firstName: '<img src=x>', fullName: 'Updated Name', email: 'juan@sic.edu.ph' }
  });
  assert.match(homeCtx.navBtn.textContent, /<img/);

  homeCtx.emit('sic:requester-revoked', {});
  assert.equal(homeCtx.navBtn.classList.contains('is-authenticated'), false);
  assert.equal(homeCtx.navBtn.textContent, 'Login');
});

test('Important #7a/b: AddressService offline manual mode rejects cleared #extAddress and clears snapshot on sign-out/reset', async () => {
  function setupAddressService({ fetchImpl }) {
    const els = {
      extRegion: new FakeElement('select', 'extRegion'),
      extProvince: new FakeElement('select', 'extProvince'),
      extProvinceGroup: new FakeElement('div', 'extProvinceGroup'),
      extCity: new FakeElement('select', 'extCity'),
      extBarangay: new FakeElement('select', 'extBarangay'),
      extBarangayText: new FakeElement('input', 'extBarangayText'),
      extStreet: new FakeElement('input', 'extStreet'),
      extAddressManualGroup: new FakeElement('div', 'extAddressManualGroup'),
      extAddress: new FakeElement('input', 'extAddress')
    };
    els.extBarangayText.style.display = 'none';
    els.extAddressManualGroup.style.display = 'none';
    const grid = new FakeElement('div');
    const form = new FakeElement('form', 'externalBookingForm');

    const sandbox = {
      console,
      fetch: fetchImpl,
      AbortController,
      setTimeout,
      clearTimeout,
      sessionStorage: { getItem: () => null, setItem: () => {} },
      Logger: { warn: () => {}, info: () => {}, error: () => {} },
      document: {
        getElementById: (id) => els[id] || null,
        querySelector: (sel) => sel === '#extAddressBlock .address-grid' ? grid : null,
        createElement: (tag) => new FakeElement(tag)
      },
      window: null
    };
    sandbox.window = sandbox;
    loadScript('resources/js/services/address-service.js', sandbox);
    sandbox.window.AddressService.init(form);
    return { AddressService: sandbox.window.AddressService, els, form };
  }

  // Offline scenario: PSGC fetch rejects
  const offline = setupAddressService({ fetchImpl: async () => { throw new Error('offline'); } });
  await new Promise(r => setTimeout(r, 15));

  // Saved address pre-populated and valid offline
  offline.AddressService.applySavedAddress(null, '123 Fortich St., Malaybalay', 'Malaybalay');
  assert.equal(offline.AddressService.hasSavedAddress(), true);
  assert.equal(offline.els.extAddress.value, '123 Fortich St., Malaybalay');
  let res = offline.AddressService.collect(() => {});
  assert.equal(res.valid, true);
  assert.equal(res.address, '123 Fortich St., Malaybalay');

  // Clearing #extAddress in manual mode must FAIL validation (NOT submit stale snapshot)
  offline.els.extAddress.value = '';
  offline.els.extAddress.dispatchEvent({ type: 'input' });
  const errors = [];
  res = offline.AddressService.collect((id) => errors.push(id));
  assert.equal(res.valid, false, 'Clearing #extAddress in manual mode must fail validation');
  assert.deepEqual(errors, ['extAddressError']);

  // Sign-out clearing via applySavedAddress(null, '') clears snapshot & inputs
  offline.AddressService.applySavedAddress(null, 'Old User Addr', 'Old');
  offline.AddressService.applySavedAddress(null, '', '');
  assert.equal(offline.AddressService.hasSavedAddress(), false);
  assert.equal(offline.els.extAddress.value, '');

  // User without saved address typing offline then clicking form.reset() must NOT retain snapshot
  offline.els.extAddress.value = 'Temp typed addr';
  offline.els.extAddress.dispatchEvent({ type: 'input' });
  offline.els.extAddress.value = '';
  offline.form.reset();
  await new Promise(r => setTimeout(r, 10));
  assert.equal(offline.AddressService.hasSavedAddress(), false);
});

test('Important #7c: AddressService restores PSGC dropdowns online so editing #extStreet preserves all 4 PSGC selections', async () => {
  const els = {
    extRegion: new FakeElement('select', 'extRegion'),
    extProvince: new FakeElement('select', 'extProvince'),
    extProvinceGroup: new FakeElement('div', 'extProvinceGroup'),
    extCity: new FakeElement('select', 'extCity'),
    extBarangay: new FakeElement('select', 'extBarangay'),
    extBarangayText: new FakeElement('input', 'extBarangayText'),
    extStreet: new FakeElement('input', 'extStreet'),
    extAddressManualGroup: new FakeElement('div', 'extAddressManualGroup'),
    extAddress: new FakeElement('input', 'extAddress')
  };
  els.extBarangayText.style.display = 'none';
  els.extAddressManualGroup.style.display = 'none';
  const grid = new FakeElement('div');
  const form = new FakeElement('form', 'externalBookingForm');

  const psgcResponses = {
    '/regions/': [{ code: '100000000', name: 'Northern Mindanao', regionName: 'Region X' }],
    '/regions/100000000/provinces/': [{ code: '101300000', name: 'Bukidnon' }],
    '/regions/100000000/cities-municipalities/': [{ code: '101312000', name: 'City of Malaybalay', provinceCode: '101300000' }],
    '/cities-municipalities/101312000/barangays/': [{ code: '101312001', name: 'Barangay 1' }]
  };

  const sandbox = {
    console,
    fetch: async (url) => {
      const key = url.replace('https://psgc.gitlab.io/api', '');
      return { ok: true, status: 200, json: async () => psgcResponses[key] || [] };
    },
    AbortController,
    setTimeout,
    clearTimeout,
    sessionStorage: { getItem: () => null, setItem: () => {} },
    Logger: { warn: () => {}, info: () => {}, error: () => {} },
    document: {
      getElementById: (id) => els[id] || null,
      querySelector: (sel) => sel === '#extAddressBlock .address-grid' ? grid : null,
      createElement: (tag) => new FakeElement(tag)
    },
    window: null
  };
  sandbox.window = sandbox;
  loadScript('resources/js/services/address-service.js', sandbox);
  sandbox.window.AddressService.init(form);

  sandbox.window.AddressService.applySavedAddress(
    {
      street: '123 Fortich St.',
      barangay: 'Barangay 1',
      city: 'City of Malaybalay',
      province: 'Bukidnon',
      region: 'Northern Mindanao'
    },
    '123 Fortich St., Brgy. Barangay 1, City of Malaybalay, Bukidnon, Northern Mindanao',
    'Brgy. Barangay 1, City of Malaybalay, Bukidnon'
  );

  await new Promise(r => setTimeout(r, 30));

  assert.equal(els.extRegion.value, '100000000', 'Region dropdown should restore asynchronously');
  assert.equal(els.extProvince.value, '101300000', 'Province dropdown should restore asynchronously');
  assert.equal(els.extCity.value, '101312000', 'City dropdown should restore asynchronously');
  assert.equal(els.extBarangay.value, '101312001', 'Barangay dropdown should restore asynchronously');
  assert.equal(els.extStreet.value, '123 Fortich St.');

  // User edits ONLY street and submits -> should keep all 4 restored PSGC values!
  els.extStreet.value = '456 Rizal Ave.';
  els.extStreet.dispatchEvent({ type: 'input' });
  const collected = sandbox.window.AddressService.collect(() => {});
  assert.equal(collected.valid, true);
  assert.match(collected.address, /^456 Rizal Ave\..*Barangay 1.*City of Malaybalay.*Bukidnon.*Northern Mindanao$/);

  // User later edits plain-text address in Portal Profile & Security (addressDetails becomes null)
  // Stale PSGC dropdowns MUST clear so collect() submits the new saved address instead of stale PSGC!
  sandbox.window.AddressService.applySavedAddress(
    null,
    '789 Sayre Highway, Casisang, Malaybalay City',
    '789 Sayre Highway, Casisang, Malaybalay City'
  );
  assert.equal(els.extRegion.value, '', 'Stale PSGC region must clear when saved profile has plain-text address');
  const updatedCollected = sandbox.window.AddressService.collect(() => {});
  assert.equal(updatedCollected.valid, true);
  assert.equal(updatedCollected.address, '789 Sayre Highway, Casisang, Malaybalay City');
});

test('Email Verification: RequesterAuthModel.register returns verification metadata and resendVerification posts email', async () => {
  const calls = [];
  const sandbox = {
    console,
    Logger: { warn: () => {}, error: () => {}, info: () => {} },
    ApiClient: {
      post: async (p, body, opts) => {
        calls.push({ p, body, opts });
        if (p === '/api/requester/register') {
          return {
            requiresVerification: true,
            emailSent: true,
            message: 'Check your inbox',
            user: { uid: '9', email: body.email, emailVerified: false }
          };
        }
        if (p === '/api/requester/resend-verification') {
          return { ok: true, message: 'Verification link sent.' };
        }
        return {};
      },
      setCsrfToken: () => {},
      invalidate: () => {}
    },
    window: null
  };
  sandbox.window = sandbox;
  loadScript('resources/js/models/requester-auth-model.js', sandbox);

  const regRes = await sandbox.window.RequesterAuthModel.register({ email: 'new@sic.edu.ph' });
  assert.equal(regRes.requiresVerification, true);
  assert.equal(regRes.emailSent, true);
  assert.equal(regRes.user.email, 'new@sic.edu.ph');

  const resendRes = await sandbox.window.RequesterAuthModel.resendVerification(' NEW@SIC.EDU.PH ');
  assert.equal(resendRes.ok, true);
  assert.equal(calls[1].p, '/api/requester/resend-verification');
  assert.equal(calls[1].body.email, 'new@sic.edu.ph');
});
