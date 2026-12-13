/* ============================================================
   Department Model — San Isidro College Reservation System
   Model Layer (resources/js/models/department-model.js)
   Handles API operations for internal departments, schools,
   and offices (College, IBED, Non-teaching Personnel, Administration).
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'DepartmentModel';

  const CATEGORIES = [
    'College',
    'IBED',
    'Non-teaching Personnel',
    'Administration'
  ];

  const DEFAULT_DEPARTMENTS = [
    { category: 'College', name: 'School of Education',               headName: '', status: 'Active', order: 0 },
    { category: 'College', name: 'School of Business Administration', headName: '', status: 'Active', order: 1 },
    { category: 'College', name: 'School of Office Administration',   headName: '', status: 'Active', order: 2 },
    { category: 'College', name: 'School of Information Technology',  headName: '', status: 'Active', order: 3 },
    { category: 'College', name: 'School of Accountancy',             headName: '', status: 'Active', order: 4 },
    { category: 'College', name: 'School of Nursing',                 headName: '', status: 'Active', order: 5 },
    { category: 'College', name: 'School of Midwifery',               headName: '', status: 'Active', order: 6 },
    { category: 'College', name: 'School of Arts & Sciences',         headName: '', status: 'Active', order: 7 },
    { category: 'College', name: 'School of Engineering',             headName: '', status: 'Active', order: 8 }
  ];

  function normalizeDepartment(d) {
    return {
      ...d,
      id: String(d.id || ''),
      headName: String(d.headName || '').trim().toUpperCase()
    };
  }

  const DepartmentModel = {
    CATEGORIES,
    DEFAULT_DEPARTMENTS,

    listenAll(onUpdate, onError) {
      return ApiClient.poll(
        'departments',
        async () => {
          const res = await ApiClient.get('/api/departments', { skipStaffRedirect: true });
          const raw = Array.isArray(res && res.items) ? res.items : [];
          return raw.map(normalizeDepartment);
        },
        (departments) => {
          if (typeof onUpdate === 'function') onUpdate(departments);
        },
        (err) => {
          Logger.error(LAYER, 'Departments listener error:', err);
          if (typeof onError === 'function') onError(err);
        },
        30000
      );
    },

    async getAll() {
      try {
        const res = await ApiClient.get('/api/departments', { skipStaffRedirect: true });
        const list = (Array.isArray(res && res.items) ? res.items : []).map(normalizeDepartment);
        if (list.length === 0) {
          return DEFAULT_DEPARTMENTS.map((d, idx) => ({ id: `default_dept_${idx}`, ...d }));
        }
        return list;
      } catch (err) {
        Logger.warn(LAYER, 'Could not fetch departments:', err);
        return DEFAULT_DEPARTMENTS.map((d, idx) => ({ id: `default_dept_${idx}`, ...d }));
      }
    },

    async getActive() {
      const all = await this.getAll();
      return all.filter(d => d.status === 'Active' && d.name);
    },

    async getActiveByCategory(category) {
      const active = await this.getActive();
      if (!category) return active;
      return active.filter(d => d.category === category);
    },

    async save(editingId, payload, nextOrder = 0) {
      try {
        const data = {
          category: payload.category || 'College',
          name:     String(payload.name || '').trim(),
          headName: String(payload.headName || '').trim().toUpperCase(),
          status:   payload.status || 'Active'
        };
        if (!editingId) {
          data.order = nextOrder;
        }

        const res = editingId
          ? await ApiClient.put(`/api/departments/${encodeURIComponent(editingId)}`, data)
          : await ApiClient.post('/api/departments', data);

        ApiClient.invalidate('departments');
        return String((res && res.id) || (res && res.item && res.item.id) || editingId || '');
      } catch (err) {
        Logger.error(LAYER, 'Department save error:', err);
        throw err;
      }
    },

    async remove(deptId) {
      try {
        await ApiClient.del(`/api/departments/${encodeURIComponent(deptId)}`);
        ApiClient.invalidate('departments');
      } catch (err) {
        Logger.error(LAYER, 'Department delete error:', err);
        throw err;
      }
    }
  };

  window.DepartmentModel = DepartmentModel;
})();
