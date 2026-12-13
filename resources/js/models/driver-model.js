/* ============================================================
   Driver Model — San Isidro College Reservation System
   Model Layer (resources/js/models/driver-model.js)
   Handles API operations for official vehicle drivers.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'DriverModel';

  const DEFAULT_DRIVERS = [
    { name: 'Juan Dela Cruz', phone: '09171234567', status: 'Active', order: 0 },
    { name: 'Pedro Penduko',  phone: '09189876543', status: 'Active', order: 1 }
  ];

  const DriverModel = {
    DEFAULT_DRIVERS,

    listenAll(onUpdate, onError) {
      return ApiClient.poll(
        'drivers',
        () => this.getAll(),
        (drivers) => {
          if (typeof onUpdate === 'function') onUpdate(drivers);
        },
        (err) => {
          Logger.error(LAYER, 'Drivers listener error:', err);
          if (typeof onError === 'function') onError(err);
        },
        30000
      );
    },

    async getAll() {
      try {
        const res = await ApiClient.get('/api/drivers');
        return Array.isArray(res && res.items) ? res.items : [];
      } catch (err) {
        Logger.warn(LAYER, 'Could not fetch drivers:', err);
        throw err;
      }
    },

    async getActive() {
      const all = await this.getAll();
      return all.filter(d => d.status === 'Active' && d.name);
    },

    async save(editingId, payload, nextOrder = 0) {
      try {
        const data = {
          name:   payload.name,
          phone:  payload.phone,
          status: payload.status || 'Active'
        };
        if (!editingId) {
          data.order = nextOrder;
        }

        const res = editingId
          ? await ApiClient.put(`/api/drivers/${encodeURIComponent(editingId)}`, data)
          : await ApiClient.post('/api/drivers', data);

        ApiClient.invalidate('drivers');
        return String((res && res.id) || (res && res.item && res.item.id) || editingId || '');
      } catch (err) {
        Logger.error(LAYER, 'Driver save error:', err);
        throw err;
      }
    },

    async remove(driverId) {
      try {
        await ApiClient.del(`/api/drivers/${encodeURIComponent(driverId)}`);
        ApiClient.invalidate('drivers');
      } catch (err) {
        Logger.error(LAYER, 'Driver delete error:', err);
        throw err;
      }
    }
  };

  window.DriverModel = DriverModel;
})();
