/* ============================================================
   Booking Model — San Isidro College Reservation System
   Model Layer (resources/js/models/booking-model.js)
   Handles all API operations for bookings, receipts, Letters of
   Intent, conflict detection, yearly archiving, and backups.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'BookingModel';

  const PUBLIC_FIELDS = [
    'facility', 'classroom', 'vehicle', 'userType', 'status',
    'date', 'startDate', 'endDate', 'startTime', 'endTime'
  ];

  const receiptLookupCache = new Map(); // bookingId -> { referenceId, email }

  function toPublicSchedule(b) {
    if (!b || typeof b !== 'object') return {};
    return {
      facility:  String(b.facility || ''),
      classroom: String(b.classroom || ''),
      vehicle:   Array.isArray(b.vehicle) ? b.vehicle.slice(0, 10).map(String) : (b.vehicle ? [String(b.vehicle)] : []),
      userType:  String(b.userType || 'Internal'),
      status:    String(b.status || 'Pending'),
      date:      String(b.date || b.startDate || ''),
      startDate: String(b.startDate || b.date || ''),
      endDate:   String(b.endDate || b.startDate || b.date || ''),
      startTime: String(b.startTime || ''),
      endTime:   String(b.endTime || '')
    };
  }

  function normalizeFacilityForConflict(name) {
    const clean = String(name || '').trim().toLowerCase().replace(/\s*\/\s*/g, '/').replace(/\s+/g, ' ');
    if (!clean) return '';
    if (clean === 'conference room' || clean === 'smdc conference room' || clean === 'sdmc conference room') {
      return 'sdmc conference room';
    }
    if (/^class\s*rooms?$/.test(clean)) {
      return 'classroom';
    }
    return clean;
  }

  const BookingModel = {
    PUBLIC_FIELDS,
    toPublicSchedule,
    normalizeFacilityForConflict,

    listenAll(onUpdate, onError) {
      let prevMap = null;

      return ApiClient.poll(
        'bookings-all',
        async () => {
          const res = await ApiClient.get('/api/bookings');
          return Array.isArray(res && res.bookings) ? res.bookings : [];
        },
        (bookings) => {
          const docs = bookings.map(b => ({
            id: b.id,
            data: () => b
          }));

          let changes = [];
          if (prevMap === null) {
            changes = docs.map(doc => ({ type: 'added', doc }));
          } else {
            const nextIds = new Set();
            bookings.forEach(b => {
              nextIds.add(b.id);
              const prev = prevMap.get(b.id);
              const status = b.status || '';
              if (!prev) {
                changes.push({ type: 'added', doc: { id: b.id, data: () => b } });
              } else if (prev.status !== status) {
                changes.push({ type: 'modified', doc: { id: b.id, data: () => b } });
              }
            });
            prevMap.forEach((oldEntry, oldId) => {
              if (!nextIds.has(oldId)) {
                changes.push({ type: 'removed', doc: { id: oldId, data: () => oldEntry.data } });
              }
            });
          }

          prevMap = new Map();
          bookings.forEach(b => {
            prevMap.set(b.id, { status: b.status || '', data: b });
          });

          const snapshot = {
            docs,
            docChanges: () => changes
          };

          if (typeof onUpdate === 'function') {
            onUpdate(bookings, snapshot);
          }
        },
        (err) => {
          Logger.error(LAYER, 'Bookings listener error:', err);
          if (typeof onError === 'function') onError(err);
        },
        5000
      );
    },

    listenApprovedAndPending(onUpdate, onError) {
      return ApiClient.poll(
        'public-schedule',
        async () => {
          const res = await ApiClient.get('/api/public/schedule', { skipStaffRedirect: true });
          const raw = Array.isArray(res && res.bookings) ? res.bookings : [];
          return raw
            .filter(b => b && (b.status === 'Approved' || b.status === 'Pending'))
            .map(b => ({ id: b.id, ...toPublicSchedule(b) }));
        },
        (bookings) => {
          const docs = bookings.map(b => ({ id: b.id, data: () => b }));
          if (typeof onUpdate === 'function') {
            onUpdate(bookings, { docs, docChanges: () => [] });
          }
        },
        (err) => {
          Logger.warn(LAYER, 'Calendar bookings listener error:', err);
          if (typeof onError === 'function') onError(err);
        },
        15000
      );
    },

    async create(bookingPayload, letterOfIntentData = null) {
      const payload = { ...(bookingPayload || {}) };
      const isSpecial = Boolean(payload.isSpecialBooking || payload.status === 'Approved');

      try {
        if (isSpecial) {
          const res = await ApiClient.post('/api/bookings/special', payload);
          ApiClient.invalidate(['bookings-all', 'public-schedule']);
          return String((res && res.referenceId) || (res && res.booking && res.booking.referenceId) || '');
        }

        if (letterOfIntentData && letterOfIntentData.dataUrl) {
          payload.letterOfIntentData = {
            dataUrl:  letterOfIntentData.dataUrl,
            fileName: letterOfIntentData.fileName || 'Letter_of_Intent.pdf'
          };
        }

        const res = await ApiClient.post('/api/requester/bookings', payload, { skipStaffRedirect: true });
        ApiClient.invalidate(['bookings-all', 'public-schedule', 'requester-bookings']);
        return String((res && res.referenceId) || '');
      } catch (err) {
        Logger.error(LAYER, 'Create booking request failed:', err);
        throw err;
      }
    },

    async getPublicScheduleConflicts(facility, startDate, endDate, startTime, endTime, classroom = '', vehicles = []) {
      const emptyResult = {
        hasApprovedConflict: false,
        hasPendingConflict:  false,
        approvedConflicts:   [],
        pendingConflicts:    []
      };
      const effectiveEnd = endDate || startDate;
      const newStart = Utils.toDateTimeMs(startDate, startTime);
      const newEnd   = Utils.toDateTimeMs(effectiveEnd, endTime);

      const requestedVehicles = Array.isArray(vehicles)
        ? vehicles.map(v => String(v || '').trim().toLowerCase()).filter(Boolean)
        : [];
      const isVehicleCheck = requestedVehicles.length > 0;
      const cleanFacility  = String(facility || '').trim();
      const normFacility   = normalizeFacilityForConflict(cleanFacility);
      const normClassroom  = String(classroom || '').trim().toLowerCase();

      if ((!isVehicleCheck && !cleanFacility) || Number.isNaN(newStart) || Number.isNaN(newEnd) || newEnd <= newStart) {
        return emptyResult;
      }

      const isClassroom = !isVehicleCheck && Utils.isClassroomFacilityName(cleanFacility);
      if (isClassroom && !normClassroom) {
        return emptyResult;
      }

      const activeStatuses = new Set(['Pending', 'Payment Under Review', 'Approved']);

      try {
        const res = await ApiClient.get('/api/public/schedule', { skipStaffRedirect: true });
        const list = Array.isArray(res && res.bookings) ? res.bookings : [];

        const approvedConflicts = [];
        const pendingConflicts  = [];

        list.forEach(d => {
          if (!d || d.archived === true || !activeStatuses.has(d.status)) return;

          if (isVehicleCheck) {
            const docVehicles = Utils.getBookingVehicleArray(d).map(v => v.toLowerCase());
            const sharesVehicle = requestedVehicles.some(v => docVehicles.includes(v));
            if (!sharesVehicle) return;
          } else {
            const docFac = normalizeFacilityForConflict(d.facility);
            if (docFac !== normFacility) return;
            if (isClassroom) {
              const docRoom = String(d.classroom || '').trim().toLowerCase();
              if (docRoom !== normClassroom) return;
            }
          }

          const exStartDate = d.startDate || d.date;
          const exEndDate   = d.endDate || exStartDate;
          const existingStart = Utils.toDateTimeMs(exStartDate, d.startTime);
          const existingEnd   = Utils.toDateTimeMs(exEndDate, d.endTime);

          if (Number.isNaN(existingStart) || Number.isNaN(existingEnd)) return;
          if (newStart < existingEnd && newEnd > existingStart) {
            if (d.status === 'Approved') {
              approvedConflicts.push(d);
            } else {
              pendingConflicts.push(d);
            }
          }
        });

        return {
          hasApprovedConflict: approvedConflicts.length > 0,
          hasPendingConflict:  pendingConflicts.length > 0,
          approvedConflicts,
          pendingConflicts
        };
      } catch (err) {
        Logger.warn(LAYER, 'Conflict check query unavailable:', err);
        return emptyResult;
      }
    },

    async hasScheduleConflict(facility, startDate, endDate, startTime, endTime, classroom = '', vehicles = []) {
      const res = await this.getPublicScheduleConflicts(facility, startDate, endDate, startTime, endTime, classroom, vehicles);
      return res.hasApprovedConflict || res.hasPendingConflict;
    },

    findApprovedConflicts(targetBooking, bookingsList = [], driverPayload = null) {
      if (!targetBooking || !Array.isArray(bookingsList) || bookingsList.length === 0) {
        return [];
      }

      const tStartDate = targetBooking.startDate || targetBooking.date;
      const tEndDate   = targetBooking.endDate || tStartDate;
      const tStartMs   = Utils.toDateTimeMs(tStartDate, targetBooking.startTime);
      const tEndMs     = Utils.toDateTimeMs(tEndDate, targetBooking.endTime);

      if (Number.isNaN(tStartMs) || Number.isNaN(tEndMs) || tEndMs <= tStartMs) {
        return [];
      }

      const tRawFacility  = String(targetBooking.facility || '').trim();
      const tNormFacility = normalizeFacilityForConflict(tRawFacility);
      const tHasFacility  = Boolean(tNormFacility && tNormFacility !== 'vehicle');
      const tIsClassroom  = tHasFacility && tNormFacility === 'classroom';
      const tNormRoom     = String(targetBooking.classroom || '').trim().toLowerCase();

      const tVehicles      = Utils.getBookingVehicleArray(targetBooking);
      const tVehiclesLower = tVehicles.map(v => v.toLowerCase());

      const tDriverId = String(
        (driverPayload && driverPayload.assignedDriverId) || targetBooking.assignedDriverId || ''
      ).trim();
      const tDriverNameRaw = String(
        (driverPayload && driverPayload.assignedDriverName) || targetBooking.assignedDriverName || ''
      ).trim();
      const tDriverNameLower = tDriverNameRaw.toLowerCase();

      const conflicts = [];

      bookingsList.forEach(other => {
        if (!other || other.status !== 'Approved' || other.archived === true) return;
        if (targetBooking.id && other.id && String(other.id) === String(targetBooking.id)) return;

        const oStartDate = other.startDate || other.date;
        const oEndDate   = other.endDate || oStartDate;
        const oStartMs   = Utils.toDateTimeMs(oStartDate, other.startTime);
        const oEndMs     = Utils.toDateTimeMs(oEndDate, other.endTime);

        if (Number.isNaN(oStartMs) || Number.isNaN(oEndMs) || oEndMs <= oStartMs) return;
        if (!(tStartMs < oEndMs && tEndMs > oStartMs)) return;

        const reasons = [];

        const oRawFacility  = String(other.facility || '').trim();
        const oNormFacility = normalizeFacilityForConflict(oRawFacility);
        if (tHasFacility && oNormFacility && oNormFacility !== 'vehicle' && tNormFacility === oNormFacility) {
          if (tIsClassroom) {
            const oNormRoom = String(other.classroom || '').trim().toLowerCase();
            if (tNormRoom && oNormRoom && tNormRoom === oNormRoom) {
              reasons.push(`Same Classroom: ${other.classroom || targetBooking.classroom}`);
            }
          } else {
            reasons.push(`Same Facility: ${oRawFacility || tRawFacility}`);
          }
        }

        if (tVehiclesLower.length > 0) {
          const oVehicles = Utils.getBookingVehicleArray(other);
          const sharedVehicles = oVehicles.filter(v => tVehiclesLower.includes(v.toLowerCase()));
          if (sharedVehicles.length > 0) {
            reasons.push(`Same Vehicle: ${sharedVehicles.join(', ')}`);
          }
        }

        const oDriverId      = String(other.assignedDriverId || '').trim();
        const oDriverNameRaw = String(other.assignedDriverName || '').trim();
        const driverIdMatch   = Boolean(tDriverId && oDriverId && tDriverId === oDriverId);
        const driverNameMatch = Boolean(tDriverNameLower && oDriverNameRaw && tDriverNameLower === oDriverNameRaw.toLowerCase());
        if (driverIdMatch || driverNameMatch) {
          reasons.push(`Same Driver: ${oDriverNameRaw || tDriverNameRaw}`);
        }

        if (reasons.length > 0) {
          conflicts.push({
            booking: other,
            reasons,
            startMs: oStartMs
          });
        }
      });

      conflicts.sort((a, b) => a.startMs - b.startMs);
      return conflicts;
    },

    async getApprovedConflictsLive(targetBooking, fallbackList = [], driverPayload = null) {
      if (!targetBooking) return [];
      try {
        const res = await ApiClient.get('/api/bookings');
        const liveBookings = Array.isArray(res && res.bookings) ? res.bookings : [];
        return this.findApprovedConflicts(targetBooking, liveBookings, driverPayload);
      } catch (err) {
        Logger.warn(LAYER, 'Live approved conflict query failed, using cached bookings:', err);
        return this.findApprovedConflicts(targetBooking, fallbackList, driverPayload);
      }
    },

    buildConflictIndex(bookingsList = []) {
      const ACTIVE_STATUSES = new Set(['Pending', 'Pending Payment', 'Payment Under Review', 'Approved']);
      const candidates = (Array.isArray(bookingsList) ? bookingsList : []).filter(b =>
        b && b.id && b.archived !== true && ACTIVE_STATUSES.has(b.status)
      );

      const byId = new Map();
      if (candidates.length < 2) {
        return { byId, groups: [], totalConflictingCount: 0 };
      }

      const prepared = candidates.map(b => {
        const sDate = b.startDate || b.date;
        const eDate = b.endDate || sDate;
        const startMs = Utils.toDateTimeMs(sDate, b.startTime);
        const endMs   = Utils.toDateTimeMs(eDate, b.endTime);
        const rawFac  = String(b.facility || '').trim();
        const normFac = normalizeFacilityForConflict(rawFac);
        const hasFac  = Boolean(normFac && normFac !== 'vehicle');
        const isCls   = hasFac && normFac === 'classroom';
        const normRoom = String(b.classroom || '').trim().toLowerCase();
        const vehicles = Utils.getBookingVehicleArray(b);
        const vehiclesLower = vehicles.map(v => v.toLowerCase());
        const driverId = String(b.assignedDriverId || '').trim();
        const driverName = String(b.assignedDriverName || '').trim();
        const submittedMs = (typeof Utils.getBookingSubmittedMs === 'function')
          ? Utils.getBookingSubmittedMs(b)
          : 0;
        return {
          booking: b,
          startMs,
          endMs,
          rawFac,
          normFac,
          hasFac,
          isCls,
          normRoom,
          vehicles,
          vehiclesLower,
          driverId,
          driverName,
          driverNameLower: driverName.toLowerCase(),
          submittedMs
        };
      }).filter(p => !Number.isNaN(p.startMs) && !Number.isNaN(p.endMs) && p.endMs > p.startMs);

      const partnersMap = new Map();
      const prepById = new Map();
      prepared.forEach(p => prepById.set(p.booking.id, p));

      for (let i = 0; i < prepared.length; i++) {
        const a = prepared[i];
        for (let j = i + 1; j < prepared.length; j++) {
          const b = prepared[j];
          if (!(a.startMs < b.endMs && a.endMs > b.startMs)) continue;

          const reasons = [];
          if (a.hasFac && b.hasFac && a.normFac === b.normFac) {
            if (a.isCls) {
              if (a.normRoom && b.normRoom && a.normRoom === b.normRoom) {
                reasons.push(`Same Classroom: ${a.booking.classroom || b.booking.classroom}`);
              }
            } else {
              reasons.push(`Same Facility: ${a.rawFac || b.rawFac}`);
            }
          }
          if (a.vehiclesLower.length > 0 && b.vehiclesLower.length > 0) {
            const shared = a.vehicles.filter(v => b.vehiclesLower.includes(v.toLowerCase()));
            if (shared.length > 0) {
              reasons.push(`Same Vehicle: ${shared.join(', ')}`);
            }
          }
          const driverMatch = Boolean(
            (a.driverId && b.driverId && a.driverId === b.driverId) ||
            (a.driverNameLower && b.driverNameLower && a.driverNameLower === b.driverNameLower)
          );
          if (driverMatch) {
            reasons.push(`Same Driver: ${a.driverName || b.driverName}`);
          }

          if (reasons.length > 0) {
            if (!partnersMap.has(a.booking.id)) partnersMap.set(a.booking.id, []);
            if (!partnersMap.has(b.booking.id)) partnersMap.set(b.booking.id, []);
            partnersMap.get(a.booking.id).push({ partner: b, reasons });
            partnersMap.get(b.booking.id).push({ partner: a, reasons });
          }
        }
      }

      const visited = new Set();
      const rawGroups = [];

      const compareSubmittedAsc = (pa, pb) => {
        if (pa.submittedMs > 0 && pb.submittedMs > 0 && pa.submittedMs !== pb.submittedMs) {
          return pa.submittedMs - pb.submittedMs;
        }
        if (pa.submittedMs > 0 && pb.submittedMs === 0) return -1;
        if (pb.submittedMs > 0 && pa.submittedMs === 0) return 1;
        const refA = String(pa.booking.referenceId || '');
        const refB = String(pb.booking.referenceId || '');
        if (refA !== refB) return refA.localeCompare(refB);
        return String(pa.booking.id).localeCompare(String(pb.booking.id));
      };

      partnersMap.forEach((_, startId) => {
        if (visited.has(startId)) return;
        const queue = [startId];
        const component = [];
        visited.add(startId);

        while (queue.length > 0) {
          const curId = queue.shift();
          const curPrep = prepById.get(curId);
          if (curPrep) component.push(curPrep);
          (partnersMap.get(curId) || []).forEach(edge => {
            const nextId = edge.partner.booking.id;
            if (!visited.has(nextId)) {
              visited.add(nextId);
              queue.push(nextId);
            }
          });
        }

        component.sort(compareSubmittedAsc);
        const earliestEventMs = Math.min(...component.map(p => p.startMs));
        rawGroups.push({ members: component, earliestEventMs });
      });

      rawGroups.sort((g1, g2) => g1.earliestEventMs - g2.earliestEventMs);

      const groups = rawGroups.map((grp, idx) => {
        const groupId = idx + 1;
        const groupSize = grp.members.length;
        const memberIds = grp.members.map(m => m.booking.id);

        grp.members.forEach((m, memberIdx) => {
          const directEdges = (partnersMap.get(m.booking.id) || [])
            .slice()
            .sort((e1, e2) => compareSubmittedAsc(e1.partner, e2.partner));

          const partners = directEdges.map(edge => ({
            id:          edge.partner.booking.id,
            referenceId: edge.partner.booking.referenceId || edge.partner.booking.id,
            status:      edge.partner.booking.status || '',
            requester:   Utils.getBookingRequesterName(edge.partner.booking),
            submittedMs: edge.partner.submittedMs,
            reasons:     edge.reasons
          }));

          const hasApprovedPartner = partners.some(p => p.status === 'Approved');

          byId.set(m.booking.id, {
            groupId,
            rankInGroup: memberIdx + 1,
            groupSize,
            hasApprovedPartner,
            partners,
            memberIds
          });
        });

        return {
          groupId,
          size: groupSize,
          earliestEventMs: grp.earliestEventMs,
          memberIds
        };
      });

      return {
        byId,
        groups,
        totalConflictingCount: byId.size
      };
    },

    async updateStatus(docId, newStatus, extraFields = {}) {
      try {
        const payload = { status: newStatus, ...extraFields };
        const res = await ApiClient.patch(`/api/bookings/${encodeURIComponent(docId)}/status`, payload);
        ApiClient.invalidate(['bookings-all', 'public-schedule', 'requester-bookings']);
        return res && res.booking ? res.booking : null;
      } catch (err) {
        Logger.error(LAYER, 'Status update failed:', err);
        throw err;
      }
    },

    async getApprovedPdfPayload(docId, sig = '') {
      if (!docId) return null;
      try {
        const cleanSig = typeof sig === 'string' ? sig.trim() : '';
        const query = cleanSig ? `?sig=${encodeURIComponent(cleanSig)}` : '';
        const res = await ApiClient.get(`/api/public/bookings/${encodeURIComponent(docId)}/approved-pdf${query}`, {
          skipStaffRedirect: true
        });
        return res && res.booking ? res.booking : null;
      } catch (err) {
        Logger.info(LAYER, 'Approved PDF payload unavailable:', err);
        return null;
      }
    },

    async remove(docId) {
      try {
        await ApiClient.del(`/api/bookings/${encodeURIComponent(docId)}`);
        ApiClient.invalidate(['bookings-all', 'public-schedule']);
      } catch (err) {
        Logger.error(LAYER, 'Delete booking failed:', err);
        throw err;
      }
    },

    async archiveOne(booking) {
      if (!booking || !booking.id) {
        throw new Error('Invalid reservation record.');
      }
      if (booking.status !== 'Rejected') {
        throw new Error('Only Denied reservations can be archived individually. Use Yearly Archive for Approved or Pending records.');
      }
      const res = await ApiClient.post(`/api/bookings/${encodeURIComponent(booking.id)}/archive`, {});
      ApiClient.invalidate(['bookings-all', 'public-schedule']);
      return {
        archived: Boolean(res && res.archived),
        archiveYear: res && res.archiveYear ? res.archiveYear : new Date().getFullYear()
      };
    },

    async archiveYear(bookings, year, _actorLabel = '', onProgress) {
      const targetYear = Number(year);
      const currentYear = new Date().getFullYear();
      if (!Number.isFinite(targetYear) || targetYear >= currentYear) {
        throw new Error(`Only past years (before ${currentYear}) can be archived.`);
      }
      const res = await ApiClient.post('/api/bookings/archive-year', { year: targetYear });
      const count = Number(res && res.archivedCount) || 0;
      ApiClient.invalidate(['bookings-all', 'public-schedule']);
      if (typeof onProgress === 'function') {
        onProgress(count, count);
      }
      return count;
    },

    async restoreArchived(bookings, onProgress) {
      const ids = (Array.isArray(bookings) ? bookings : [])
        .filter(b => b && b.id && b.archived === true)
        .map(b => b.id);
      if (ids.length === 0) return 0;

      const res = await ApiClient.post('/api/bookings/restore-archived', { ids });
      const count = Number(res && res.restoredCount) || 0;
      ApiClient.invalidate(['bookings-all', 'public-schedule']);
      if (typeof onProgress === 'function') {
        onProgress(count, ids.length);
      }
      return count;
    },

    async purgeExpiredDenied() {
      const res = await ApiClient.post('/api/bookings/purge-expired-denied', {});
      ApiClient.invalidate(['bookings-all', 'public-schedule']);
      return {
        purgedCount:  Number(res && res.purgedCount) || 0,
        purgedRefs:   Array.isArray(res && res.purgedRefs) ? res.purgedRefs : [],
        stampedCount: Number(res && res.stampedCount) || 0
      };
    },

    async bulkRemove(bookings, onProgress) {
      const ids = (Array.isArray(bookings) ? bookings : [])
        .filter(b => b && b.id)
        .map(b => b.id);
      if (ids.length === 0) return 0;

      try {
        const res = await ApiClient.post('/api/bookings/bulk-delete', { ids });
        const count = Number(res && res.deletedCount) || 0;
        ApiClient.invalidate(['bookings-all', 'public-schedule']);
        if (typeof onProgress === 'function') {
          onProgress(count, ids.length);
        }
        return count;
      } catch (err) {
        Logger.error(LAYER, 'Bulk delete bookings failed:', err);
        throw err;
      }
    },

    async restoreMany(backupItems, _existingBookings = [], onProgress) {
      if (!Array.isArray(backupItems) || backupItems.length === 0) {
        return { restoredCount: 0, skippedCount: 0 };
      }
      try {
        const res = await ApiClient.post('/api/bookings/restore-backup', { items: backupItems });
        const restoredCount = Number(res && res.restoredCount) || 0;
        const skippedCount  = Number(res && res.skippedCount) || 0;
        ApiClient.invalidate(['bookings-all', 'public-schedule']);
        if (typeof onProgress === 'function') {
          onProgress(restoredCount, backupItems.length);
        }
        return { restoredCount, skippedCount };
      } catch (err) {
        Logger.error(LAYER, 'Restore bookings failed:', err);
        throw err;
      }
    },

    async findForReceipt(refId, email) {
      const cleanRef   = String(refId || '').trim().toUpperCase();
      const cleanEmail = String(email || '').trim().toLowerCase();
      if (!cleanRef || !cleanEmail) return null;

      try {
        const res = await ApiClient.post('/api/public/bookings/lookup-receipt', {
          referenceId: cleanRef,
          email: cleanEmail
        }, { skipStaffRedirect: true });

        const found = res && res.booking ? res.booking : null;
        if (found && found.id) {
          receiptLookupCache.set(String(found.id), {
            referenceId: found.referenceId || cleanRef,
            email: cleanEmail
          });
        }
        return found;
      } catch (err) {
        Logger.error(LAYER, 'Receipt booking lookup failed:', err);
        throw err;
      }
    },

    async findByReferenceAndEmail(refId, email) {
      return this.findForReceipt(refId, email);
    },

    async getReceipt(docId, fallbackUrl = '') {
      if (!docId) return Utils.sanitizeUrl(fallbackUrl);
      try {
        const res = await ApiClient.get(`/api/bookings/${encodeURIComponent(docId)}/receipt`);
        return Utils.sanitizeUrl((res && res.dataUrl) || fallbackUrl);
      } catch (err) {
        if (err && err.status !== 404) {
          Logger.warn(LAYER, 'Could not load receipt:', err);
        }
        return Utils.sanitizeUrl(fallbackUrl);
      }
    },

    async getLetterOfIntent(docId) {
      if (!docId) return null;
      try {
        const res = await ApiClient.get(`/api/bookings/${encodeURIComponent(docId)}/letter-of-intent`);
        if (res && res.dataUrl) {
          const dataUrl = Utils.sanitizeUrl(res.dataUrl);
          if (dataUrl) {
            return {
              dataUrl,
              fileName:   res.fileName || 'Letter_of_Intent.pdf',
              uploadedAt: res.uploadedAt || null
            };
          }
        }
      } catch (err) {
        if (err && err.status !== 404) {
          Logger.warn(LAYER, 'Could not load Letter of Intent PDF:', err);
        }
      }
      return null;
    },

    async saveReceipt(bookingId, base64DataUrl, refIdOverride = '', emailOverride = '') {
      const cached = receiptLookupCache.get(String(bookingId)) || {};
      const domRefEl   = typeof document !== 'undefined' ? document.getElementById('receiptRefId') : null;
      const domEmailEl = typeof document !== 'undefined' ? document.getElementById('receiptEmail') : null;

      const referenceId = String(refIdOverride || cached.referenceId || (domRefEl && domRefEl.value) || '').trim().toUpperCase();
      const email       = String(emailOverride || cached.email || (domEmailEl && domEmailEl.value) || '').trim().toLowerCase();

      const res = await ApiClient.post(`/api/public/bookings/${encodeURIComponent(bookingId)}/receipt`, {
        referenceId,
        email,
        dataUrl: base64DataUrl
      }, { skipStaffRedirect: true });

      ApiClient.invalidate(['bookings-all', 'public-schedule', 'requester-bookings']);
      return res;
    }
  };

  window.BookingModel = BookingModel;
})();
