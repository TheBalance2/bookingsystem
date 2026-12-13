/* ============================================================
   Vehicle Model — San Isidro College Reservation System
   Model Layer (resources/js/models/vehicle-model.js)
   Handles API operations for vehicles.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'VehicleModel';

  const DEFAULT_VEHICLES = [
    { name: 'Toyota Grandia Van', description: 'Air-conditioned passenger van. Great for small groups.', capacity: '15 seats', status: 'Active', order: 0 },
    { name: 'KIA Utility Van',     description: 'Utility van for small group trips and transport needs.', capacity: '15 seats', status: 'Active', order: 1 }
  ];

  const VehicleModel = {
    DEFAULT_VEHICLES,

    listenAll(onUpdate, onError) {
      return ApiClient.poll(
        'vehicles',
        () => this.getAll(),
        (vehicles) => {
          if (typeof onUpdate === 'function') onUpdate(vehicles);
        },
        (err) => {
          Logger.error(LAYER, 'Vehicles listener error:', err);
          if (typeof onError === 'function') onError(err);
        },
        30000
      );
    },

    async getAll() {
      try {
        const res = await ApiClient.get('/api/vehicles', { skipStaffRedirect: true });
        return Array.isArray(res && res.items) ? res.items : [];
      } catch (err) {
        Logger.warn(LAYER, 'Could not fetch vehicles:', err);
        throw err;
      }
    },

    async getActive() {
      const all = await this.getAll();
      return all.filter(v => v.status === 'Active' && v.name);
    },

    async save(editingId, payload, nextOrder = 0) {
      try {
        const data = {
          name:        payload.name,
          description: payload.description,
          capacity:    payload.capacity,
          status:      payload.status
        };
        if (!editingId) {
          data.order = nextOrder;
        }

        const res = editingId
          ? await ApiClient.put(`/api/vehicles/${encodeURIComponent(editingId)}`, data)
          : await ApiClient.post('/api/vehicles', data);

        ApiClient.invalidate('vehicles');
        return String((res && res.id) || (res && res.item && res.item.id) || editingId || '');
      } catch (err) {
        Logger.error(LAYER, 'Vehicle save error:', err);
        throw err;
      }
    },

    async remove(vehicleId) {
      try {
        await ApiClient.del(`/api/vehicles/${encodeURIComponent(vehicleId)}`);
        ApiClient.invalidate('vehicles');
      } catch (err) {
        Logger.error(LAYER, 'Vehicle delete error:', err);
        throw err;
      }
    }
  };

  window.VehicleModel = VehicleModel;
})();
