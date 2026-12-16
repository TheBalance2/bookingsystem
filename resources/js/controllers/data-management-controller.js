/* ============================================================
   Data Management Controller — San Isidro College Reservation System
   Controller Layer (js/controllers/data-management-controller.js)
   Handles True Admin Backup (Month / Year -> Excel + JSON),
   Restore from JSON Backup, and Mass Monthly Booking Deletion.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'DataManagementController';

  const MONTH_NAMES = [
    'JANUARY', 'FEBRUARY', 'MARCH', 'APRIL', 'MAY', 'JUNE',
    'JULY', 'AUGUST', 'SEPTEMBER', 'OCTOBER', 'NOVEMBER', 'DECEMBER'
  ];

  // ---- Backup DOM ----
  const backupScopeType        = document.getElementById('backupScopeType');
  const backupMonthGroup       = document.getElementById('backupMonthGroup');
  const backupMonthInput       = document.getElementById('backupMonthInput');
  const backupYearGroup        = document.getElementById('backupYearGroup');
  const backupYearSelect       = document.getElementById('backupYearSelect');
  const backupPreviewText      = document.getElementById('backupPreviewText');
  const downloadBackupExcelBtn = document.getElementById('downloadBackupExcelBtn');
  const downloadBackupJsonBtn  = document.getElementById('downloadBackupJsonBtn');

  // ---- Full-System Backup & Restore DOM ----
  const sysBackupEnabledSelect      = document.getElementById('sysBackupEnabledSelect');
  const sysBackupFrequencySelect    = document.getElementById('sysBackupFrequencySelect');
  const sysBackupHourSelect         = document.getElementById('sysBackupHourSelect');
  const sysBackupRetentionInput     = document.getElementById('sysBackupRetentionInput');
  const saveSystemBackupSettingsBtn = document.getElementById('saveSystemBackupSettingsBtn');
  const runSystemBackupNowBtn       = document.getElementById('runSystemBackupNowBtn');
  const sysBackupStatusBadge        = document.getElementById('sysBackupStatusBadge');
  const sysBackupMetaStrip          = document.getElementById('sysBackupMetaStrip');
  const sysBackupCountBadge         = document.getElementById('sysBackupCountBadge');
  const systemBackupsTableBody      = document.getElementById('systemBackupsTableBody');
  const restoreMaxUploadHint        = document.getElementById('restoreMaxUploadHint');

  const systemRestoreModal          = document.getElementById('systemRestoreModal');
  const sysRestoreSummaryBox        = document.getElementById('sysRestoreSummaryBox');
  const systemRestoreForm           = document.getElementById('systemRestoreForm');
  const sysRestoreConfirmInput      = document.getElementById('sysRestoreConfirmInput');
  const sysRestorePasswordInput     = document.getElementById('sysRestorePasswordInput');
  const sysRestoreError             = document.getElementById('sysRestoreError');
  const sysRestoreCancelBtn         = document.getElementById('sysRestoreCancelBtn');
  const sysRestoreSubmitBtn         = document.getElementById('sysRestoreSubmitBtn');

  let systemMaxUploadBytes          = 50 * 1024 * 1024;
  let lastSystemBackupsLoadedAt     = 0;
  let systemBackupsInFlight         = null;
  let scheduleFormDirty             = false;
  let lastSystemConfig              = null;
  let lastSystemStats               = null;
  let pendingSystemRestore          = null;
  let isRestoringSystem             = false;

  // ---- Restore DOM ----
  const restoreJsonFileInput   = document.getElementById('restoreJsonFileInput');
  const restoreJsonDropzone    = document.getElementById('restoreJsonDropzone');
  const restoreJsonFileNameLbl = document.getElementById('restoreJsonFileNameLabel');
  const restorePreviewBox      = document.getElementById('restorePreviewBox');
  const confirmRestoreJsonBtn  = document.getElementById('confirmRestoreJsonBtn');
  let parsedRestoreItems       = [];
  let restoreFileMode          = 'none'; // 'none' | 'zip' | 'json'
  let selectedZipFile          = null;
  let inspectedZipPreview      = null;

  // ---- Yearly Archiving & Denied Retention DOM ----
  const archiveYearSelect        = document.getElementById('archiveYearSelect');
  const archiveYearCountBadge    = document.getElementById('archiveYearCountBadge');
  const archiveYearPreviewBody   = document.getElementById('archiveYearPreviewBody');
  const archiveYearBackupFirstBtn= document.getElementById('archiveYearBackupFirstBtn');
  const archiveYearExpectedPhrase= document.getElementById('archiveYearExpectedPhrase');
  const archiveYearConfirmInput  = document.getElementById('archiveYearConfirmInput');
  const executeArchiveYearBtn    = document.getElementById('executeArchiveYearBtn');
  const archiveYearProgressWrap  = document.getElementById('archiveYearProgressWrap');
  const archiveYearProgressBar   = document.getElementById('archiveYearProgressBar');
  const archiveYearProgressText  = document.getElementById('archiveYearProgressText');
  const restoreArchiveYearSelect = document.getElementById('restoreArchiveYearSelect');
  const executeRestoreYearBtn    = document.getElementById('executeRestoreYearBtn');
  const deniedRetentionBadge     = document.getElementById('deniedRetentionBadge');
  const deniedRetentionBody      = document.getElementById('deniedRetentionBody');
  const runDeniedPurgeNowBtn     = document.getElementById('runDeniedPurgeNowBtn');

  const defaultMonth = ActivityLogModel ? ActivityLogModel.getCurrentMonthKey() : new Date().toISOString().slice(0, 7);
  if (backupMonthInput && !backupMonthInput.value) backupMonthInput.value = defaultMonth;

  function getBookingReservationDate(b) {
    return String(b.startDate || b.date || '').trim();
  }

  function toIsoStringSafe(ts) {
    if (!ts) return '';
    if (typeof ts.toDate === 'function') return ts.toDate().toISOString();
    if (typeof ts.seconds === 'number') return new Date(ts.seconds * 1000).toISOString();
    const d = new Date(ts);
    return Number.isNaN(d.getTime()) ? '' : d.toISOString();
  }

  function populateYearOptions() {
    if (!backupYearSelect) return;
    const prev = backupYearSelect.value;
    const currentYear = String(new Date().getFullYear());
    const years = new Set([currentYear]);

    (window._allBookings || []).forEach(b => {
      const d = getBookingReservationDate(b);
      if (/^\d{4}/.test(d)) years.add(d.slice(0, 4));
    });

    const sortedYears = Array.from(years).sort((a, b) => b.localeCompare(a));
    backupYearSelect.innerHTML = sortedYears.map(y => `<option value="${y}">${y}</option>`).join('');
    if (prev && sortedYears.includes(prev)) {
      backupYearSelect.value = prev;
    }
  }

  function getBackupTargetBookings() {
    const all = window._allBookings || [];
    const scope = backupScopeType ? backupScopeType.value : 'month';
    if (scope === 'year') {
      const yr = backupYearSelect ? backupYearSelect.value : String(new Date().getFullYear());
      return {
        label: yr,
        scopeDescription: `Year ${yr}`,
        items: all.filter(b => getBookingReservationDate(b).startsWith(yr + '-'))
      };
    }
    const ym = backupMonthInput ? backupMonthInput.value : defaultMonth;
    return {
      label: ym,
      scopeDescription: `Month ${ym}`,
      items: all.filter(b => getBookingReservationDate(b).startsWith(ym + '-'))
    };
  }

  function updateBackupPreview() {
    if (!backupPreviewText) return;
    const { scopeDescription, items } = getBackupTargetBookings();
    const approved = items.filter(b => b.status === 'Approved').length;
    const pending  = items.filter(b => b.status === 'Pending' || b.status === 'Pending Payment' || b.status === 'Payment Under Review').length;
    const rejected = items.filter(b => b.status === 'Rejected').length;
    backupPreviewText.innerHTML = `
      <div class="dm-preview-headline">
        <strong>${items.length}</strong> reservation(s) scheduled in <strong>${Utils.escapeHtml(scopeDescription)}</strong>
      </div>
      <div class="dm-kpi-chips">
        <span class="dm-kpi-chip dm-kpi-approved">Approved: <strong>${approved}</strong></span>
        <span class="dm-kpi-chip dm-kpi-pending">Pending / Review: <strong>${pending}</strong></span>
        <span class="dm-kpi-chip dm-kpi-rejected">Denied: <strong>${rejected}</strong></span>
      </div>
    `;
  }

  function formatEquipmentText(eq, otherEq) {
    if (window.ExcelReportBuilder && typeof window.ExcelReportBuilder.formatEquipmentCell === 'function') {
      return window.ExcelReportBuilder.formatEquipmentCell(eq, otherEq);
    }
    if (!Array.isArray(eq) || eq.length === 0) return otherEq ? `Other: ${otherEq}` : 'None';
    const base = eq.map(e => (typeof e === 'string' ? e : `${e.item} (x${e.qty})`)).join(', ');
    return otherEq ? `${base}, Other: ${otherEq}` : base;
  }

  function exportBookingsToExcel(items, periodLabel, scopeDescription = '') {
    const filename = `SIC_Bookings_Backup_${periodLabel}.xlsx`;
    if (window.ExcelReportBuilder && typeof window.ExcelReportBuilder.buildAndDownloadExcelWorkbook === 'function') {
      return window.ExcelReportBuilder.buildAndDownloadExcelWorkbook(items, {
        reportTitle:   `RESERVATION BACKUP ARCHIVE — ${(scopeDescription || periodLabel).toUpperCase()}`,
        periodLabel:   scopeDescription || periodLabel,
        filterSummary: 'Full Backup Export (All Statuses, Facilities & Vehicles)',
        sheetName:     `Backup_${periodLabel}`,
        filename:      filename
      });
    }

    if (typeof XLSX === 'undefined') {
      UiView.showToast('error', 'Error', 'Excel library (SheetJS) is not loaded.');
      return null;
    }

    const rows = items.map((b, idx) => {
      const isVeh = Utils.isVehicleBooking(b);
      const vList = Utils.formatVehicleList(b.vehicle);
      const primaryFacility = isVeh
        ? (vList ? `Vehicle — ${vList}` : 'Vehicle / Transportation')
        : (b.facility && b.classroom ? `${b.facility} (${b.classroom})` : (b.facility || '—'));

      return {
        'No.':                         idx + 1,
        'Reference ID':                b.referenceId || '',
        'Status':                      b.status || '',
        'User Type':                   b.userType || '',
        'Facility / Vehicle Reserved': primaryFacility,
        'Facility Requested':          isVeh ? (vList ? `Vehicle (${vList})` : 'Vehicle') : (b.facility || '—'),
        'Classroom':                   b.classroom || 'N/A',
        'Vehicle(s) Requested':        vList || 'N/A',
        'Destination':                 isVeh ? (b.destination || 'Specified in Purpose') : 'On-Campus',
        'Assigned Driver':             b.assignedDriverName || (isVeh ? 'Unassigned' : 'N/A'),
        'Driver Phone':                b.assignedDriverPhone || 'N/A',
        'Start Date':                  b.startDate || b.date || '',
        'End Date':                    b.endDate || b.startDate || b.date || '',
        'Start Time':                  b.startTime ? Utils.formatTime12(b.startTime) : '',
        'End Time':                    b.endTime ? Utils.formatTime12(b.endTime) : '',
        'Participants':                b.numPersons || '',
        'Requester Name':              Utils.getBookingRequesterName(b),
        'Department / Agency':         b.userType === 'External' ? (b.agencyName || b.agency || b.organization || '') : (b.parentDepartment || b.department || ''),
        'Office / School':             b.userType === 'External' ? (b.officeName || '') : (b.collegeSchool || b.department || ''),
        'Dean / Office Head':          b.officeHead || 'N/A',
        'Position / Designation':      b.position || '',
        'Contact Number':              b.contactNumber || '',
        'Email Address':               b.email || '',
        'Address':                     b.address || '',
        'Equipment Needed':            formatEquipmentText(b.equipment, b.otherEquipment),
        'Purpose of Activity':         b.purpose || '',
        'Other Considerations':        b.considerations || '',
        'Date Submitted':              b.dateSubmitted || toIsoStringSafe(b.createdAt)
      };
    });

    const wb = XLSX.utils.book_new();
    const ws = XLSX.utils.json_to_sheet(rows);
    XLSX.utils.book_append_sheet(wb, ws, `Backup_${periodLabel}`);
    XLSX.writeFile(wb, filename);
    return filename;
  }

  function exportBookingsToJson(items, periodLabel, scopeDescription) {
    const serialized = items.map(b => {
      const copy = { ...b };
      delete copy.id;
      delete copy.approvedPdfSig;
      // Exclude any embedded base64 receipt data to keep JSON lightweight
      delete copy.gcashReceipt;
      delete copy.receiptUrl;
      const legacyDocId = typeof b.legacyDocId === 'string' ? b.legacyDocId.trim() : '';
      if (legacyDocId) {
        copy._docId = legacyDocId;
      } else {
        delete copy._docId;
      }
      delete copy.legacyDocId;
      copy._createdAtIso = toIsoStringSafe(b.createdAt);
      if (b.receiptUploadedAt) {
        copy._receiptUploadedAtIso = toIsoStringSafe(b.receiptUploadedAt);
      }
      return copy;
    });

    const payload = {
      format:      'SIC_BOOKING_BACKUP_V1',
      scope:       scopeDescription,
      period:      periodLabel,
      exportedAt:  new Date().toISOString(),
      exportedBy:  (window.Session && Session.profile && Session.profile.email) || '',
      count:       serialized.length,
      bookings:    serialized
    };

    const blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json' });
    const url  = URL.createObjectURL(blob);
    const a    = document.createElement('a');
    const filename = `SIC_Bookings_Backup_${periodLabel}.json`;
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    return filename;
  }

  if (backupScopeType) {
    backupScopeType.addEventListener('change', () => {
      const isYear = backupScopeType.value === 'year';
      if (backupMonthGroup) backupMonthGroup.style.display = isYear ? 'none' : '';
      if (backupYearGroup)  backupYearGroup.style.display  = isYear ? '' : 'none';
      updateBackupPreview();
    });
  }
  if (backupMonthInput) backupMonthInput.addEventListener('change', updateBackupPreview);
  if (backupYearSelect) backupYearSelect.addEventListener('change', updateBackupPreview);

  if (downloadBackupExcelBtn) {
    downloadBackupExcelBtn.addEventListener('click', async () => {
      if (!Session.requireAdmin('backup bookings')) return;
      const { label, scopeDescription, items } = getBackupTargetBookings();
      if (items.length === 0) {
        UiView.showToast('warning', 'No Bookings Found', `No bookings scheduled in ${scopeDescription}.`);
        return;
      }
      const filename = exportBookingsToExcel(items, label, scopeDescription);
      if (filename && window.ActivityLogModel) {
        await ActivityLogModel.log('BOOKING_BACKUP', 'Data', {
          targetId:    label,
          targetLabel: filename,
          details:     { scope: scopeDescription, format: 'Excel (.xlsx)', count: items.length }
        });
        UiView.showToast('success', 'Excel Backup Downloaded', `Saved ${filename} (${items.length} bookings).`);
      }
    });
  }

  if (downloadBackupJsonBtn) {
    downloadBackupJsonBtn.addEventListener('click', async () => {
      if (!Session.requireAdmin('backup bookings')) return;
      const { label, scopeDescription, items } = getBackupTargetBookings();
      if (items.length === 0) {
        UiView.showToast('warning', 'No Bookings Found', `No bookings scheduled in ${scopeDescription}.`);
        return;
      }
      const filename = exportBookingsToJson(items, label, scopeDescription);
      if (filename && window.ActivityLogModel) {
        await ActivityLogModel.log('BOOKING_BACKUP', 'Data', {
          targetId:    label,
          targetLabel: filename,
          details:     { scope: scopeDescription, format: 'JSON (.json)', count: items.length }
        });
        UiView.showToast('success', 'JSON Backup Downloaded', `Saved ${filename} (${items.length} bookings).`);
      }
    });
  }

  // ---- Full-System Automatic Backups & Restore Helpers ----
  function formatBytes(bytes) {
    const n = Number(bytes);
    if (!Number.isFinite(n) || n <= 0) return '0 B';
    const units = ['B', 'KB', 'MB', 'GB'];
    let val = n;
    let idx = 0;
    while (val >= 1024 && idx < units.length - 1) {
      val /= 1024;
      idx++;
    }
    const decimals = idx === 0 ? 0 : (val >= 10 ? 1 : 2);
    return `${parseFloat(val.toFixed(decimals))} ${units[idx]}`;
  }

  function formatDateTimePht(isoStr) {
    if (!isoStr) return '—';
    const d = new Date(isoStr);
    if (Number.isNaN(d.getTime())) return String(isoStr);
    try {
      return d.toLocaleString('en-PH', {
        timeZone: 'Asia/Manila',
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit'
      }) + ' PHT';
    } catch (_) {
      return d.toLocaleString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit'
      });
    }
  }

  function formatTriggerLabel(trigger) {
    const t = String(trigger || '').trim().toLowerCase();
    if (t === 'auto') return 'Auto';
    if (t === 'pre-restore') return 'Pre-Restore';
    return 'Manual';
  }

  function getTriggerBadgeClass(trigger) {
    const t = String(trigger || '').trim().toLowerCase();
    if (t === 'auto') return 'dm-trigger-auto';
    if (t === 'pre-restore') return 'dm-trigger-pre-restore';
    return 'dm-trigger-manual';
  }

  function summarizeTableGroups(tables) {
    const t = tables && typeof tables === 'object' ? tables : {};
    const num = (key) => Number(t[key]) || 0;
    return {
      users:      num('users') + num('requester_profiles'),
      catalog:    num('facilities') + num('facility_images') + num('classrooms') + num('vehicles') + num('drivers') + num('departments') + num('equipments'),
      bookings:   num('bookings'),
      bookingAll: num('bookings') + num('booking_vehicles') + num('booking_equipments'),
      logsConfig: num('settings') + num('activity_logs')
    };
  }

  function resetRestoreDropzoneState() {
    parsedRestoreItems = [];
    restoreFileMode = 'none';
    selectedZipFile = null;
    inspectedZipPreview = null;
    if (restoreJsonFileInput) restoreJsonFileInput.value = '';
    if (restoreJsonFileNameLbl) restoreJsonFileNameLbl.textContent = 'No backup file selected';
    if (restoreJsonDropzone) restoreJsonDropzone.classList.remove('has-file');
    if (restorePreviewBox) {
      restorePreviewBox.style.display = 'none';
      restorePreviewBox.innerHTML = '';
    }
    if (confirmRestoreJsonBtn) {
      confirmRestoreJsonBtn.innerHTML = 'Restore Bookings';
      confirmRestoreJsonBtn.classList.remove('loading');
      confirmRestoreJsonBtn.disabled = true;
    }
  }

  function renderSystemBackupStatusAndMeta(config, nextScheduledAt, stats) {
    const cfg = config || {};
    const st  = stats || { totalCount: 0, totalBytes: 0, autoCount: 0, manualCount: 0, preRestoreCount: 0 };
    const isEnabled = Boolean(cfg.enabled);

    if (sysBackupStatusBadge) {
      sysBackupStatusBadge.className = 'status-badge ' + (isEnabled ? 'approved' : 'pending');
      sysBackupStatusBadge.innerHTML = `<span class="status-dot"></span> ${isEnabled ? 'Auto-Backup: Active' : 'Auto-Backup: Paused'}`;
    }

    if (sysBackupMetaStrip) {
      const lastBackupText = cfg.lastBackupAt
        ? `${formatDateTimePht(cfg.lastBackupAt)} (${formatTriggerLabel(cfg.lastBackupTrigger)})`
        : 'No backups created yet';
      const nextRunText = isEnabled
        ? (nextScheduledAt ? formatDateTimePht(nextScheduledAt) : 'Scheduled')
        : 'Paused (Manual Only)';
      const storageText = `${formatBytes(st.totalBytes || 0)} across ${Number(st.totalCount || 0)} archive(s)`;
      const breakdownText = `Auto: ${Number(st.autoCount || 0)} · Manual: ${Number(st.manualCount || 0)} · Pre-Restore: ${Number(st.preRestoreCount || 0)}`;

      let errorHtml = '';
      if (cfg.lastAutoStatus === 'failed' && cfg.lastAutoError) {
        const failedAt = cfg.lastAutoAttemptAt ? ` (${formatDateTimePht(cfg.lastAutoAttemptAt)})` : '';
        errorHtml = `<div class="dm-meta-error">Last automatic backup failed${Utils.escapeHtml(failedAt)}: ${Utils.escapeHtml(cfg.lastAutoError)}</div>`;
      }

      sysBackupMetaStrip.innerHTML = `
        <div class="dm-meta-grid">
          <div class="dm-meta-item">
            <span class="dm-meta-label">Last Backup</span>
            <span class="dm-meta-value">${Utils.escapeHtml(lastBackupText)}</span>
          </div>
          <div class="dm-meta-item">
            <span class="dm-meta-label">Next Scheduled Auto Run</span>
            <span class="dm-meta-value">${Utils.escapeHtml(nextRunText)}</span>
          </div>
          <div class="dm-meta-item">
            <span class="dm-meta-label">Total Storage Used</span>
            <span class="dm-meta-value">${Utils.escapeHtml(storageText)}</span>
            <span class="dm-meta-sub">${Utils.escapeHtml(breakdownText)}</span>
          </div>
        </div>
        ${errorHtml}
      `;
    }
  }

  function renderSystemBackupsTable(backups) {
    const list = Array.isArray(backups) ? backups : [];
    if (sysBackupCountBadge) {
      sysBackupCountBadge.textContent = `${list.length} archive${list.length === 1 ? '' : 's'}`;
    }
    if (!systemBackupsTableBody) return;

    if (list.length === 0) {
      systemBackupsTableBody.innerHTML = '<tr><td colspan="5" style="text-align:center; color:var(--gray-400); padding:18px;">No full-system backups saved yet. Click <strong>Run Full Backup Now</strong> to create your first snapshot.</td></tr>';
      return;
    }

    systemBackupsTableBody.innerHTML = list.map(b => {
      const safeFilename = Utils.escapeHtml(b.filename || '');
      const createdText  = Utils.escapeHtml(formatDateTimePht(b.createdAt));
      const actorText    = b.createdBy ? ` &bull; ${Utils.escapeHtml(b.createdBy)}` : '';
      const triggerLabel = Utils.escapeHtml(formatTriggerLabel(b.trigger));
      const triggerClass = getTriggerBadgeClass(b.trigger);
      const totalRecords = Number(b.totalRecords || 0);
      const filesObj     = b.files || {};
      const totalFiles   = (Number(filesObj.publicCount) || 0) + (Number(filesObj.privateCount) || 0);
      const contentsText = `${totalRecords} record${totalRecords === 1 ? '' : 's'} &middot; ${totalFiles} file${totalFiles === 1 ? '' : 's'}`;
      const sizeText     = Utils.escapeHtml(formatBytes(b.sizeBytes || 0));

      return `
        <tr>
          <td>
            <div class="dm-backup-filename">${safeFilename}</div>
            <div class="dm-backup-subtext">${createdText}${actorText}</div>
          </td>
          <td>
            <span class="dm-trigger-badge ${triggerClass}">${triggerLabel}</span>
          </td>
          <td style="font-variant-numeric:tabular-nums; white-space:nowrap;">${contentsText}</td>
          <td style="font-variant-numeric:tabular-nums; white-space:nowrap;">${sizeText}</td>
          <td>
            <div class="dm-table-actions">
              <button type="button" class="dm-row-btn dm-row-btn--download" data-action="download" data-filename="${safeFilename}">Download</button>
              <button type="button" class="dm-row-btn dm-row-btn--restore" data-action="restore" data-filename="${safeFilename}">Restore</button>
              <button type="button" class="dm-row-btn dm-row-btn--delete" data-action="delete" data-filename="${safeFilename}">Delete</button>
            </div>
          </td>
        </tr>
      `;
    }).join('');
  }

  function applySystemBackupsResponse(res, { syncInputs = false } = {}) {
    if (!res || typeof res !== 'object') return;
    const cfg = res.config || {};
    const stats = res.stats || {};
    lastSystemConfig = cfg;
    lastSystemStats  = stats;

    if (res.serverLimits && Number(res.serverLimits.maxUploadBytes) > 0) {
      systemMaxUploadBytes = Number(res.serverLimits.maxUploadBytes);
    }
    if (restoreMaxUploadHint) {
      restoreMaxUploadHint.textContent = `max ${formatBytes(systemMaxUploadBytes)}`;
    }

    if (syncInputs || !scheduleFormDirty) {
      if (sysBackupEnabledSelect)   sysBackupEnabledSelect.value   = cfg.enabled ? '1' : '0';
      if (sysBackupFrequencySelect) sysBackupFrequencySelect.value = cfg.frequency || 'daily';
      if (sysBackupHourSelect)      sysBackupHourSelect.value      = String(Number.isFinite(Number(cfg.runHour)) ? Number(cfg.runHour) : 2);
      if (sysBackupRetentionInput)  sysBackupRetentionInput.value  = String(Number.isFinite(Number(cfg.retentionCount)) ? Number(cfg.retentionCount) : 14);
      scheduleFormDirty = false;
    }

    renderSystemBackupStatusAndMeta(cfg, res.nextScheduledAt || null, stats);
    renderSystemBackupsTable(res.backups || []);
  }

  async function loadSystemBackups({ force = false, syncInputs = false } = {}) {
    if (!window.BackupModel || typeof BackupModel.list !== 'function') return;
    if (window.Session && typeof Session.isAdmin === 'function' && !Session.isAdmin()) return;

    const nowMs = Date.now();
    if (!force && lastSystemBackupsLoadedAt > 0 && (nowMs - lastSystemBackupsLoadedAt) < 25000) {
      return;
    }
    if (systemBackupsInFlight) {
      return systemBackupsInFlight;
    }

    systemBackupsInFlight = (async () => {
      try {
        const res = await BackupModel.list();
        lastSystemBackupsLoadedAt = Date.now();
        applySystemBackupsResponse(res, { syncInputs: Boolean(syncInputs) });
      } catch (err) {
        Logger.warn(LAYER, 'Could not load system backups:', err);
        if (sysBackupMetaStrip && lastSystemBackupsLoadedAt === 0) {
          sysBackupMetaStrip.innerHTML = `<span style="color:var(--danger); font-weight:600;">Could not load system backup status: ${Utils.escapeHtml(err && err.message ? err.message : 'Request failed.')}</span>`;
        }
        if (systemBackupsTableBody && lastSystemBackupsLoadedAt === 0) {
          systemBackupsTableBody.innerHTML = '<tr><td colspan="5" style="text-align:center; color:var(--gray-400); padding:18px;">Unable to load saved backups.</td></tr>';
        }
      } finally {
        systemBackupsInFlight = null;
      }
    })();

    return systemBackupsInFlight;
  }

  [sysBackupEnabledSelect, sysBackupFrequencySelect, sysBackupHourSelect, sysBackupRetentionInput].forEach(el => {
    if (!el) return;
    el.addEventListener('change', () => { scheduleFormDirty = true; });
    el.addEventListener('input', () => { scheduleFormDirty = true; });
  });

  if (saveSystemBackupSettingsBtn) {
    saveSystemBackupSettingsBtn.addEventListener('click', async () => {
      if (!Session.requireAdmin('update automatic backup settings')) return;
      if (!window.BackupModel) return;

      const enabled        = sysBackupEnabledSelect ? sysBackupEnabledSelect.value === '1' : true;
      const frequency      = sysBackupFrequencySelect ? String(sysBackupFrequencySelect.value || 'daily') : 'daily';
      const runHour        = sysBackupHourSelect ? parseInt(sysBackupHourSelect.value, 10) : 2;
      const retentionCount = sysBackupRetentionInput ? parseInt(sysBackupRetentionInput.value, 10) : 14;

      if (!Number.isInteger(runHour) || runHour < 0 || runHour > 23) {
        UiView.showToast('warning', 'Invalid Run Hour', 'Run Time must be between 12:00 AM and 11:00 PM.');
        if (sysBackupHourSelect) sysBackupHourSelect.focus();
        return;
      }

      if (!Number.isInteger(retentionCount) || retentionCount < 1 || retentionCount > 90) {
        UiView.showToast('warning', 'Invalid Retention Limit', 'Keep Auto Backups must be a whole number between 1 and 90.');
        if (sysBackupRetentionInput) sysBackupRetentionInput.focus();
        return;
      }

      saveSystemBackupSettingsBtn.innerHTML = '<span class="spinner dark"></span> Saving...';
      saveSystemBackupSettingsBtn.classList.add('loading');
      saveSystemBackupSettingsBtn.disabled = true;

      try {
        const res = await BackupModel.saveSettings({ enabled, frequency, runHour, retentionCount });
        scheduleFormDirty = false;
        if (res && res.config) {
          lastSystemConfig = res.config;
          renderSystemBackupStatusAndMeta(res.config, res.nextScheduledAt || null, lastSystemStats);
        }
        UiView.showToast(
          'success',
          'Schedule Saved',
          enabled
            ? `Automatic ${frequency} backups scheduled at ${sysBackupHourSelect ? sysBackupHourSelect.options[sysBackupHourSelect.selectedIndex].text : runHour + ':00'} (keep ${retentionCount}).`
            : 'Automatic backups paused. Manual backups remain enabled.'
        );
        await loadSystemBackups({ force: true, syncInputs: true });
      } catch (err) {
        UiView.showToast('error', 'Save Failed', (err && err.message) || 'Could not save automatic backup settings.');
      } finally {
        saveSystemBackupSettingsBtn.innerHTML = 'Save Schedule';
        saveSystemBackupSettingsBtn.classList.remove('loading');
        saveSystemBackupSettingsBtn.disabled = false;
      }
    });
  }

  if (runSystemBackupNowBtn) {
    runSystemBackupNowBtn.addEventListener('click', async () => {
      if (!Session.requireAdmin('run a full-system backup')) return;
      if (!window.BackupModel) return;

      runSystemBackupNowBtn.innerHTML = '<span class="spinner"></span> Backing Up...';
      runSystemBackupNowBtn.classList.add('loading');
      runSystemBackupNowBtn.disabled = true;

      try {
        const res = await BackupModel.runNow();
        const created = res && res.backup ? res.backup : {};
        const filesCount = (Number(created.files && created.files.publicCount) || 0) + (Number(created.files && created.files.privateCount) || 0);
        UiView.showToast(
          'success',
          'Full Backup Created',
          `Saved ${created.filename || 'system backup'} (${Number(created.totalRecords || 0)} records, ${filesCount} files).`
        );
        await loadSystemBackups({ force: true, syncInputs: false });
      } catch (err) {
        const toastType = err && err.status === 409 ? 'warning' : 'error';
        UiView.showToast(toastType, err && err.status === 409 ? 'Backup In Progress' : 'Backup Failed', (err && err.message) || 'Could not create full-system backup.');
      } finally {
        runSystemBackupNowBtn.innerHTML = 'Run Full Backup Now';
        runSystemBackupNowBtn.classList.remove('loading');
        runSystemBackupNowBtn.disabled = false;
      }
    });
  }

  function openSystemRestoreModal(payload) {
    if (!systemRestoreModal || !payload || !payload.preview) return;
    pendingSystemRestore = payload;

    const preview  = payload.preview;
    const manifest = preview.manifest || {};
    const groups   = summarizeTableGroups(preview.tables);
    const files    = preview.files || {};
    const pubFiles = Number(files.publicCount) || 0;
    const prvFiles = Number(files.privateCount) || 0;
    const totFiles = pubFiles + prvFiles;

    if (sysRestoreSummaryBox) {
      const sourceName = preview.filename || payload.filename || 'Uploaded Archive';
      const createdAtStr = manifest.createdAt ? formatDateTimePht(manifest.createdAt) : 'Unknown';
      const triggerStr = manifest.trigger ? formatTriggerLabel(manifest.trigger) : 'Snapshot';
      const sizeStr = formatBytes(preview.sizeBytes || 0);

      sysRestoreSummaryBox.innerHTML = `
        <div class="detail-row">
          <span class="detail-label">Source File</span>
          <span class="detail-value" style="font-family:var(--font-mono); font-size:0.8rem; word-break:break-all;">${Utils.escapeHtml(sourceName)}</span>
        </div>
        <div class="detail-row">
          <span class="detail-label">Backup Timestamp</span>
          <span class="detail-value">${Utils.escapeHtml(createdAtStr)} (${Utils.escapeHtml(triggerStr)})</span>
        </div>
        <div class="detail-row">
          <span class="detail-label">Total Records</span>
          <span class="detail-value">${Number(preview.totalRecords || 0)} rows (${Utils.escapeHtml(sizeStr)})</span>
        </div>
        <div class="detail-row">
          <span class="detail-label">Database Breakdown</span>
          <span class="detail-value">Users: ${groups.users} &middot; Catalog: ${groups.catalog} &middot; Bookings: ${groups.bookings} &middot; Settings/Logs: ${groups.logsConfig}</span>
        </div>
        <div class="detail-row">
          <span class="detail-label">Uploaded Files</span>
          <span class="detail-value">${totFiles} file(s) (${pubFiles} photos, ${prvFiles} receipts/LOIs)</span>
        </div>
      `;
    }

    if (sysRestoreConfirmInput) sysRestoreConfirmInput.value = '';
    if (sysRestorePasswordInput) sysRestorePasswordInput.value = '';
    if (window.Utils && typeof Utils.resetPasswordToggles === 'function') {
      Utils.resetPasswordToggles(systemRestoreModal);
    }
    if (sysRestoreError) {
      sysRestoreError.textContent = '';
      sysRestoreError.style.display = 'none';
    }
    if (sysRestoreSubmitBtn) {
      sysRestoreSubmitBtn.innerHTML = 'Restore Full System';
      sysRestoreSubmitBtn.classList.remove('loading');
      sysRestoreSubmitBtn.disabled = false;
    }
    if (sysRestoreCancelBtn) sysRestoreCancelBtn.disabled = false;

    systemRestoreModal.classList.add('visible');
    setTimeout(() => {
      try { if (sysRestoreConfirmInput) sysRestoreConfirmInput.focus(); } catch (_) {}
    }, 50);
  }

  function closeSystemRestoreModal() {
    if (isRestoringSystem) return;
    if (systemRestoreModal) systemRestoreModal.classList.remove('visible');
    pendingSystemRestore = null;
    if (sysRestoreConfirmInput) sysRestoreConfirmInput.value = '';
    if (sysRestorePasswordInput) sysRestorePasswordInput.value = '';
    if (window.Utils && typeof Utils.resetPasswordToggles === 'function') {
      Utils.resetPasswordToggles(systemRestoreModal);
    }
    if (sysRestoreError) {
      sysRestoreError.textContent = '';
      sysRestoreError.style.display = 'none';
    }
  }

  if (sysRestoreCancelBtn) {
    sysRestoreCancelBtn.addEventListener('click', closeSystemRestoreModal);
  }
  if (systemRestoreModal) {
    systemRestoreModal.addEventListener('click', (e) => {
      if (e.target === systemRestoreModal) closeSystemRestoreModal();
    });
  }
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && systemRestoreModal && systemRestoreModal.classList.contains('visible')) {
      closeSystemRestoreModal();
    }
  });

  if (systemRestoreForm) {
    systemRestoreForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!pendingSystemRestore || isRestoringSystem) return;
      if (!Session.requireAdmin('restore the full system')) return;
      if (!window.BackupModel) return;

      const phrase = (sysRestoreConfirmInput ? sysRestoreConfirmInput.value : '').trim().toUpperCase();
      if (phrase !== 'RESTORE SYSTEM') {
        if (sysRestoreError) {
          sysRestoreError.textContent = 'Please type RESTORE SYSTEM to confirm system restore.';
          sysRestoreError.style.display = 'block';
        }
        if (sysRestoreConfirmInput) sysRestoreConfirmInput.focus();
        return;
      }

      const password = sysRestorePasswordInput ? sysRestorePasswordInput.value : '';
      if (!password) {
        if (sysRestoreError) {
          sysRestoreError.textContent = 'Please enter your current Administrator password.';
          sysRestoreError.style.display = 'block';
        }
        if (sysRestorePasswordInput) sysRestorePasswordInput.focus();
        return;
      }

      isRestoringSystem = true;
      if (sysRestoreError) {
        sysRestoreError.textContent = '';
        sysRestoreError.style.display = 'none';
      }
      if (sysRestoreCancelBtn) sysRestoreCancelBtn.disabled = true;
      if (sysRestoreSubmitBtn) {
        sysRestoreSubmitBtn.innerHTML = '<span class="spinner"></span> Restoring System...';
        sysRestoreSubmitBtn.classList.add('loading');
        sysRestoreSubmitBtn.disabled = true;
      }

      try {
        const res = await BackupModel.restore({
          file: pendingSystemRestore.mode === 'upload' ? pendingSystemRestore.file : null,
          filename: pendingSystemRestore.mode === 'saved' ? pendingSystemRestore.filename : '',
          password,
          confirmation: 'RESTORE SYSTEM'
        });

        isRestoringSystem = false;
        closeSystemRestoreModal();
        resetRestoreDropzoneState();

        if (res && res.currentAdminPreserved === false) {
          if (window.Session && typeof Session.clear === 'function') {
            Session.clear();
          }
          UiView.showToast('info', 'System Restored', 'System restored — please sign in again.');
          setTimeout(() => {
            window.location.href = window.ApiClient ? ApiClient.url('admin.html') : 'admin.html';
          }, 1000);
          return;
        }

        const preFile = (res && res.preRestoreFile) ? res.preRestoreFile : 'pre-restore backup';
        UiView.showToast(
          'success',
          'System Restored',
          `Full system restored (${Number(res && res.totalRecords) || 0} records). Pre-restore snapshot saved as ${preFile}.`
        );
        if (window.ApiClient && typeof ApiClient.invalidate === 'function') {
          ApiClient.invalidate([
            'bookings-all', 'public-schedule', 'facilities', 'classrooms',
            'vehicles', 'drivers', 'departments', 'equipments',
            'users', 'staff-profile', 'settings-system', 'settings-bookingId', 'settings-signatories'
          ]);
        }
        setTimeout(() => window.location.reload(), 1200);
      } catch (err) {
        isRestoringSystem = false;
        if (sysRestoreError) {
          const baseMsg = (err && err.message) || 'System restore failed. Please check your password and archive.';
          const preRestoreFile = err && err.data && typeof err.data.preRestoreFile === 'string'
            ? err.data.preRestoreFile.trim()
            : '';
          sysRestoreError.textContent = preRestoreFile && !baseMsg.includes(preRestoreFile)
            ? `${baseMsg} Safety backup: ${preRestoreFile}`
            : baseMsg;
          sysRestoreError.style.display = 'block';
        }
      } finally {
        if (sysRestoreCancelBtn) sysRestoreCancelBtn.disabled = false;
        if (sysRestoreSubmitBtn) {
          sysRestoreSubmitBtn.innerHTML = 'Restore Full System';
          sysRestoreSubmitBtn.classList.remove('loading');
          sysRestoreSubmitBtn.disabled = false;
        }
      }
    });
  }

  if (systemBackupsTableBody) {
    systemBackupsTableBody.addEventListener('click', async (e) => {
      const btn = e.target.closest('button[data-action]');
      if (!btn) return;
      const action   = btn.getAttribute('data-action') || '';
      const filename = btn.getAttribute('data-filename') || '';
      if (!filename || !window.BackupModel) return;
      if (!Session.requireAdmin('manage full-system backups')) return;

      if (action === 'download') {
        window.location.assign(BackupModel.downloadUrl(filename));
        return;
      }

      if (action === 'restore') {
        btn.disabled = true;
        try {
          const res = await BackupModel.inspectSaved(filename);
          if (!res || !res.preview) {
            throw new Error('Could not verify backup snapshot.');
          }
          openSystemRestoreModal({
            mode: 'saved',
            filename,
            preview: res.preview
          });
        } catch (err) {
          UiView.showToast('error', 'Verification Failed', (err && err.message) || 'Could not inspect saved backup archive.');
        } finally {
          btn.disabled = false;
        }
        return;
      }

      if (action === 'delete') {
        const pwd = (window.UiView && typeof UiView.promptPassword === 'function')
          ? await UiView.promptPassword('delete backup ' + filename)
          : null;
        if (!pwd) return;

        btn.disabled = true;
        try {
          await BackupModel.remove(filename, pwd);
          UiView.showToast('success', 'Backup Deleted', `Deleted ${filename} from private server storage.`);
          await loadSystemBackups({ force: true, syncInputs: false });
        } catch (err) {
          UiView.showToast('error', 'Delete Failed', (err && err.message) || 'Could not delete backup archive.');
        } finally {
          btn.disabled = false;
        }
      }
    });
  }

  // ---- Restore from Backup File (.zip Full-System OR Legacy .json Bookings) ----
  const MAX_BACKUP_JSON_BYTES = 10 * 1024 * 1024; // 10 MB limit for legacy JSON

  if (restoreJsonFileInput) {
    restoreJsonFileInput.addEventListener('change', async (e) => {
      const file = e.target.files && e.target.files[0];
      parsedRestoreItems = [];
      selectedZipFile = null;
      inspectedZipPreview = null;
      restoreFileMode = 'none';
      if (confirmRestoreJsonBtn) {
        confirmRestoreJsonBtn.disabled = true;
        confirmRestoreJsonBtn.textContent = 'Restore Bookings';
      }

      if (!file) {
        if (restoreJsonFileNameLbl) restoreJsonFileNameLbl.textContent = 'No backup file selected';
        if (restoreJsonDropzone) restoreJsonDropzone.classList.remove('has-file');
        if (restorePreviewBox) restorePreviewBox.style.display = 'none';
        return;
      }

      if (restoreJsonFileNameLbl) restoreJsonFileNameLbl.textContent = file.name;
      if (restoreJsonDropzone) restoreJsonDropzone.classList.add('has-file');

      const lowerName = String(file.name || '').toLowerCase();
      if (lowerName.endsWith('.zip')) {
        restoreFileMode = 'zip';
        if (confirmRestoreJsonBtn) confirmRestoreJsonBtn.textContent = 'Restore Full System\u2026';

        if (file.size > systemMaxUploadBytes) {
          if (restorePreviewBox) {
            restorePreviewBox.style.display = 'block';
            restorePreviewBox.innerHTML = `<span style="color:var(--danger); font-weight:600;">Backup file exceeds maximum upload size (${Utils.escapeHtml(formatBytes(systemMaxUploadBytes))}).</span>`;
          }
          return;
        }

        if (restorePreviewBox) {
          restorePreviewBox.style.display = 'block';
          restorePreviewBox.innerHTML = '<span class="spinner dark" style="width:14px; height:14px; vertical-align:middle; margin-right:6px;"></span> Verifying full-system archive integrity&hellip;';
        }

        try {
          if (!window.BackupModel) throw new Error('BackupModel is not loaded.');
          const res = await BackupModel.inspectFile(file);
          if (restoreJsonFileInput.files && restoreJsonFileInput.files[0] !== file) return;

          const preview = res && res.preview;
          if (!preview) throw new Error('Invalid inspection response from server.');

          selectedZipFile = file;
          inspectedZipPreview = preview;
          const manifest = preview.manifest || {};
          const groups   = summarizeTableGroups(preview.tables);
          const filesObj = preview.files || {};
          const totalFiles = (Number(filesObj.publicCount) || 0) + (Number(filesObj.privateCount) || 0);
          const createdStr = manifest.createdAt ? formatDateTimePht(manifest.createdAt) : 'Unknown timestamp';

          if (restorePreviewBox) {
            restorePreviewBox.style.display = 'block';
            restorePreviewBox.innerHTML = `
              <div class="dm-preview-headline"><strong>Full-System Archive Verified:</strong> ${Utils.escapeHtml(preview.filename || file.name)}</div>
              <div class="dm-callout-sub" style="margin-top:0; margin-bottom:8px;">Snapshot from ${Utils.escapeHtml(createdStr)} &bull; ${Utils.escapeHtml(formatBytes(preview.sizeBytes || file.size))}</div>
              <div class="dm-kpi-chips">
                <span class="dm-kpi-chip">Total Records: <strong>${Number(preview.totalRecords || 0)}</strong></span>
                <span class="dm-kpi-chip dm-kpi-approved">Bookings: <strong>${groups.bookings}</strong></span>
                <span class="dm-kpi-chip">Users: <strong>${groups.users}</strong></span>
                <span class="dm-kpi-chip">Catalog: <strong>${groups.catalog}</strong></span>
                <span class="dm-kpi-chip dm-kpi-pending">Uploaded Files: <strong>${totalFiles}</strong></span>
              </div>
            `;
          }
          if (confirmRestoreJsonBtn) confirmRestoreJsonBtn.disabled = false;
        } catch (err) {
          if (restoreJsonFileInput.files && restoreJsonFileInput.files[0] !== file) return;
          Logger.warn(LAYER, 'Invalid backup ZIP file:', err);
          if (restorePreviewBox) {
            restorePreviewBox.style.display = 'block';
            restorePreviewBox.innerHTML = `<span style="color:var(--danger); font-weight:600;">${Utils.escapeHtml((err && err.message) || 'Invalid or corrupted .zip backup archive.')}</span>`;
          }
          if (confirmRestoreJsonBtn) confirmRestoreJsonBtn.disabled = true;
        }
        return;
      }

      if (!lowerName.endsWith('.json')) {
        if (restorePreviewBox) {
          restorePreviewBox.style.display = 'block';
          restorePreviewBox.innerHTML = '<span style="color:var(--danger); font-weight:600;">Unsupported file type. Please choose a full-system <code>.zip</code> archive or legacy <code>.json</code> backup file.</span>';
        }
        return;
      }

      restoreFileMode = 'json';
      if (file.size > MAX_BACKUP_JSON_BYTES) {
        if (restorePreviewBox) {
          restorePreviewBox.style.display = 'block';
          restorePreviewBox.innerHTML = `<span style="color:var(--danger); font-weight:600;">Backup file is too large (max 10 MB).</span>`;
        }
        return;
      }

      const reader = new FileReader();
      reader.onload = () => {
        try {
          const parsed = JSON.parse(String(reader.result || '{}'));
          const items = Array.isArray(parsed) ? parsed : (Array.isArray(parsed.bookings) ? parsed.bookings : null);
          if (!items) {
            throw new Error('Invalid backup file format.');
          }

          parsedRestoreItems = items;
          const existing = window._allBookings || [];
          const seenLegacyIds = new Set(
            existing
              .map(b => (b && typeof b.legacyDocId === 'string' ? b.legacyDocId.trim() : ''))
              .filter(Boolean)
          );
          const seenRefs = new Set(
            existing
              .map(b => (b && b.referenceId ? String(b.referenceId).trim().toUpperCase() : ''))
              .filter(Boolean)
          );
          const isPureNumericId = (val) => /^\d+$/.test(val);

          let duplicateCount = 0;
          items.forEach(item => {
            if (!item || typeof item !== 'object') {
              duplicateCount++;
              return;
            }
            const rawLegacyId = String(item._docId || item.legacyDocId || '').trim();
            const legacyId = (rawLegacyId && !isPureNumericId(rawLegacyId)) ? rawLegacyId : '';
            const ref = item.referenceId ? String(item.referenceId).trim().toUpperCase() : '';
            if ((legacyId && seenLegacyIds.has(legacyId)) || (ref && seenRefs.has(ref))) {
              duplicateCount++;
              return;
            }
            if (legacyId) seenLegacyIds.add(legacyId);
            if (ref) seenRefs.add(ref);
          });

          const newCount = items.length - duplicateCount;
          if (restorePreviewBox) {
            restorePreviewBox.style.display = 'block';
            restorePreviewBox.innerHTML = `
              <div class="dm-preview-headline"><strong>Archive Verified:</strong> ${Utils.escapeHtml(file.name)}</div>
              <div class="dm-kpi-chips">
                <span class="dm-kpi-chip">Total in File: <strong>${items.length}</strong></span>
                <span class="dm-kpi-chip dm-kpi-approved">Ready to Restore: <strong>${newCount}</strong></span>
                <span class="dm-kpi-chip dm-kpi-pending">Skipped (Existing): <strong>${duplicateCount}</strong></span>
              </div>
            `;
          }
          if (confirmRestoreJsonBtn) confirmRestoreJsonBtn.disabled = (newCount === 0);
        } catch (err) {
          Logger.warn(LAYER, 'Invalid backup JSON file:', err);
          if (restorePreviewBox) {
            restorePreviewBox.style.display = 'block';
            restorePreviewBox.innerHTML = `<span style="color:var(--danger); font-weight:600;">Invalid backup JSON file. Please select a valid SIC_Bookings_Backup_*.json file.</span>`;
          }
        }
      };
      reader.readAsText(file);
    });
  }

  if (confirmRestoreJsonBtn) {
    confirmRestoreJsonBtn.addEventListener('click', async () => {
      if (!Session.requireAdmin('restore backups')) return;

      if (restoreFileMode === 'zip') {
        if (!selectedZipFile || !inspectedZipPreview) return;
        openSystemRestoreModal({
          mode: 'upload',
          file: selectedZipFile,
          filename: inspectedZipPreview.filename || selectedZipFile.name,
          preview: inspectedZipPreview
        });
        return;
      }

      if (!parsedRestoreItems || parsedRestoreItems.length === 0) return;

      if (window.UiView && typeof UiView.requirePassword === 'function') {
        const verified = await UiView.requirePassword(`restore bookings from backup file (${parsedRestoreItems.length} record(s))`);
        if (!verified) return;
      } else if (!confirm(`Restore bookings from this backup file? Existing bookings will not be overwritten.`)) {
        return;
      }

      confirmRestoreJsonBtn.innerHTML = '<span class="spinner"></span> Restoring...';
      confirmRestoreJsonBtn.classList.add('loading');
      confirmRestoreJsonBtn.disabled = true;

      try {
        const { restoredCount, skippedCount } = await BookingModel.restoreMany(
          parsedRestoreItems,
          window._allBookings || []
        );

        if (window.ActivityLogModel) {
          await ActivityLogModel.log('BOOKING_RESTORE', 'Data', {
            targetId:    'restore',
            targetLabel: `Restored ${restoredCount} booking(s)`,
            details:     { restoredCount, skippedCount, totalInFile: parsedRestoreItems.length }
          });
        }

        UiView.showToast('success', 'Backup Restored', `Restored ${restoredCount} booking(s) (${skippedCount} existing skipped).`);
        resetRestoreDropzoneState();
      } catch (err) {
        Logger.error(LAYER, 'Restore backup error:', err);
        UiView.showToast('error', 'Restore Failed', err?.message || 'Failed to restore bookings from backup.');
      } finally {
        if (restoreFileMode === 'json') {
          confirmRestoreJsonBtn.innerHTML = 'Restore Bookings';
          confirmRestoreJsonBtn.classList.remove('loading');
          confirmRestoreJsonBtn.disabled = parsedRestoreItems.length === 0;
        }
      }
    });
  }

  // ---- Yearly Archiving (Past Years Only) & Restore ----
  function getPastArchiveYears() {
    const currentYear = new Date().getFullYear();
    const yearSet = new Set([currentYear - 1]);
    (window._allBookings || []).forEach(b => {
      if (!b || b.archived === true) return;
      const d = getBookingReservationDate(b);
      if (d.length >= 4) {
        const y = parseInt(d.slice(0, 4), 10);
        if (Number.isFinite(y) && y < currentYear) yearSet.add(y);
      }
    });
    return Array.from(yearSet).sort((a, b) => b - a);
  }

  function populateArchiveYearSelectors() {
    const currentYear = new Date().getFullYear();
    if (archiveYearSelect) {
      const prev = archiveYearSelect.value;
      const pastYears = getPastArchiveYears();
      archiveYearSelect.innerHTML = pastYears
        .map(y => `<option value="${y}">${y}</option>`)
        .join('');
      if (prev && pastYears.includes(Number(prev))) {
        archiveYearSelect.value = prev;
      }
    }

    if (restoreArchiveYearSelect) {
      const prevRestore = restoreArchiveYearSelect.value;
      const archivedYearSet = new Set();
      (window._allBookings || []).forEach(b => {
        if (!b || b.archived !== true) return;
        const yr = Number(b.archiveYear) || parseInt(getBookingReservationDate(b).slice(0, 4), 10);
        if (Number.isFinite(yr) && yr < currentYear + 5) archivedYearSet.add(yr);
      });
      const archivedYears = Array.from(archivedYearSet).sort((a, b) => b - a);
      if (archivedYears.length === 0) {
        restoreArchiveYearSelect.innerHTML = '<option value="">No archived years</option>';
        if (executeRestoreYearBtn) executeRestoreYearBtn.disabled = true;
      } else {
        restoreArchiveYearSelect.innerHTML = archivedYears
          .map(y => `<option value="${y}">${y}</option>`)
          .join('');
        if (prevRestore && archivedYears.includes(Number(prevRestore))) {
          restoreArchiveYearSelect.value = prevRestore;
        }
        if (executeRestoreYearBtn) executeRestoreYearBtn.disabled = false;
      }
    }
  }

  function getArchiveYearMatchingBookings() {
    const yr = archiveYearSelect ? String(archiveYearSelect.value || '') : '';
    const currentYear = new Date().getFullYear();
    if (!yr || Number(yr) >= currentYear) return [];
    return (window._allBookings || []).filter(b => {
      if (!b || b.archived === true) return false;
      const rDate = getBookingReservationDate(b);
      return rDate.startsWith(yr + '-');
    });
  }

  function getArchiveExpectedPhraseStr() {
    const yr = archiveYearSelect ? String(archiveYearSelect.value || (new Date().getFullYear() - 1)) : String(new Date().getFullYear() - 1);
    return `ARCHIVE ${yr}`;
  }

  function renderArchiveYearPreview() {
    const matching = getArchiveYearMatchingBookings();
    const phrase   = getArchiveExpectedPhraseStr();

    if (archiveYearExpectedPhrase) archiveYearExpectedPhrase.textContent = phrase;
    if (archiveYearCountBadge) {
      archiveYearCountBadge.textContent = `${matching.length} matching booking(s)`;
    }
    if (!archiveYearPreviewBody) return;

    if (matching.length === 0) {
      archiveYearPreviewBody.innerHTML = `<tr><td colspan="5" style="text-align:center; color:var(--gray-400); padding:16px;">No active bookings found for the selected past year.</td></tr>`;
      return;
    }

    const previewSlice = matching.slice(0, 15);
    let html = previewSlice.map(b => {
      const ref  = Utils.escapeHtml(b.referenceId || b.id);
      const name = Utils.escapeHtml(Utils.getBookingRequesterName(b));
      const loc  = Utils.escapeHtml(Utils.getBookingLocation(b));
      const date = Utils.escapeHtml(getBookingReservationDate(b));
      const st   = Utils.escapeHtml(Utils.formatStatusLabel(b.status));
      return `
        <tr>
          <td><strong style="color:var(--navy);">${ref}</strong></td>
          <td>${name}</td>
          <td>${loc}</td>
          <td>${date}</td>
          <td>${st}</td>
        </tr>
      `;
    }).join('');

    if (matching.length > previewSlice.length) {
      html += `<tr><td colspan="5" style="text-align:center; color:var(--gray-400); font-style:italic;">…and ${matching.length - previewSlice.length} more booking(s) in this year.</td></tr>`;
    }
    archiveYearPreviewBody.innerHTML = html;
  }

  function renderDeniedRetentionPreview() {
    const denied = (window._allBookings || []).filter(b => b && b.status === 'Rejected');
    if (deniedRetentionBadge) {
      deniedRetentionBadge.textContent = `${denied.length} denied booking(s)`;
    }
    if (!deniedRetentionBody) return;

    if (denied.length === 0) {
      deniedRetentionBody.innerHTML = `<tr><td colspan="5" style="text-align:center; color:var(--gray-400); padding:16px;">No denied bookings currently stored.</td></tr>`;
      return;
    }

    const THIRTY_DAYS_MS = 30 * 24 * 60 * 60 * 1000;
    const nowMs = Date.now();

    const getDeniedMs = (ts) => {
      if (!ts) return NaN;
      if (typeof ts.toMillis === 'function') return ts.toMillis();
      if (typeof ts === 'object' && typeof ts.seconds === 'number') return ts.seconds * 1000;
      const d = new Date(ts).getTime();
      return Number.isNaN(d) ? NaN : d;
    };

    deniedRetentionBody.innerHTML = denied.slice(0, 25).map(b => {
      const ref  = Utils.escapeHtml(b.referenceId || b.id);
      const name = Utils.escapeHtml(Utils.getBookingRequesterName(b));
      const loc  = Utils.escapeHtml(Utils.getBookingLocation(b));
      const dMs  = getDeniedMs(b.deniedAt);
      const deniedDateStr = Number.isNaN(dMs)
        ? 'Pending 30-day stamp'
        : new Date(dMs).toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
      let countdownHtml;
      if (Number.isNaN(dMs)) {
        countdownHtml = '<span style="color:var(--gray-400);">30 days (grace period)</span>';
      } else {
        const remMs = (dMs + THIRTY_DAYS_MS) - nowMs;
        if (remMs <= 0) {
          countdownHtml = '<strong style="color:var(--danger);">Expired (Ready to purge)</strong>';
        } else {
          const daysLeft = Math.ceil(remMs / (24 * 60 * 60 * 1000));
          countdownHtml = `<strong>${daysLeft} day${daysLeft === 1 ? '' : 's'}</strong>`;
        }
      }
      return `
        <tr>
          <td><strong style="color:var(--navy);">${ref}</strong></td>
          <td>${name}</td>
          <td>${loc}</td>
          <td>${Utils.escapeHtml(deniedDateStr)}</td>
          <td>${countdownHtml}</td>
        </tr>
      `;
    }).join('');
  }

  if (archiveYearSelect) archiveYearSelect.addEventListener('change', renderArchiveYearPreview);

  if (archiveYearBackupFirstBtn) {
    archiveYearBackupFirstBtn.addEventListener('click', async () => {
      if (!Session.requireAdmin('backup bookings')) return;
      const yr = archiveYearSelect ? archiveYearSelect.value : '';
      const matching = getArchiveYearMatchingBookings();
      if (matching.length === 0) {
        UiView.showToast('warning', 'Nothing to Backup', 'No active bookings match the selected past year.');
        return;
      }
      exportBookingsToExcel(matching, yr, `Year ${yr}`);
      exportBookingsToJson(matching, yr, `Year ${yr}`);
      if (window.ActivityLogModel) {
        await ActivityLogModel.log('BOOKING_BACKUP', 'Data', {
          targetId:    yr,
          targetLabel: `Pre-archive Backup (${yr})`,
          details:     { scope: `Year ${yr}`, format: 'Excel + JSON', count: matching.length }
        });
      }
      UiView.showToast('success', 'Backup Downloaded', `Downloaded Excel and JSON backups for ${yr} (${matching.length} bookings).`);
    });
  }

  if (executeArchiveYearBtn) {
    executeArchiveYearBtn.addEventListener('click', async () => {
      if (!Session.requireAdmin('archive yearly bookings')) return;
      const yr = archiveYearSelect ? Number(archiveYearSelect.value) : 0;
      const currentYear = new Date().getFullYear();
      if (!yr || yr >= currentYear) {
        UiView.showToast('warning', 'Invalid Year', `Only past years (before ${currentYear}) can be archived.`);
        return;
      }

      const matching = getArchiveYearMatchingBookings();
      if (matching.length === 0) {
        UiView.showToast('warning', 'No Matching Bookings', `There are no active bookings in ${yr} to archive.`);
        return;
      }

      const expected = getArchiveExpectedPhraseStr();
      const typed    = (archiveYearConfirmInput ? archiveYearConfirmInput.value : '').trim().toUpperCase();
      if (typed !== expected) {
        alert(`Please type "${expected}" in the confirmation box to proceed.`);
        if (archiveYearConfirmInput) archiveYearConfirmInput.focus();
        return;
      }

      if (window.UiView && typeof UiView.requirePassword === 'function') {
        const verified = await UiView.requirePassword(`archive ${matching.length} reservation(s) from year ${yr}`);
        if (!verified) return;
      }

      executeArchiveYearBtn.innerHTML = '<span class="spinner"></span> Archiving...';
      executeArchiveYearBtn.classList.add('loading');
      executeArchiveYearBtn.disabled = true;
      if (archiveYearProgressWrap) archiveYearProgressWrap.style.display = 'block';

      try {
        const actorLabel = (Session.profile && (Session.profile.email || Session.profile.fullName)) || 'Administrator';
        const archivedCount = await BookingModel.archiveYear(matching, yr, actorLabel, (done, total) => {
          const pct = total > 0 ? Math.round((done / total) * 100) : 100;
          if (archiveYearProgressBar)  archiveYearProgressBar.style.width = `${pct}%`;
          if (archiveYearProgressText) archiveYearProgressText.textContent = `Archived ${done} of ${total} booking(s)...`;
        });

        if (window.ActivityLogModel) {
          await ActivityLogModel.log('BOOKING_ARCHIVE', 'Data', {
            targetId:    String(yr),
            targetLabel: `Archived Year ${yr} (${archivedCount} bookings)`,
            details:     { year: yr, count: archivedCount }
          });
        }

        if (archiveYearConfirmInput) archiveYearConfirmInput.value = '';
        UiView.showToast('success', 'Year Archived', `Moved ${archivedCount} booking(s) from ${yr} to the Archived tab.`);
        refreshView();
      } catch (err) {
        Logger.error(LAYER, 'Yearly archive failed:', err);
        UiView.showToast('error', 'Archive Failed', err?.message || 'Could not archive bookings for that year.');
      } finally {
        executeArchiveYearBtn.innerHTML = 'Archive Selected Year';
        executeArchiveYearBtn.classList.remove('loading');
        executeArchiveYearBtn.disabled = false;
        setTimeout(() => {
          if (archiveYearProgressWrap) archiveYearProgressWrap.style.display = 'none';
        }, 1500);
      }
    });
  }

  if (executeRestoreYearBtn) {
    executeRestoreYearBtn.addEventListener('click', async () => {
      if (!Session.requireAdmin('restore archived bookings')) return;
      const yr = restoreArchiveYearSelect ? Number(restoreArchiveYearSelect.value) : 0;
      if (!yr) return;

      const toRestore = (window._allBookings || []).filter(b =>
        b && b.archived === true && (Number(b.archiveYear) === yr || getBookingReservationDate(b).startsWith(String(yr) + '-'))
      );
      if (toRestore.length === 0) {
        UiView.showToast('info', 'Nothing to Restore', `No archived bookings found for ${yr}.`);
        return;
      }

      if (!confirm(`Restore all ${toRestore.length} archived booking(s) from ${yr} back to active reservations?`)) return;

      executeRestoreYearBtn.disabled = true;
      try {
        const count = await BookingModel.restoreArchived(toRestore);
        if (window.ActivityLogModel) {
          await ActivityLogModel.log('BOOKING_ARCHIVE_RESTORE', 'Data', {
            targetId:    String(yr),
            targetLabel: `Restored Archived Year ${yr} (${count} bookings)`,
            details:     { year: yr, count }
          });
        }
        UiView.showToast('success', 'Archive Restored', `Restored ${count} booking(s) from ${yr}.`);
        refreshView();
      } catch (err) {
        Logger.error(LAYER, 'Restore archived year failed:', err);
        UiView.showToast('error', 'Restore Failed', err?.message || 'Could not restore archived year.');
      } finally {
        executeRestoreYearBtn.disabled = false;
      }
    });
  }

  if (runDeniedPurgeNowBtn) {
    runDeniedPurgeNowBtn.addEventListener('click', async () => {
      if (!Session.requireAdmin('purge expired denied requests')) return;
      if (window.UiView && typeof UiView.requirePassword === 'function') {
        const verified = await UiView.requirePassword('permanently purge denied reservations older than 30 days');
        if (!verified) return;
      }

      runDeniedPurgeNowBtn.disabled = true;
      try {
        const res = await BookingModel.purgeExpiredDenied(window._allBookings || []);
        if (res.purgedCount > 0) {
          if (window.ActivityLogModel) {
            await ActivityLogModel.log('BOOKING_AUTO_PURGE', 'Data', {
              targetId:    Utils.getLocalDateStr(new Date()),
              targetLabel: `Purged ${res.purgedCount} Expired Denied Booking(s)`,
              details:     { count: res.purgedCount, sampleRefs: (res.purgedRefs || []).slice(0, 15) }
            });
          }
          UiView.showToast('warning', 'Expired Denied Bookings Purged', `Permanently deleted ${res.purgedCount} denied booking(s) older than 30 days.`);
        } else {
          UiView.showToast('info', 'No Expired Denied Bookings', res.stampedCount > 0
            ? `Stamped ${res.stampedCount} legacy denied booking(s) with a 30-day countdown.`
            : 'No denied reservations have reached the 30-day expiration threshold yet.');
        }
        refreshView();
      } catch (err) {
        Logger.error(LAYER, 'Manual denied purge failed:', err);
        UiView.showToast('error', 'Purge Failed', err?.message || 'Could not complete denied bookings cleanup.');
      } finally {
        runDeniedPurgeNowBtn.disabled = false;
      }
    });
  }

  // ---- Scheduling & Booking Policy Controls ----
  const bookingPolicySummaryBadge = document.getElementById('bookingPolicySummaryBadge');
  const policyControlsMeta = {
    enforceWorkingHours: {
      label: 'Working Hours Rule',
      btn: document.getElementById('toggleWorkingHoursRule'),
      badge: document.getElementById('workingHoursStatusBadge'),
      desc: document.getElementById('workingHoursDescText'),
      row: document.querySelector('[data-policy-row="enforceWorkingHours"]'),
      isRelaxed: (val) => !val,
      render(val) {
        return {
          badgeClass: val ? 'approved' : 'pending',
          badgeText: val ? 'Enforced (8 AM – 5 PM)' : '24/7 Open',
          descText: val
            ? 'Active: Public submissions are restricted to 8:00 AM – 5:00 PM (Asia/Manila). Turn OFF to allow 24/7 booking.'
            : 'Lifted: Public users can submit reservations at any hour (24/7). Turn ON to restore 8:00 AM – 5:00 PM enforcement.',
          toastType: val ? 'success' : 'warning',
          toastTitle: val ? 'Working Hours Rule Enabled' : '24/7 Booking Submissions Enabled',
          toastBody: val
            ? 'Public bookings are now restricted to 8:00 AM – 5:00 PM (Asia/Manila).'
            : 'Public users can now submit reservations at any hour of the day.'
        };
      }
    },
    enforceAdvanceNotice: {
      label: '3-Day Advance Notice Rule',
      btn: document.getElementById('toggleAdvanceNoticeRule'),
      badge: document.getElementById('advanceNoticeStatusBadge'),
      desc: document.getElementById('advanceNoticeDescText'),
      row: document.querySelector('[data-policy-row="enforceAdvanceNotice"]'),
      isRelaxed: (val) => !val,
      render(val) {
        return {
          badgeClass: val ? 'approved' : 'pending',
          badgeText: val ? 'Enforced (3+ Days)' : 'Rule Lifted',
          descText: val
            ? 'Active: Public reservations must be scheduled at least 3 days in advance. Turn OFF to allow same-day or short-notice dates.'
            : 'Lifted: Public users can book starting today without the 3-day waiting period. Turn ON to restore 3-day notice enforcement.',
          toastType: val ? 'success' : 'warning',
          toastTitle: val ? '3-Day Advance Notice Enabled' : '3-Day Advance Notice Lifted',
          toastBody: val
            ? 'Public reservations now require at least 3 days of advance notice.'
            : 'Public users can now submit same-day and short-notice reservations.'
        };
      }
    },
    allowBackdateBooking: {
      label: 'Backdate Booking',
      btn: document.getElementById('toggleBackdateBooking'),
      badge: document.getElementById('backdateBookingStatusBadge'),
      desc: document.getElementById('backdateBookingDescText'),
      row: document.querySelector('[data-policy-row="allowBackdateBooking"]'),
      isRelaxed: (val) => Boolean(val),
      render(val) {
        return {
          badgeClass: val ? 'pending' : 'approved',
          badgeText: val ? 'Allowed' : 'Blocked',
          descText: val
            ? 'Enabled: Public users can select past dates on the booking form and calendar. Turn OFF to block past-dated submissions.'
            : 'Protected: Past dates before today cannot be selected on public booking forms or calendars. Turn ON only when allowing past-dated entries.',
          toastType: val ? 'warning' : 'success',
          toastTitle: val ? 'Backdate Booking Enabled' : 'Backdate Booking Blocked',
          toastBody: val
            ? 'Public users can now select past dates for late or historical booking entries.'
            : 'Past dates are now blocked on public booking forms and availability calendars.'
        };
      }
    }
  };

  let currentBookingPolicy = (window.SettingsModel && typeof SettingsModel.normalizeBookingPolicy === 'function')
    ? SettingsModel.normalizeBookingPolicy(window.SIC_BOOKING_POLICY)
    : { enforceWorkingHours: true, enforceAdvanceNotice: true, allowBackdateBooking: false };
  let isSavingBookingPolicy = false;

  function setPolicySwitchesDisabled(disabled) {
    Object.keys(policyControlsMeta).forEach(k => {
      const btn = policyControlsMeta[k] && policyControlsMeta[k].btn;
      if (btn) btn.disabled = Boolean(disabled);
    });
  }

  function renderBookingPolicyUi(policy) {
    currentBookingPolicy = (window.SettingsModel && typeof SettingsModel.normalizeBookingPolicy === 'function')
      ? SettingsModel.normalizeBookingPolicy(policy)
      : {
          enforceWorkingHours: policy && policy.enforceWorkingHours !== undefined ? Boolean(policy.enforceWorkingHours) : true,
          enforceAdvanceNotice: policy && policy.enforceAdvanceNotice !== undefined ? Boolean(policy.enforceAdvanceNotice) : true,
          allowBackdateBooking: Boolean(policy && policy.allowBackdateBooking)
        };

    const isStandardStrict = (
      currentBookingPolicy.enforceWorkingHours &&
      currentBookingPolicy.enforceAdvanceNotice &&
      !currentBookingPolicy.allowBackdateBooking
    );

    if (bookingPolicySummaryBadge) {
      bookingPolicySummaryBadge.className = 'status-badge ' + (isStandardStrict ? 'approved' : 'pending');
      bookingPolicySummaryBadge.innerHTML = `<span class="status-dot"></span> ${isStandardStrict ? 'Standard Policy Active' : 'Custom Policy Active'}`;
    }

    Object.keys(policyControlsMeta).forEach(key => {
      const meta = policyControlsMeta[key];
      const val = Boolean(currentBookingPolicy[key]);
      const view = meta.render(val);

      if (meta.badge) {
        meta.badge.className = 'status-badge ' + view.badgeClass;
        meta.badge.innerHTML = `<span class="status-dot"></span> ${Utils.escapeHtml(view.badgeText)}`;
      }
      if (meta.desc) {
        meta.desc.textContent = view.descText;
      }
      if (meta.row) {
        meta.row.classList.toggle('is-relaxed', meta.isRelaxed(val));
      }
      if (meta.btn) {
        meta.btn.setAttribute('aria-checked', String(val));
        const labelEl = meta.btn.querySelector('.dm-switch-label');
        if (labelEl) labelEl.textContent = val ? 'ON' : 'OFF';
      }
    });
  }

  if (window.SettingsModel && typeof SettingsModel.listenSystemConfig === 'function') {
    SettingsModel.listenSystemConfig(cfg => {
      if (!isSavingBookingPolicy) {
        renderBookingPolicyUi(cfg);
      }
    });
  } else {
    renderBookingPolicyUi(currentBookingPolicy);
  }

  Object.keys(policyControlsMeta).forEach(key => {
    const meta = policyControlsMeta[key];
    if (!meta.btn) return;

    meta.btn.addEventListener('click', async () => {
      if (isSavingBookingPolicy) return;
      if (!Session.requireAdmin('update booking policy controls')) return;
      const previousPolicy = { ...currentBookingPolicy };
      const nextVal = !Boolean(currentBookingPolicy[key]);
      isSavingBookingPolicy = true;
      setPolicySwitchesDisabled(true);

      try {
        const updatedPolicy = await SettingsModel.updateSystemPolicy({ [key]: nextVal });
        renderBookingPolicyUi(updatedPolicy);
        const view = meta.render(Boolean(updatedPolicy[key]));

        if (window.ActivityLogModel) {
          await ActivityLogModel.log('SETTINGS_BOOKING_POLICY_UPDATE', 'Settings', {
            targetId:    'system',
            targetLabel: `${meta.label} ${nextVal ? 'ON' : 'OFF'}`,
            details:     {
              rule:                 meta.label,
              enabled:              Boolean(updatedPolicy[key]),
              enforceWorkingHours:  Boolean(updatedPolicy.enforceWorkingHours),
              enforceAdvanceNotice: Boolean(updatedPolicy.enforceAdvanceNotice),
              allowBackdateBooking: Boolean(updatedPolicy.allowBackdateBooking)
            }
          });
        }

        UiView.showToast(view.toastType, view.toastTitle, view.toastBody);
      } catch (err) {
        renderBookingPolicyUi(previousPolicy);
        Logger.error(LAYER, `Update booking policy (${key}) failed:`, err);
        UiView.showToast('error', 'Update Failed', (err && err.message) || 'Could not update booking policy settings.');
      } finally {
        isSavingBookingPolicy = false;
        setPolicySwitchesDisabled(false);
      }
    });
  });

  function refreshView(options = {}) {
    populateYearOptions();
    populateArchiveYearSelectors();
    updateBackupPreview();
    renderArchiveYearPreview();
    renderDeniedRetentionPreview();
    loadSystemBackups({
      force: Boolean(options && options.force),
      syncInputs: Boolean(options && options.syncInputs)
    });
  }

  window.DataManagementController = {
    refreshView,
    loadSystemBackups
  };
})();

