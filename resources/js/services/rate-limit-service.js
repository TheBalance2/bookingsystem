/* ============================================================
   Booking Rate Limit Service — San Isidro College Reservation System
   Service Layer (resources/js/services/rate-limit-service.js)
   Enforces rate limiting on reservation submissions (NFR-02):
     • Max 3 submissions per 5 minutes per email address
     • Max 5 submissions per 5 minutes per browser / IP
   Uses Laravel's CSRF-protected /api/rate-limit endpoint backed
   by a localStorage mirror for instant local checks.
   ============================================================ */

(function () {
  'use strict';

  const LAYER           = 'RateLimitService';
  const STORAGE_KEY     = 'sic_booking_rl_v1';
  const WINDOW_MS       = 5 * 60 * 1000;
  const MAX_PER_EMAIL   = 3;
  const MAX_PER_BROWSER = 5;

  function formatWaitTime(seconds) {
    const sec = Math.max(1, Math.ceil(Number(seconds) || 1));
    const mins = Math.floor(sec / 60);
    const rem  = sec % 60;
    if (mins > 0) {
      return rem > 0 ? `${mins}m ${rem}s` : `${mins}m`;
    }
    return `${rem}s`;
  }

  function loadLocalState() {
    try {
      const raw = localStorage.getItem(STORAGE_KEY);
      if (!raw) return { all: [], byEmail: {} };
      const parsed = JSON.parse(raw);
      return {
        all: Array.isArray(parsed && parsed.all) ? parsed.all : [],
        byEmail: (parsed && typeof parsed.byEmail === 'object' && parsed.byEmail) ? parsed.byEmail : {}
      };
    } catch (_) {
      return { all: [], byEmail: {} };
    }
  }

  function pruneAndSave(state, now) {
    const cleanedAll = (state.all || []).filter(ts => typeof ts === 'number' && (now - ts) < WINDOW_MS);
    const cleanedByEmail = {};
    Object.keys(state.byEmail || {}).forEach(k => {
      const list = (state.byEmail[k] || []).filter(ts => typeof ts === 'number' && (now - ts) < WINDOW_MS);
      if (list.length > 0) cleanedByEmail[k] = list;
    });
    const next = { all: cleanedAll, byEmail: cleanedByEmail };
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(next));
    } catch (_) {}
    return next;
  }

  function evaluateLocalLimit(cleanEmail, now) {
    const state = pruneAndSave(loadLocalState(), now);
    const emailHits = state.byEmail[cleanEmail] || [];
    if (emailHits.length >= MAX_PER_EMAIL) {
      const oldest = Math.min(...emailHits);
      const retrySec = Math.max(1, Math.ceil((WINDOW_MS - (now - oldest)) / 1000));
      return {
        allowed: false,
        reason: 'email',
        retryAfterSeconds: retrySec,
        message: `Too many reservation requests for this email address. You can submit at most ${MAX_PER_EMAIL} requests every 5 minutes. Please wait ${formatWaitTime(retrySec)} before trying again.`
      };
    }

    if (state.all.length >= MAX_PER_BROWSER) {
      const oldest = Math.min(...state.all);
      const retrySec = Math.max(1, Math.ceil((WINDOW_MS - (now - oldest)) / 1000));
      return {
        allowed: false,
        reason: 'browser',
        retryAfterSeconds: retrySec,
        message: `Too many reservation requests submitted in a short period. You can submit at most ${MAX_PER_BROWSER} requests every 5 minutes. Please wait ${formatWaitTime(retrySec)} before trying again.`
      };
    }

    return { allowed: true, state };
  }

  function recordLocalSubmission(cleanEmail, now) {
    const state = pruneAndSave(loadLocalState(), now);
    state.all.push(now);
    if (!Array.isArray(state.byEmail[cleanEmail])) {
      state.byEmail[cleanEmail] = [];
    }
    state.byEmail[cleanEmail].push(now);
    pruneAndSave(state, now);
  }

  async function checkAndConsume(email) {
    const cleanEmail = String(email || '').trim().toLowerCase();
    const now = Date.now();

    const localCheck = evaluateLocalLimit(cleanEmail, now);
    if (!localCheck.allowed) {
      return localCheck;
    }

    if (window.ApiClient) {
      try {
        const data = await ApiClient.post('/api/rate-limit', { email: cleanEmail }, { skipStaffRedirect: true });
        if (data && data.blocked) {
          const retrySec = Number(data.retryAfterSeconds) || 60;
          return {
            allowed: false,
            reason: data.reason || 'server',
            retryAfterSeconds: retrySec,
            message: data.message || `Too many reservation requests. Please wait ${formatWaitTime(retrySec)} before trying again.`
          };
        }
        if (data && data.ok) {
          recordLocalSubmission(cleanEmail, now);
          return { allowed: true, emailToken: String(data.emailToken || '') };
        }
      } catch (err) {
        if (err && (err.status === 401 || err.code === 'account-inactive' || err.code === 'requester-role-required')) {
          throw err;
        }
        if (err && (err.status === 429 || (err.data && err.data.blocked))) {
          const data = err.data || {};
          const retrySec = Number(data.retryAfterSeconds) || 60;
          return {
            allowed: false,
            reason: data.reason || 'server',
            retryAfterSeconds: retrySec,
            message: data.message || err.message || `Too many reservation requests. Please wait ${formatWaitTime(retrySec)} before trying again.`
          };
        }
        Logger.warn(LAYER, 'Server rate-limit endpoint unreachable; enforcing local browser rate limit:', err);
      }
    }

    recordLocalSubmission(cleanEmail, now);
    return { allowed: true };
  }

  window.RateLimitService = {
    MAX_PER_EMAIL,
    MAX_PER_BROWSER,
    WINDOW_MS,
    formatWaitTime,
    checkAndConsume
  };
})();
