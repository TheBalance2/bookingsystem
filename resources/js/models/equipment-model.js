/* ============================================================
   Equipment Model — San Isidro College Reservation System
   Model Layer (resources/js/models/equipment-model.js)
   Handles API operations for the equipment catalog rendered on
   Internal, External, and Special Booking forms.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'EquipmentModel';

  const DEFAULT_EQUIPMENTS = [
    { name: 'Tables',          visibility: 'both', maxQty: null, status: 'Active', order: 0 },
    { name: 'Chairs',          visibility: 'both', maxQty: null, status: 'Active', order: 1 },
    { name: 'Tools',           visibility: 'both', maxQty: null, status: 'Active', order: 2 },
    { name: 'Computer/Laptop', visibility: 'both', maxQty: null, status: 'Active', order: 3 },
    { name: 'Projector',       visibility: 'both', maxQty: null, status: 'Active', order: 4 },
    { name: 'Sound System',    visibility: 'both', maxQty: null, status: 'Active', order: 5 },
    { name: 'Microphone',      visibility: 'both', maxQty: null, status: 'Active', order: 6 },
    { name: 'Whiteboard',      visibility: 'both', maxQty: null, status: 'Active', order: 7 }
  ];

  function normalizeEquipment(id, raw) {
    const d = raw || {};
    const parsedMax = Number(d.maxQty);
    const maxQty = (Number.isFinite(parsedMax) && parsedMax >= 1) ? Math.floor(parsedMax) : null;
    const vis = (typeof Utils !== 'undefined' && typeof Utils.normalizeFacilityVisibility === 'function')
      ? Utils.normalizeFacilityVisibility(d.visibility)
      : (d.visibility === 'internal' || d.visibility === 'external' ? d.visibility : 'both');

    return {
      ...d,
      id:         String(id || d.id || ''),
      name:       String(d.name || '').trim(),
      visibility: vis,
      maxQty,
      status:     d.status === 'Inactive' ? 'Inactive' : 'Active',
      order:      Number.isFinite(Number(d.order)) ? Number(d.order) : 0
    };
  }

  const EquipmentModel = {
    DEFAULT_EQUIPMENTS,

    listenAll(onUpdate, onError) {
      return ApiClient.poll(
        'equipments',
        async () => {
          const res = await ApiClient.get('/api/equipments', { skipStaffRedirect: true });
          const raw = Array.isArray(res && res.items) ? res.items : [];
          return raw.map(item => normalizeEquipment(item.id, item));
        },
        (list) => {
          if (typeof onUpdate === 'function') onUpdate(list);
        },
        (err) => {
          Logger.error(LAYER, 'Equipments listener error:', err);
          if (typeof onError === 'function') onError(err);
        },
        30000
      );
    },

    async getAll() {
      try {
        const res = await ApiClient.get('/api/equipments', { skipStaffRedirect: true });
        const raw = Array.isArray(res && res.items) ? res.items : [];
        return raw.map(item => normalizeEquipment(item.id, item));
      } catch (err) {
        Logger.warn(LAYER, 'Could not fetch equipments:', err);
        return [];
      }
    },

    async getActive() {
      const all = await this.getAll();
      return all.filter(eq => eq.status === 'Active' && eq.name);
    },

    async save(editingId, payload, nextOrder = 0) {
      const parsedMax = Number(payload.maxQty);
      const maxQty = (payload.maxQty !== '' && payload.maxQty !== null && payload.maxQty !== undefined && Number.isFinite(parsedMax) && parsedMax >= 1)
        ? Math.floor(parsedMax)
        : null;
      const vis = (typeof Utils !== 'undefined' && typeof Utils.normalizeFacilityVisibility === 'function')
        ? Utils.normalizeFacilityVisibility(payload.visibility)
        : 'both';

      const data = {
        name:       String(payload.name || '').trim(),
        visibility: vis,
        maxQty,
        status:     payload.status === 'Inactive' ? 'Inactive' : 'Active'
      };
      if (!editingId) {
        data.order = Number.isFinite(Number(nextOrder)) ? Number(nextOrder) : 0;
      }

      try {
        const res = editingId
          ? await ApiClient.put(`/api/equipments/${encodeURIComponent(editingId)}`, data)
          : await ApiClient.post('/api/equipments', data);

        ApiClient.invalidate('equipments');
        return String((res && res.id) || (res && res.item && res.item.id) || editingId || '');
      } catch (err) {
        Logger.error(LAYER, 'Equipment save error:', err);
        throw err;
      }
    },

    async remove(equipmentId) {
      try {
        await ApiClient.del(`/api/equipments/${encodeURIComponent(equipmentId)}`);
        ApiClient.invalidate('equipments');
      } catch (err) {
        Logger.error(LAYER, 'Equipment delete error:', err);
        throw err;
      }
    }
  };

  window.EquipmentModel = EquipmentModel;
})();
