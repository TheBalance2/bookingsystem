/* ============================================================
   Classroom Model — San Isidro College Reservation System
   Model Layer (resources/js/models/classroom-model.js)
   Handles API operations for classrooms.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'ClassroomModel';

  const DEFAULT_CLASSROOMS = [
    { name: 'Room 101', capacity: '40 seats', status: 'Active', order: 0 },
    { name: 'Room 102', capacity: '40 seats', status: 'Active', order: 1 },
    { name: 'Room 201', capacity: '50 seats', status: 'Active', order: 2 }
  ];

  const ClassroomModel = {
    DEFAULT_CLASSROOMS,

    listenAll(onUpdate, onError) {
      return ApiClient.poll(
        'classrooms',
        async () => {
          const res = await ApiClient.get('/api/classrooms', { skipStaffRedirect: true });
          return Array.isArray(res && res.items) ? res.items : [];
        },
        (classrooms) => {
          if (typeof onUpdate === 'function') onUpdate(classrooms);
        },
        (err) => {
          Logger.error(LAYER, 'Classrooms listener error:', err);
          if (typeof onError === 'function') onError(err);
        },
        30000
      );
    },

    async getAll() {
      try {
        const res = await ApiClient.get('/api/classrooms', { skipStaffRedirect: true });
        const list = Array.isArray(res && res.items) ? res.items : [];
        if (list.length === 0) {
          return DEFAULT_CLASSROOMS.map((c, idx) => ({ id: `default_${idx}`, ...c }));
        }
        return list;
      } catch (err) {
        Logger.warn(LAYER, 'Could not fetch classrooms:', err);
        return DEFAULT_CLASSROOMS.map((c, idx) => ({ id: `default_${idx}`, ...c }));
      }
    },

    async getActive() {
      const all = await this.getAll();
      return all.filter(c => c.status === 'Active' && c.name);
    },

    async save(editingId, payload, nextOrder = 0) {
      try {
        const data = {
          name:     payload.name,
          capacity: payload.capacity || '',
          status:   payload.status || 'Active'
        };
        if (!editingId) {
          data.order = nextOrder;
        }

        const res = editingId
          ? await ApiClient.put(`/api/classrooms/${encodeURIComponent(editingId)}`, data)
          : await ApiClient.post('/api/classrooms', data);

        ApiClient.invalidate('classrooms');
        return String((res && res.id) || (res && res.item && res.item.id) || editingId || '');
      } catch (err) {
        Logger.error(LAYER, 'Classroom save error:', err);
        throw err;
      }
    },

    async remove(classroomId) {
      try {
        await ApiClient.del(`/api/classrooms/${encodeURIComponent(classroomId)}`);
        ApiClient.invalidate('classrooms');
      } catch (err) {
        Logger.error(LAYER, 'Classroom delete error:', err);
        throw err;
      }
    }
  };

  window.ClassroomModel = ClassroomModel;
})();
