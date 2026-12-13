/* ============================================================
   User Model — San Isidro College Reservation System
   Model Layer (resources/js/models/user-model.js)
   Handles staff & requester profile queries and Admin user
   management (create, edit, status toggle, reset password, delete).
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'UserModel';

  function normalizeNameFields(data) {
    const rawFull = String(data.fullName || '').trim();
    const hasSplit = Boolean(
      (data.lastName !== undefined && String(data.lastName).trim() !== '') ||
      (data.firstName !== undefined && String(data.firstName).trim() !== '')
    );

    if (hasSplit) {
      const lastName  = String(data.lastName || '').trim();
      const firstName = String(data.firstName || '').trim();
      const rawMi     = String(data.middleInitial === undefined ? '' : data.middleInitial).trim().replace(/\.+$/, '');
      const middleInitial = (window.Utils && typeof Utils.orNA === 'function')
        ? Utils.orNA(rawMi)
        : (rawMi ? rawMi.toUpperCase() : 'N/A');
      const fullName = (window.Utils && typeof Utils.formatCombinedName === 'function')
        ? Utils.formatCombinedName(lastName, firstName, middleInitial)
        : (rawFull || `${lastName}, ${firstName}`.trim());
      return { lastName, firstName, middleInitial, fullName };
    }

    const parsed = (window.Utils && typeof Utils.parseFullNameParts === 'function')
      ? Utils.parseFullNameParts(rawFull)
      : { lastName: '', firstName: rawFull, middleInitial: 'N/A' };
    return {
      lastName:      parsed.lastName,
      firstName:     parsed.firstName,
      middleInitial: parsed.middleInitial || 'N/A',
      fullName:      rawFull
    };
  }

  function normalizeProfile(id, data) {
    if (!data) return null;
    const names = normalizeNameFields(data);
    const resolvedRole = data.role === 'admin'
      ? 'admin'
      : (data.role === 'requester' ? 'requester' : 'facility_incharge');

    const profile = {
      uid:           String(id || data.uid || ''),
      email:         String(data.email || '').trim(),
      lastName:      names.lastName,
      firstName:     names.firstName,
      middleInitial: names.middleInitial,
      fullName:      names.fullName,
      contactNumber: String(data.contactNumber || '').trim(),
      position:      String(data.position || '').trim(),
      role:          resolvedRole,
      status:        data.status === 'Inactive' ? 'Inactive' : 'Active',
      createdAt:     data.createdAt || null,
      createdBy:     data.createdBy || '',
      updatedAt:     data.updatedAt || null,
      lastLoginAt:   data.lastLoginAt || null
    };

    if (data.requesterProfile && typeof data.requesterProfile === 'object') {
      profile.requesterProfile = { ...data.requesterProfile };
    }
    if (data.requesterType !== undefined) {
      profile.requesterType = data.requesterType;
    }

    return profile;
  }

  function sortUsers(users) {
    return users.sort((a, b) => {
      if (a.role !== b.role) {
        if (a.role === 'admin') return -1;
        if (b.role === 'admin') return 1;
        if (a.role === 'facility_incharge') return -1;
        if (b.role === 'facility_incharge') return 1;
      }
      return (a.fullName || a.email).localeCompare(b.fullName || b.email);
    });
  }

  const UserModel = {
    async getProfile(uid) {
      if (!uid) return null;
      try {
        const res = await ApiClient.get('/api/auth/me');
        if (!res || !res.user) return null;
        return normalizeProfile(res.user.uid, res.user);
      } catch (err) {
        Logger.error(LAYER, 'Failed to get user profile:', err);
        throw err;
      }
    },

    listenProfile(uid, onUpdate, onError) {
      if (!uid) return () => {};
      return ApiClient.poll(
        'staff-profile',
        async () => {
          const res = await ApiClient.get('/api/auth/me', { skipStaffRedirect: true });
          return res && res.user && !res.revoked
            ? normalizeProfile(res.user.uid, res.user)
            : null;
        },
        (profile) => {
          if (typeof onUpdate === 'function') onUpdate(profile);
        },
        (err) => {
          Logger.warn(LAYER, 'Profile listener error:', err);
          if (typeof onError === 'function') onError(err);
        },
        15000
      );
    },

    listenAll(onUpdate, onError) {
      return ApiClient.poll(
        'users-staff',
        () => this.getAll(),
        (users) => {
          if (typeof onUpdate === 'function') onUpdate(users);
        },
        (err) => {
          Logger.error(LAYER, 'Users list listener error:', err);
          if (typeof onError === 'function') onError(err);
        },
        30000
      );
    },

    async getAll() {
      try {
        const res = await ApiClient.get('/api/users?role=staff');
        const list = Array.isArray(res && res.users) ? res.users : [];
        return sortUsers(list.map(u => normalizeProfile(u.uid || u.id, u)).filter(Boolean));
      } catch (err) {
        Logger.error(LAYER, 'Failed to fetch staff users:', err);
        throw err;
      }
    },

    listenRequesters(onUpdate, onError) {
      return ApiClient.poll(
        'users-requesters',
        () => this.getRequesters(),
        (requesters) => {
          if (typeof onUpdate === 'function') onUpdate(requesters);
        },
        (err) => {
          Logger.error(LAYER, 'Requester accounts listener error:', err);
          if (typeof onError === 'function') onError(err);
        },
        30000
      );
    },

    async getRequesters() {
      try {
        const res = await ApiClient.get('/api/users?role=requester');
        const list = Array.isArray(res && res.users) ? res.users : [];
        return sortUsers(list.map(u => normalizeProfile(u.uid || u.id, u)).filter(Boolean));
      } catch (err) {
        Logger.error(LAYER, 'Failed to fetch requester users:', err);
        throw err;
      }
    },

    async create(payload) {
      try {
        const res = await ApiClient.post('/api/users', payload);
        ApiClient.invalidate('users-staff');
        return res && res.user ? normalizeProfile(res.user.uid, res.user) : null;
      } catch (err) {
        Logger.error(LAYER, 'Create staff account failed:', err);
        throw err;
      }
    },

    async update(uid, payload) {
      if (!uid) throw new Error('User UID is required.');
      try {
        const res = await ApiClient.patch(`/api/users/${encodeURIComponent(uid)}`, payload);
        ApiClient.invalidate(['users-staff', 'users-requesters', 'staff-profile', 'staff-auth']);
        return res && res.user ? normalizeProfile(res.user.uid, res.user) : null;
      } catch (err) {
        Logger.error(LAYER, 'Update user profile failed:', err);
        throw err;
      }
    },

    async setStatus(uid, status) {
      if (!uid) throw new Error('User UID is required.');
      const cleanStatus = status === 'Inactive' ? 'Inactive' : 'Active';
      try {
        await ApiClient.patch(`/api/users/${encodeURIComponent(uid)}`, { status: cleanStatus });
        ApiClient.invalidate(['users-staff', 'users-requesters', 'staff-profile', 'staff-auth']);
      } catch (err) {
        Logger.error(LAYER, 'Set user status failed:', err);
        throw err;
      }
    },

    async resetPassword(uid, adminPassword, newPassword) {
      if (!uid) throw new Error('User UID is required.');
      try {
        await ApiClient.post(`/api/users/${encodeURIComponent(uid)}/reset-password`, {
          adminPassword: String(adminPassword || ''),
          newPassword: String(newPassword || '')
        });
        return true;
      } catch (err) {
        Logger.error(LAYER, 'Password reset failed:', err);
        throw err;
      }
    },

    async remove(uid) {
      if (!uid) throw new Error('User UID is required.');
      try {
        await ApiClient.del(`/api/users/${encodeURIComponent(uid)}`);
        ApiClient.invalidate(['users-staff', 'users-requesters']);
      } catch (err) {
        Logger.error(LAYER, 'Delete user profile failed:', err);
        throw err;
      }
    },

    async touchLastLogin() {
      // Server stamps last_login_at automatically in AuthController::login().
      return Promise.resolve();
    }
  };

  window.UserModel = UserModel;
})();
