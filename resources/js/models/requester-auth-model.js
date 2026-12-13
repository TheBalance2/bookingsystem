/* ============================================================
   Requester Authentication Model — San Isidro College Reservation System
   Model Layer (resources/js/models/requester-auth-model.js)
   Handles public requester registration, sign-in, sign-out,
   profile updates, session polling, and My Bookings queries.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'RequesterAuthModel';

  const RequesterAuthModel = {
    async me() {
      try {
        const res = await ApiClient.get('/api/requester/me', { skipStaffRedirect: true });
        return {
          user: res && res.user ? res.user : null,
          revoked: Boolean(res && res.revoked)
        };
      } catch (err) {
        if (err && (err.status === 401 || err.code === 'unauthenticated')) {
          return { user: null, revoked: false };
        }
        Logger.warn(LAYER, 'Requester session check failed:', err);
        throw err;
      }
    },

    async register(payload) {
      try {
        const res = await ApiClient.post('/api/requester/register', payload, { skipStaffRedirect: true });
        if (res && res.csrfToken) ApiClient.setCsrfToken(res.csrfToken);
        ApiClient.invalidate(['requester-session', 'requester-bookings', 'users-requesters']);
        return {
          user: res && res.user ? res.user : null,
          requiresVerification: Boolean(res && res.requiresVerification),
          emailSent: res && typeof res.emailSent === 'boolean' ? res.emailSent : true,
          message: (res && res.message) ? String(res.message) : ''
        };
      } catch (err) {
        Logger.error(LAYER, 'Requester registration failed:', err);
        throw err;
      }
    },

    async resendVerification(email) {
      try {
        const res = await ApiClient.post('/api/requester/resend-verification', {
          email: String(email || '').trim().toLowerCase()
        }, { skipStaffRedirect: true });
        return {
          ok: Boolean(res && res.ok),
          message: (res && res.message) ? String(res.message) : 'Verification email sent.'
        };
      } catch (err) {
        Logger.error(LAYER, 'Resend verification failed:', err);
        throw err;
      }
    },

    async login(email, password) {
      try {
        const res = await ApiClient.post('/api/requester/login', {
          email: String(email || '').trim().toLowerCase(),
          password: String(password || '')
        }, { skipStaffRedirect: true });
        if (res && res.csrfToken) ApiClient.setCsrfToken(res.csrfToken);
        ApiClient.invalidate(['requester-session', 'requester-bookings']);
        return res && res.user ? res.user : null;
      } catch (err) {
        Logger.error(LAYER, 'Requester sign-in failed:', err);
        throw err;
      }
    },

    async logout() {
      try {
        await ApiClient.post('/api/requester/logout', {}, { skipStaffRedirect: true });
      } catch (err) {
        Logger.warn(LAYER, 'Requester sign-out error:', err);
      } finally {
        await ApiClient.refreshCsrfToken().catch(() => {});
        ApiClient.invalidate(['requester-session', 'requester-bookings']);
      }
    },

    async updateProfile(payload) {
      try {
        const res = await ApiClient.patch('/api/requester/profile', payload, { skipStaffRedirect: true });
        ApiClient.invalidate('requester-session');
        return res && res.user ? res.user : null;
      } catch (err) {
        Logger.error(LAYER, 'Requester profile update failed:', err);
        throw err;
      }
    },

    async getMyBookings() {
      try {
        const res = await ApiClient.get('/api/requester/bookings', { skipStaffRedirect: true });
        return Array.isArray(res && res.bookings) ? res.bookings : [];
      } catch (err) {
        Logger.error(LAYER, 'Could not fetch requester bookings:', err);
        throw err;
      }
    },

    listenSession(onChange, intervalMs = 15000) {
      let initialized = false;
      let lastKey = '';

      return ApiClient.poll(
        'requester-session',
        () => this.me(),
        (state) => {
          const user = state && state.user ? state.user : null;
          const revoked = Boolean(state && state.revoked);
          const key = user
            ? `${user.uid}|${user.status}|${user.requesterType || ''}|${user.fullName || ''}|${revoked ? 'rev' : 'ok'}`
            : (revoked ? 'null|revoked' : 'null');

          if (!initialized || key !== lastKey) {
            initialized = true;
            lastKey = key;
            if (typeof onChange === 'function') {
              onChange(user, { revoked });
            }
          }
        },
        (err) => {
          Logger.warn(LAYER, 'Requester session listener warning:', err);
        },
        intervalMs
      );
    }
  };

  window.RequesterAuthModel = RequesterAuthModel;
})();
