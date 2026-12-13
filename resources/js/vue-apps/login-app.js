/* ============================================================
   Digital Reservation System — San Isidro College
   Vue.js 3 App: Admin & Facility-In-Charge Login (admin.blade.php)
   ============================================================ */

(function () {
  const { createApp } = Vue;
  const log = window.Logger ? window.Logger.create('LoginApp') : console;

  function getReasonMessage(reason) {
    if (reason === 'unregistered') {
      return 'This account is not registered in the system. Please contact the Administrator.';
    }
    if (reason === 'inactive') {
      return 'Your account has been deactivated. Please contact the Administrator.';
    }
    if (reason === 'revoked') {
      return 'Your account access was revoked or deactivated by the Administrator.';
    }
    if (reason === 'idle') {
      return 'Your session expired after 30 minutes of inactivity. Please sign in again.';
    }
    return '';
  }

  function dashboardUrl() {
    return window.ApiClient ? ApiClient.url('dashboard.html') : 'dashboard.html';
  }

  const loginApp = createApp({
    data() {
      return {
        email: '',
        password: '',
        showPassword: false,
        loading: false,
        signingIn: false,
        errorMessage: ''
      };
    },

    mounted() {
      const params = new URLSearchParams(window.location.search);
      const reasonMsg = getReasonMessage(params.get('reason'));
      if (reasonMsg) {
        this.errorMessage = reasonMsg;
      }

      AuthModel.onChange(async (user, meta = {}) => {
        if (meta && meta.revoked && !this.errorMessage) {
          this.errorMessage = getReasonMessage('revoked');
          return;
        }
        if (!user || this.signingIn) return;
        try {
          const profile = await UserModel.getProfile(user.uid);
          if (!profile) {
            await AuthModel.logout();
            this.errorMessage = getReasonMessage('unregistered');
            return;
          }
          if (profile.status !== 'Active') {
            await AuthModel.logout();
            this.errorMessage = getReasonMessage('inactive');
            return;
          }
          window.location.href = dashboardUrl();
        } catch (err) {
          log.warn('Session profile check failed:', err);
        }
      });
    },

    methods: {
      async login() {
        const trimmedEmail = this.email.trim();
        if (!trimmedEmail || !this.password) {
          this.errorMessage = 'Please fill in all fields.';
          return;
        }

        this.loading = true;
        this.signingIn = true;
        this.errorMessage = '';

        try {
          const cred = await AuthModel.login(trimmedEmail, this.password);
          const profile = cred && cred.user ? cred.user : await UserModel.getProfile('me');
          const uid = profile && profile.uid ? profile.uid : '';

          if (!profile) {
            await AuthModel.logout();
            this.errorMessage = getReasonMessage('unregistered');
            this.loading = false;
            this.signingIn = false;
            return;
          }

          if (profile.status !== 'Active') {
            await AuthModel.logout();
            this.errorMessage = getReasonMessage('inactive');
            this.loading = false;
            this.signingIn = false;
            return;
          }

          if (window.Session) Session.set(profile);
          await UserModel.touchLastLogin(uid);

          if (window.ActivityLogModel) {
            await ActivityLogModel.log('AUTH_LOGIN', 'Auth', {
              actorOverride: profile,
              targetId:      uid,
              targetLabel:   profile.email,
              details:       { role: profile.role, fullName: profile.fullName }
            });
          }

          window.location.href = dashboardUrl();
        } catch (err) {
          log.warn('Admin login failed:', err && err.code ? err.code : err);
          let msg = 'Invalid email or password. Please try again.';
          if (err && err.code === 'auth/too-many-requests') {
            msg = 'Too many failed attempts. Please wait a few minutes and try again.';
          } else if (err && err.code === 'staff-role-required') {
            msg = err.message || 'Requester accounts must sign in through the Requester Portal.';
          } else if (err && err.code === 'account-inactive') {
            msg = getReasonMessage('inactive');
          }
          this.errorMessage = msg;
          this.loading = false;
          this.signingIn = false;
        }
      }
    }
  });

  loginApp.mount('#loginApp');
})();
