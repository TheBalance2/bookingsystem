/* ============================================================
   Facility Model — San Isidro College Reservation System
   Model Layer (resources/js/models/facility-model.js)
   Handles API operations for facilities and facility images.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'FacilityModel';

  const DEFAULT_FACILITIES = [
    { name: 'Gymnasium',               description: 'Full-size indoor court for sports events, P.E. classes, and large gatherings. Seats up to 500.', capacity: '500 seats', status: 'Active', visibility: 'both', order: 0 },
    { name: 'Chapel',                  description: 'Air-conditioned chapel with professional sound system. Seats 100.',                              capacity: '100 seats', status: 'Active', visibility: 'both', order: 1 },
    { name: 'Guest House/College H.E', description: 'Versatile space ideal for seminars, workshops, and medium-sized events. Capacity: 30.',           capacity: '30',        status: 'Active', visibility: 'both', order: 2 },
    { name: 'Field/Oval',              description: 'Outdoor open field for sports, training, and institutional events.',                               capacity: '—',         status: 'Active', visibility: 'both', order: 3 },
    { name: 'Conference Room',         description: 'Professional meeting room with video conferencing equipment. Seats up to 40.',                    capacity: '40 seats',  status: 'Active', visibility: 'both', order: 4 },
    { name: 'Classroom',               description: 'Standard academic classrooms available for classes, review sessions, and group activities.',       capacity: '40 seats',  status: 'Active', visibility: 'both', order: 5 }
  ];

  const FacilityModel = {
    DEFAULT_FACILITIES,

    listenAll(onUpdate, onError) {
      return ApiClient.poll(
        'facilities',
        () => this.getAll(),
        (facilities) => {
          if (typeof onUpdate === 'function') onUpdate(facilities);
        },
        (err) => {
          Logger.error(LAYER, 'Facilities listener error:', err);
          if (typeof onError === 'function') onError(err);
        },
        30000
      );
    },

    async getAll() {
      try {
        const res = await ApiClient.get('/api/facilities', { skipStaffRedirect: true });
        return Array.isArray(res && res.facilities) ? res.facilities : [];
      } catch (err) {
        Logger.warn(LAYER, 'Could not fetch facilities:', err);
        throw err;
      }
    },

    async getActive() {
      const all = await this.getAll();
      return all.filter(f => f.status === 'Active');
    },

    async getImages(facilityId, fallbackImages = []) {
      if (!facilityId) return [...(fallbackImages || [])];
      try {
        const res = await ApiClient.get(`/api/facilities/${encodeURIComponent(facilityId)}/images`, { skipStaffRedirect: true });
        if (res && Array.isArray(res.images) && res.images.length > 0) {
          return [...res.images];
        }
        return [...(fallbackImages || [])];
      } catch (err) {
        Logger.warn(LAYER, 'Could not load facility images:', err);
        return [...(fallbackImages || [])];
      }
    },

    async save(editingId, payload, images = [], nextOrder = 0) {
      try {
        const data = {
          name:        payload.name,
          description: payload.description,
          capacity:    payload.capacity,
          status:      payload.status,
          visibility:  Utils.normalizeFacilityVisibility(payload.visibility),
          amenities:   [...(payload.amenities || [])],
          images:      [...(images || [])]
        };
        if (!editingId) {
          data.order = nextOrder;
        }

        const res = editingId
          ? await ApiClient.put(`/api/facilities/${encodeURIComponent(editingId)}`, data)
          : await ApiClient.post('/api/facilities', data);

        ApiClient.invalidate('facilities');
        return String((res && res.id) || (res && res.facility && res.facility.id) || editingId || '');
      } catch (err) {
        Logger.error(LAYER, 'Facility save error:', err);
        throw err;
      }
    },

    async remove(facilityId) {
      try {
        await ApiClient.del(`/api/facilities/${encodeURIComponent(facilityId)}`);
        ApiClient.invalidate('facilities');
      } catch (err) {
        Logger.error(LAYER, 'Facility delete error:', err);
        throw err;
      }
    }
  };

  window.FacilityModel = FacilityModel;
})();
