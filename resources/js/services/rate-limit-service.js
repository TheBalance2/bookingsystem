/* ============================================================
   Booking Rate Limit Service — San Isidro College Reservation System
   Service Layer (js/services/rate-limit-service.js)
   Enforces rate limiting on reservation submissions (NFR-02):
     • Max 3 submissions per 5 minutes per email address
     • Max 5 submissions per 5 minutes per browser / IP
   Uses Hostinger's server-side api/rate-limit.php backed by a
   localStorage mirror so limits work reliably on both live
   Hostinger and local XAMPP environments.
   ============================================================ */

(function () {
  'use strict';

  const LAYER           = 'RateLimitService';
  const STORAGE_KEY     = 'sic_booking_rl_v1';
  const WINDOW_MS       = 5 * 60 * 1000; // 5 minutes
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

  function getServerEndpoint() {
    if (typeof window !== 'undefined' && window.location) {
      const host = String(window.location.hostname || '').toLowerCase();
      if (host === 'sicreservations.com' || host === 'www.sicreservations.com' || host.endsWith('.hostingersite.com') || host === 'localhost' || host === '127.0.0.1') {
        return 'api/rate-limit.php';
      }
    }
    const base = (typeof window !== 'undefined' && window.APP_PUBLIC_BASE_URL) || 'https://sicreservations.com/';
    return (base.endsWith('/') ? base : base + '/') + 'api/rate-limit.php';
  }

  async function checkAndConsume(email) {
    const cleanEmail = String(email || '').trim().toLowerCase();
    const now = Date.now();

    // 1. Check local browser limit immediately
    const localCheck = evaluateLocalLimit(cleanEmail, now);
    if (!localCheck.allowed) {
      return localCheck;
    }

    // 2. Check & consume against server-side PHP rate limiter (blocks Incognito / cleared storage / scripted spam)
    if (typeof fetch === 'function') {
      try {
        const res = await fetch(getServerEndpoint(), {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ email: cleanEmail })
        });
        const data = await res.json().catch(() => null);
        if (res.status === 429 || (data && data.blocked)) {
          const retrySec = (data && Number(data.retryAfterSeconds)) || 60;
          return {
            allowed: false,
            reason: (data && data.reason) || 'server',
            retryAfterSeconds: retrySec,
            message: (data && data.message) || `Too many reservation requests. Please wait ${formatWaitTime(retrySec)} before trying again.`
          };
        }
        if (res.ok && data && data.ok) {
          recordLocalSubmission(cleanEmail, now);
          return { allowed: true, emailToken: String(data.emailToken || '') };
        }
      } catch (err) {
        Logger.warn(LAYER, 'Server rate-limit endpoint unreachable; enforcing local browser rate limit:', err);
      }
    }

    // Fallback: record in localStorage when server PHP endpoint is unavailable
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
