/* ============================================================
   Equipment Model — San Isidro College Reservation System
   Model Layer (js/models/equipment-model.js)
   Handles all Firestore operations for 'equipments' catalog
   (Admin-managed equipment list dynamically rendered on Internal,
   External, and Special Booking forms).
   ============================================================ */

(function () {
  'use strict';

  const LAYER    = 'EquipmentModel';
  const SEED_KEY = 'sic_equipments_seeded_v1';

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
      id,
      ...d,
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
      return db.collection('equipments')
        .orderBy('order', 'asc')
        .onSnapshot(async snapshot => {
          let alreadySeeded = false;
          try {
            alreadySeeded = localStorage.getItem(SEED_KEY) === '1';
          } catch (_) {}

          if (snapshot.empty && !alreadySeeded) {
            Logger.info(LAYER, 'Seeding default equipments in Firestore...');
            try {
              const batch = db.batch();
              DEFAULT_EQUIPMENTS.forEach(eq => {
                const ref = db.collection('equipments').doc();
                batch.set(ref, {
                  ...eq,
                  createdAt: firebase.firestore.FieldValue.serverTimestamp(),
                  updatedAt: firebase.firestore.FieldValue.serverTimestamp()
                });
              });
              await batch.commit();
              try { localStorage.setItem(SEED_KEY, '1'); } catch (_) {}
              return;
            } catch (seedErr) {
              Logger.warn(LAYER, 'Could not seed default equipments (Admin write required):', seedErr?.code || seedErr);
            }
          } else if (!snapshot.empty && !alreadySeeded) {
            try { localStorage.setItem(SEED_KEY, '1'); } catch (_) {}
          }

          const list = [];
          snapshot.forEach(doc => {
            list.push(normalizeEquipment(doc.id, doc.data()));
          });
          if (list.length === 0) {
            // If collection is empty and non-Admin couldn't seed, surface defaults read-only
            DEFAULT_EQUIPMENTS.forEach((eq, idx) => {
              list.push(normalizeEquipment(`default_eq_${idx}`, eq));
            });
          }
          if (typeof onUpdate === 'function') onUpdate(list, snapshot);
        }, err => {
          Logger.error(LAYER, 'Equipments listener error:', err);
          if (typeof onError === 'function') onError(err);
        });
    },

    async getAll() {
      try {
        const snapshot = await db.collection('equipments').orderBy('order', 'asc').get();
        const list = [];
        snapshot.forEach(doc => {
          list.push(normalizeEquipment(doc.id, doc.data()));
        });
        if (list.length === 0) {
          let alreadySeeded = false;
          try { alreadySeeded = localStorage.getItem(SEED_KEY) === '1'; } catch (_) {}
          if (!alreadySeeded) {
            return DEFAULT_EQUIPMENTS.map((eq, idx) => normalizeEquipment(`default_eq_${idx}`, eq));
          }
        }
        return list;
      } catch (err) {
        Logger.warn(LAYER, 'Could not fetch equipments from Firestore, using defaults:', err?.code || err);
        return DEFAULT_EQUIPMENTS.map((eq, idx) => normalizeEquipment(`default_eq_${idx}`, eq));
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
        status:     payload.status === 'Inactive' ? 'Inactive' : 'Active',
        updatedAt:  firebase.firestore.FieldValue.serverTimestamp()
      };

      try {
        if (editingId) {
          await db.collection('equipments').doc(editingId).update(data);
          return editingId;
        } else {
          data.order = Number.isFinite(Number(nextOrder)) ? Number(nextOrder) : 0;
          data.createdAt = firebase.firestore.FieldValue.serverTimestamp();
          const docRef = await db.collection('equipments').add(data);
          try { localStorage.setItem(SEED_KEY, '1'); } catch (_) {}
          return docRef.id;
        }
      } catch (err) {
        Logger.error(LAYER, 'Equipment save error:', err);
        throw err;
      }
    },

    async remove(equipmentId) {
      try {
        await db.collection('equipments').doc(equipmentId).delete();
      } catch (err) {
        Logger.error(LAYER, 'Equipment delete error:', err);
        throw err;
      }
    }
  };

  window.EquipmentModel = EquipmentModel;
})();
