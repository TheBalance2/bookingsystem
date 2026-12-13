/* ============================================================
   Activity Log Model — San Isidro College Reservation System
   Model Layer (resources/js/models/activity-log-model.js)
   Handles audit trail writes and monthly queries/deletes via Laravel API.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'ActivityLogModel';

  function getCurrentMonthKey() {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    return `${y}-${m}`;
  }

  function toMillis(ts) {
    if (!ts) return 0;
    if (typeof ts.toMillis === 'function') return ts.toMillis();
    if (typeof ts.seconds === 'number') return ts.seconds * 1000;
    const parsed = new Date(ts).getTime();
    return Number.isNaN(parsed) ? 0 : parsed;
  }

  const ActivityLogModel = {
    getCurrentMonthKey,

    // Appends an immutable activity log entry. Never throws to callers
    // so logging cannot break the primary business operation.
    async log(action, category, options = {}) {
      try {
        const profile = options.actorOverride || (window.Session && Session.profile) || null;
        if (!profile || !profile.uid) return null;

        const payload = {
          action:      String(action || '').trim(),
          category:    String(category || 'General').trim(),
          targetId:    String(options.targetId || '').trim(),
          targetLabel: String(options.targetLabel || '').trim(),
          details:     options.details && typeof options.details === 'object' ? options.details : {}
        };

        const res = await ApiClient.post('/api/activity-logs', payload);
        return res && res.id ? String(res.id) : null;
      } catch (err) {
        Logger.warn(LAYER, 'Could not write activity log:', err);
        return null;
      }
    },

    async listByMonth(monthKey) {
      const targetMonth = String(monthKey || getCurrentMonthKey()).trim();
      try {
        const res = await ApiClient.get(`/api/activity-logs?month=${encodeURIComponent(targetMonth)}`);
        const rawLogs = Array.isArray(res && res.logs) ? res.logs : [];
        const logs = rawLogs.map(item => ({
          ...item,
          _createdMs: toMillis(item.createdAt)
        }));
        logs.sort((a, b) => b._createdMs - a._createdMs);
        return logs;
      } catch (err) {
        Logger.error(LAYER, 'Failed to load activity logs for month ' + targetMonth + ':', err);
        throw err;
      }
    },

    async deleteByMonth(monthKey) {
      const targetMonth = String(monthKey || '').trim();
      if (!targetMonth) throw new Error('Month key is required.');

      try {
        const res = await ApiClient.del(`/api/activity-logs/${encodeURIComponent(targetMonth)}`);
        return Number(res && res.deletedCount) || 0;
      } catch (err) {
        Logger.error(LAYER, 'Failed to delete activity logs for month ' + targetMonth + ':', err);
        throw err;
      }
    }
  };

  window.ActivityLogModel = ActivityLogModel;
})();
