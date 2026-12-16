/* ============================================================
   API Client & Polling Hub — San Isidro College Reservation System
   Core Layer (resources/js/core/api-client.js)
   Provides CSRF-protected fetch() transport with automatic 419
   token refresh, context-aware 403 deactivation handling, and a
   shared poll/invalidate registry for live view synchronization.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'ApiClient';

  function resolveBaseUrl() {
    const meta = typeof document !== 'undefined'
      ? document.querySelector('meta[name="app-base-url"]')
      : null;
    let raw = meta ? String(meta.getAttribute('content') || '').trim() : '';
    if (!raw && typeof window !== 'undefined' && window.location && window.location.origin) {
      raw = window.location.origin;
    }
    return raw ? raw.replace(/\/+$/, '') : '';
  }

  const BASE_URL = resolveBaseUrl();
  if (typeof window !== 'undefined') {
    window.APP_PUBLIC_BASE_URL = BASE_URL ? `${BASE_URL}/` : '/';
    if (!window.SIC_BOOKING_POLICY || typeof window.SIC_BOOKING_POLICY !== 'object') {
      window.SIC_BOOKING_POLICY = {
        enforceWorkingHours: true,
        enforceAdvanceNotice: true,
        allowBackdateBooking: false
      };
    }
  }

  function url(path) {
    const p = String(path || '').trim();
    if (!p) return BASE_URL || '/';
    if (/^https?:\/\//i.test(p)) return p;
    const clean = p.replace(/^\/+/, '');
    return BASE_URL ? `${BASE_URL}/${clean}` : `/${clean}`;
  }

  function getCsrfToken() {
    if (typeof document === 'undefined') return '';
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? String(meta.getAttribute('content') || '').trim() : '';
  }

  function setCsrfToken(token) {
    if (typeof document === 'undefined' || !token) return;
    let meta = document.querySelector('meta[name="csrf-token"]');
    if (!meta) {
      meta = document.createElement('meta');
      meta.setAttribute('name', 'csrf-token');
      if (document.head) document.head.appendChild(meta);
    }
    meta.setAttribute('content', String(token).trim());
  }

  let csrfRefreshPromise = null;

  async function refreshCsrfToken() {
    if (csrfRefreshPromise) return csrfRefreshPromise;
    csrfRefreshPromise = (async () => {
      const res = await fetch(url('/api/csrf-token'), {
        method: 'GET',
        headers: {
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest'
        },
        credentials: 'same-origin',
        cache: 'no-store'
      });
      if (!res.ok) {
        throw new Error(`CSRF refresh failed (HTTP ${res.status}).`);
      }
      const data = await res.json().catch(() => ({}));
      if (data && data.csrfToken) {
        setCsrfToken(data.csrfToken);
        return data.csrfToken;
      }
      return getCsrfToken();
    })().finally(() => {
      csrfRefreshPromise = null;
    });
    return csrfRefreshPromise;
  }

  function extractErrorMessage(status, data) {
    if (data && typeof data === 'object') {
      if (data.errors && typeof data.errors === 'object') {
        const keys = Object.keys(data.errors);
        if (keys.length > 0) {
          const first = data.errors[keys[0]];
          const firstMsg = Array.isArray(first) ? first[0] : first;
          if (firstMsg && (!data.message || data.message === 'The given data was invalid.')) {
            return String(firstMsg);
          }
        }
      }
      if (data.message) return String(data.message);
    }
    if (status === 401) return 'Authentication required.';
    if (status === 403) return 'You do not have permission to perform this action.';
    if (status === 404) return 'Requested record was not found.';
    if (status === 409) return 'A scheduling conflict was detected.';
    if (status === 419) return 'Session security token expired. Please try again.';
    if (status === 422) return 'Please check the submitted fields and try again.';
    if (status === 429) return 'Too many attempts. Please wait a moment and try again.';
    return `Request failed (HTTP ${status}).`;
  }

  async function request(method, path, body = null, options = {}) {
    const upperMethod = String(method || 'GET').toUpperCase();
    const isWrite = upperMethod !== 'GET' && upperMethod !== 'HEAD';
    const headers = {
      'Accept': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      ...(options.headers || {})
    };

    if (isWrite) {
      const token = getCsrfToken();
      if (token) headers['X-CSRF-TOKEN'] = token;
      if (body !== null && body !== undefined && !(body instanceof FormData)) {
        headers['Content-Type'] = 'application/json';
      }
    }

    const fetchOpts = {
      method: upperMethod,
      headers,
      credentials: 'same-origin',
      cache: options.cache || 'no-store'
    };

    if (isWrite && body !== null && body !== undefined) {
      fetchOpts.body = body instanceof FormData ? body : JSON.stringify(body);
    }

    const res = await fetch(url(path), fetchOpts);

    // Handle HTTP 419 CSRF token mismatch cleanly (e.g. concurrent tab sign-in/out)
    if (res.status === 419 && isWrite && !options._retriedCsrf) {
      try {
        await refreshCsrfToken();
        return await request(upperMethod, path, body, { ...options, _retriedCsrf: true });
      } catch (refreshErr) {
        if (window.Logger) Logger.warn(LAYER, 'CSRF retry failed:', refreshErr);
      }
    }

    const rawText = await res.text().catch(() => '');
    let data = {};
    if (rawText) {
      try {
        data = JSON.parse(rawText);
      } catch (_) {
        data = { message: rawText };
      }
    }

    if (!res.ok) {
      const code = (data && data.code)
        ? String(data.code)
        : (res.status === 422
            ? 'validation-error'
            : res.status === 401
              ? 'unauthenticated'
              : res.status === 403
                ? 'forbidden'
                : res.status === 409
                  ? 'conflict'
                  : res.status === 429
                    ? 'auth/too-many-requests'
                    : `http-${res.status}`);

      const err = new Error(extractErrorMessage(res.status, data));
      err.status = res.status;
      err.code = code;
      err.errors = (data && data.errors) ? data.errors : null;
      err.data = data;

      const currentPathname = (typeof window !== 'undefined' && window.location)
        ? String(window.location.pathname || '').toLowerCase()
        : '';
      const basePath = (() => {
        try {
          if (!BASE_URL || typeof window === 'undefined' || !window.location) return '';
          return new URL(BASE_URL, window.location.origin).pathname.replace(/\/+$/, '').toLowerCase();
        } catch (_) {
          return '';
        }
      })();
      const relPath = (basePath && (currentPathname === basePath || currentPathname.startsWith(`${basePath}/`)))
        ? (currentPathname.slice(basePath.length) || '/')
        : (currentPathname || '/');

      const isRequesterPage = /^\/(portal|booking)(\.html)?(\/|$)/.test(relPath);
      const isStaffPage = /^\/(dashboard|admin)(\.html)?(\/|$)/.test(relPath);
      const isAdminLoginPage = /^\/admin(\.html)?(\/|$)/.test(relPath);
      const isRequesterScope =
        Boolean(options.skipStaffRedirect) ||
        isRequesterPage ||
        String(path || '').includes('/api/requester') ||
        String(path || '').includes('/api/public');

      if (res.status === 403 && code === 'account-inactive') {
        if (typeof options.onRevoked === 'function') {
          try { options.onRevoked(err); } catch (_) {}
        } else if (isRequesterScope) {
          try {
            if (typeof window !== 'undefined' && typeof window.dispatchEvent === 'function' && typeof CustomEvent !== 'undefined') {
              window.dispatchEvent(new CustomEvent('sic:requester-revoked', { detail: err }));
            }
          } catch (_) {}
        } else if (typeof window !== 'undefined' && window.location && isStaffPage && !isRequesterPage) {
          if (window.Session && typeof window.Session.clear === 'function') {
            window.Session.clear();
          }
          if (!isAdminLoginPage) {
            window.location.href = url('admin.html?reason=revoked');
          }
        }
      }

      throw err;
    }

    return data;
  }

  const pollRegistry = new Map(); // channel -> Set<() => Promise<void>>

  function poll(channel, fetcher, onUpdate, onError, intervalMs = 30000) {
    let stopped = false;
    let inFlight = false;
    let timer = null;

    const run = async () => {
      if (stopped || inFlight) return;
      inFlight = true;
      try {
        const result = await fetcher();
        if (!stopped && typeof onUpdate === 'function') {
          onUpdate(result);
        }
      } catch (err) {
        if (!stopped && typeof onError === 'function') {
          onError(err);
        }
      } finally {
        inFlight = false;
      }
    };

    if (channel) {
      if (!pollRegistry.has(channel)) {
        pollRegistry.set(channel, new Set());
      }
      pollRegistry.get(channel).add(run);
    }

    run();
    const safeInterval = Number(intervalMs) > 0 ? Number(intervalMs) : 30000;
    timer = setInterval(run, safeInterval);

    return () => {
      stopped = true;
      if (timer) {
        clearInterval(timer);
        timer = null;
      }
      if (channel && pollRegistry.has(channel)) {
        const set = pollRegistry.get(channel);
        set.delete(run);
        if (set.size === 0) pollRegistry.delete(channel);
      }
    };
  }

  function invalidate(channels) {
    const list = Array.isArray(channels) ? channels : [channels];
    list.forEach(ch => {
      const set = pollRegistry.get(ch);
      if (!set) return;
      set.forEach(fn => {
        try { fn(); } catch (_) {}
      });
    });
  }

  const ApiClient = {
    BASE_URL,
    url,
    getCsrfToken,
    setCsrfToken,
    refreshCsrfToken,
    request,
    get:   (path, opts)       => request('GET', path, null, opts),
    post:  (path, body, opts) => request('POST', path, body, opts),
    put:   (path, body, opts) => request('PUT', path, body, opts),
    patch: (path, body, opts) => request('PATCH', path, body, opts),
    del:   (path, body, opts) => request('DELETE', path, body, opts),
    poll,
    invalidate
  };

  window.ApiClient = ApiClient;
})();
