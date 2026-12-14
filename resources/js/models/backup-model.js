/* ============================================================
   System Backup Model — San Isidro College Reservation System
   Model Layer (resources/js/models/backup-model.js)
   Handles API operations for full-system automatic/manual backups,
   archive inspection, system restore, and archive deletion.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'BackupModel';

  const BackupModel = {
    async list() {
      try {
        return await ApiClient.get('/api/system-backups');
      } catch (err) {
        Logger.error(LAYER, 'Failed to load system backups:', err);
        throw err;
      }
    },

    async saveSettings({ enabled, frequency, runHour, retentionCount }) {
      try {
        return await ApiClient.put('/api/system-backups/settings', {
          enabled: Boolean(enabled),
          frequency: String(frequency || 'daily').trim().toLowerCase(),
          runHour: Number(runHour),
          retentionCount: Number(retentionCount)
        });
      } catch (err) {
        Logger.error(LAYER, 'Failed to save system backup schedule settings:', err);
        throw err;
      }
    },

    async runNow() {
      try {
        return await ApiClient.post('/api/system-backups/run', {});
      } catch (err) {
        Logger.error(LAYER, 'Manual system backup failed:', err);
        throw err;
      }
    },

    async autoCheck() {
      return await ApiClient.post('/api/system-backups/auto-check', {});
    },

    downloadUrl(filename) {
      return ApiClient.url('/api/system-backups/' + encodeURIComponent(String(filename || '')) + '/download');
    },

    async inspectFile(file) {
      if (!file) {
        throw new Error('Please select a backup archive (.zip) file.');
      }
      const fd = new FormData();
      fd.append('backup', file);
      try {
        return await ApiClient.post('/api/system-backups/inspect', fd);
      } catch (err) {
        Logger.warn(LAYER, 'Uploaded backup inspection failed:', err);
        throw err;
      }
    },

    async inspectSaved(filename) {
      const cleanName = String(filename || '').trim();
      if (!cleanName) {
        throw new Error('Backup filename is required.');
      }
      try {
        return await ApiClient.post('/api/system-backups/inspect', { filename: cleanName });
      } catch (err) {
        Logger.error(LAYER, 'Saved backup inspection failed:', err);
        throw err;
      }
    },

    async restore({ file = null, filename = '', password = '', confirmation = '' } = {}) {
      const cleanPassword = String(password || '');
      const cleanConfirmation = String(confirmation || '').trim();

      try {
        if (file) {
          const fd = new FormData();
          fd.append('backup', file);
          fd.append('password', cleanPassword);
          fd.append('confirmation', cleanConfirmation);
          return await ApiClient.post('/api/system-backups/restore', fd);
        }

        return await ApiClient.post('/api/system-backups/restore', {
          filename: String(filename || '').trim(),
          password: cleanPassword,
          confirmation: cleanConfirmation
        });
      } catch (err) {
        Logger.error(LAYER, 'System restore failed:', err);
        throw err;
      }
    },

    async remove(filename, password) {
      const cleanName = String(filename || '').trim();
      if (!cleanName) {
        throw new Error('Backup filename is required.');
      }
      try {
        return await ApiClient.del('/api/system-backups/' + encodeURIComponent(cleanName), {
          password: String(password || '')
        });
      } catch (err) {
        Logger.error(LAYER, 'Backup delete failed:', err);
        throw err;
      }
    }
  };

  window.BackupModel = BackupModel;
})();
