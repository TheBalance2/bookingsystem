/* ============================================================
   Settings Model — San Isidro College Reservation System
   Model Layer (resources/js/models/settings-model.js)
   Handles API operations for system settings, bookingId,
   and PDF signatories.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'SettingsModel';
  const SETTINGS_COLLECTION       = 'settings';
  const BOOKING_ID_DOC            = 'bookingId';
  const SIGNATORIES_DOC           = 'signatories';
  const SYSTEM_DOC                = 'system';
  const DEFAULT_FIC_CONTACT_EMAIL = 'rgantalao@sic.edu.ph';
  const DEFAULT_BOOKING_POLICY    = Object.freeze({
    enforceWorkingHours:  true,
    enforceAdvanceNotice: true,
    allowBackdateBooking: false
  });

  function normalizeBookingPolicy(d) {
    const src = (d && typeof d === 'object') ? d : {};
    const hasNewKeys = (
      src.enforceWorkingHours !== undefined ||
      src.enforceAdvanceNotice !== undefined ||
      src.allowBackdateBooking !== undefined
    );

    if (!hasNewKeys && src.testingMode !== undefined) {
      const legacyTesting = Boolean(src.testingMode);
      return {
        enforceWorkingHours:  !legacyTesting,
        enforceAdvanceNotice: !legacyTesting,
        allowBackdateBooking: legacyTesting
      };
    }

    return {
      enforceWorkingHours:  src.enforceWorkingHours !== undefined ? Boolean(src.enforceWorkingHours) : DEFAULT_BOOKING_POLICY.enforceWorkingHours,
      enforceAdvanceNotice: src.enforceAdvanceNotice !== undefined ? Boolean(src.enforceAdvanceNotice) : DEFAULT_BOOKING_POLICY.enforceAdvanceNotice,
      allowBackdateBooking: src.allowBackdateBooking !== undefined ? Boolean(src.allowBackdateBooking) : DEFAULT_BOOKING_POLICY.allowBackdateBooking
    };
  }

  function normalizeSignatories(d) {
    const src = d || {};
    return {
      facilitiesInCharge:      String(src.facilitiesInCharge || '').trim(),
      comptroller:             String(src.comptroller || '').trim(),
      generalAdminCoordinator: String(src.generalAdminCoordinator || '').trim(),
      vpAdminFinance:          String(src.vpAdminFinance || '').trim(),
      ficContactEmail:         String(src.ficContactEmail || '').trim() || DEFAULT_FIC_CONTACT_EMAIL
    };
  }

  function normalizeBookingId(d) {
    const data = d || {};
    const parsedSeq = Number(data.nextSequence);
    return {
      prefix: Utils.sanitizeIdSegment(data.prefix) || Utils.DEFAULT_BOOKING_ID_PREFIX,
      year: Utils.sanitizeIdSegment(data.year) || Utils.DEFAULT_BOOKING_ID_YEAR,
      nextSequence: (Number.isFinite(parsedSeq) && parsedSeq >= 1) ? Math.floor(parsedSeq) : 1
    };
  }

  const SettingsModel = {
    SETTINGS_COLLECTION,
    BOOKING_ID_DOC,
    SIGNATORIES_DOC,
    SYSTEM_DOC,
    DEFAULT_FIC_CONTACT_EMAIL,
    DEFAULT_BOOKING_POLICY,
    normalizeBookingPolicy,

    async getSystemConfig() {
      try {
        const res = await ApiClient.get('/api/settings/system', { skipStaffRedirect: true });
        const d = (res && res.setting) || {};
        const policy = normalizeBookingPolicy(d);
        window.SIC_BOOKING_POLICY = { ...policy };
        return { ...policy, updatedAt: d.updatedAt || null };
      } catch (err) {
        Logger.warn(LAYER, 'Could not fetch settings/system config:', err);
        return normalizeBookingPolicy(window.SIC_BOOKING_POLICY);
      }
    },

    listenSystemConfig(onUpdate, onError) {
      return ApiClient.poll(
        'settings-system',
        async () => {
          const cfg = await this.getSystemConfig();
          return { ...cfg, exists: true };
        },
        (state) => {
          if (typeof onUpdate === 'function') onUpdate(state);
        },
        (err) => {
          Logger.warn(LAYER, 'System config listener error:', err);
          if (typeof onError === 'function') onError(err);
        },
        30000
      );
    },

    async updateSystemPolicy(patch) {
      const src = (patch && typeof patch === 'object') ? patch : {};
      const payload = {};
      ['enforceWorkingHours', 'enforceAdvanceNotice', 'allowBackdateBooking'].forEach(key => {
        if (src[key] !== undefined) {
          payload[key] = Boolean(src[key]);
        }
      });

      if (Object.keys(payload).length === 0) {
        throw new Error('At least one booking policy setting is required.');
      }

      try {
        const res = await ApiClient.put('/api/settings/system', payload);
        const policy = normalizeBookingPolicy((res && res.setting) || { ...normalizeBookingPolicy(window.SIC_BOOKING_POLICY), ...payload });
        window.SIC_BOOKING_POLICY = { ...policy };
        ApiClient.invalidate('settings-system');
        return policy;
      } catch (err) {
        Logger.error(LAYER, 'Failed to update booking policy in settings/system:', err);
        throw err;
      }
    },

    async getBookingIdConfig() {
      try {
        const res = await ApiClient.get('/api/settings/bookingId', { skipStaffRedirect: true });
        return res && res.setting ? normalizeBookingId(res.setting) : null;
      } catch (err) {
        Logger.warn(LAYER, 'Could not fetch bookingId config:', err);
        return null;
      }
    },

    listenBookingIdConfig(onUpdate, onError) {
      return ApiClient.poll(
        'settings-bookingId',
        async () => {
          const cfg = await this.getBookingIdConfig();
          return cfg || normalizeBookingId({});
        },
        (state) => {
          if (typeof onUpdate === 'function') onUpdate(state);
        },
        (err) => {
          Logger.warn(LAYER, 'Booking ID config listener error:', err);
          if (typeof onError === 'function') onError(err);
        },
        30000
      );
    },

    async saveBookingIdConfig({ prefix, year, nextSequence }) {
      try {
        await ApiClient.put('/api/settings/bookingId', { prefix, year, nextSequence });
        ApiClient.invalidate('settings-bookingId');
      } catch (err) {
        Logger.error(LAYER, 'Failed to save Booking ID settings:', err);
        throw err;
      }
    },

    async resetBookingIdCounter(prefix, year) {
      return this.saveBookingIdConfig({ prefix, year, nextSequence: 1 });
    },

    async getSignatories() {
      try {
        const res = await ApiClient.get('/api/settings/signatories', { skipStaffRedirect: true });
        return normalizeSignatories(res && res.setting);
      } catch (err) {
        Logger.warn(LAYER, 'Could not fetch signatories:', err);
        return normalizeSignatories({});
      }
    },

    listenSignatories(onUpdate, onError) {
      return ApiClient.poll(
        'settings-signatories',
        () => this.getSignatories(),
        (state) => {
          if (typeof onUpdate === 'function') onUpdate(state);
        },
        (err) => {
          Logger.warn(LAYER, 'Signatories config listener error:', err);
          if (typeof onError === 'function') onError(err);
        },
        30000
      );
    },

    async saveSignatories({ facilitiesInCharge, comptroller, generalAdminCoordinator, vpAdminFinance, ficContactEmail }) {
      try {
        await ApiClient.put('/api/settings/signatories', {
          facilitiesInCharge,
          comptroller,
          generalAdminCoordinator,
          vpAdminFinance: vpAdminFinance || '',
          ficContactEmail: String(ficContactEmail || '').trim() || DEFAULT_FIC_CONTACT_EMAIL
        });
        ApiClient.invalidate('settings-signatories');
      } catch (err) {
        Logger.error(LAYER, 'Failed to save PDF signatories:', err);
        throw err;
      }
    }
  };

  window.SettingsModel = SettingsModel;
})();
