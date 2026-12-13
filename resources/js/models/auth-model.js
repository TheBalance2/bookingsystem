/* ============================================================
   Authentication Model — San Isidro College Reservation System
   Model Layer (resources/js/models/auth-model.js)
   Handles staff session authentication against Laravel endpoints.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'AuthModel';

  const AuthModel = {
    onChange(callback, intervalMs = 15000) {
      let initialized = false;
      let lastKey = '';

      return ApiClient.poll(
        'staff-auth',
        async () => {
          const res = await ApiClient.get('/api/auth/me', { skipStaffRedirect: true });
          return {
            user: res && res.user ? res.user : null,
            revoked: Boolean(res && res.revoked)
          };
        },
        (state) => {
          const user = state && state.user ? state.user : null;
          const revoked = Boolean(state && state.revoked);

          if (revoked && typeof window !== 'undefined' && window.location) {
            const pathname = String(window.location.pathname || '').toLowerCase();
            if (pathname.includes('dashboard')) {
              if (window.Session && typeof window.Session.clear === 'function') {
                window.Session.clear();
              }
              window.location.href = ApiClient.url('admin.html?reason=revoked');
              return;
            }
          }

          const key = user
            ? `${user.uid}|${user.status}|${user.role}|${user.email}`
            : (revoked ? 'null|revoked' : 'null');

          if (!initialized || key !== lastKey) {
            initialized = true;
            lastKey = key;
            if (typeof callback === 'function') {
              callback(user, { revoked });
            }
          }
        },
        (err) => {
          Logger.warn(LAYER, 'Staff auth listener warning:', err);
          if (!initialized) {
            initialized = true;
            lastKey = 'null';
            if (typeof callback === 'function') {
              callback(null, { revoked: false });
            }
          }
        },
        intervalMs
      );
    },

    async login(email, password) {
      try {
        const res = await ApiClient.post('/api/auth/login', {
          email: String(email || '').trim().toLowerCase(),
          password: String(password || '')
        }, { skipStaffRedirect: true });
        if (res && res.csrfToken) ApiClient.setCsrfToken(res.csrfToken);
        ApiClient.invalidate('staff-auth');
        return { user: res && res.user ? res.user : null };
      } catch (err) {
        Logger.error(LAYER, 'Login failed:', err);
        throw err;
      }
    },

    async logout() {
      try {
        await ApiClient.post('/api/auth/logout', {}, { skipStaffRedirect: true });
      } catch (err) {
        Logger.error(LAYER, 'Logout failed:', err);
        throw err;
      } finally {
        await ApiClient.refreshCsrfToken().catch(() => {});
        ApiClient.invalidate(['staff-auth', 'staff-profile']);
      }
    },

    async reauthenticate(password) {
      const cleanPass = String(password || '');
      if (!cleanPass) {
        throw new Error('Password is required.');
      }
      await ApiClient.post('/api/auth/reauthenticate', { password: cleanPass });
      return true;
    }
  };

  window.AuthModel = AuthModel;
})();
