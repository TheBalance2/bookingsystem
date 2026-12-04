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

  // ---- Restore DOM ----
  const restoreJsonFileInput   = document.getElementById('restoreJsonFileInput');
  const restoreJsonDropzone    = document.getElementById('restoreJsonDropzone');
  const restoreJsonFileNameLbl = document.getElementById('restoreJsonFileNameLabel');
  const restorePreviewBox      = document.getElementById('restorePreviewBox');
  const confirmRestoreJsonBtn  = document.getElementById('confirmRestoreJsonBtn');
  let parsedRestoreItems       = [];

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
      const docId = copy.id;
      delete copy.id;
      // Exclude any embedded base64 receipt data to keep JSON lightweight
      delete copy.gcashReceipt;
      delete copy.receiptUrl;
      copy._docId = docId;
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

  // ---- Restore from JSON Backup ----
  const MAX_BACKUP_JSON_BYTES = 10 * 1024 * 1024; // 10 MB limit

  if (restoreJsonFileInput) {
    restoreJsonFileInput.addEventListener('change', (e) => {
      const file = e.target.files && e.target.files[0];
      parsedRestoreItems = [];
      if (confirmRestoreJsonBtn) confirmRestoreJsonBtn.disabled = true;

      if (!file) {
        if (restoreJsonFileNameLbl) restoreJsonFileNameLbl.textContent = 'No backup file selected';
        if (restoreJsonDropzone) restoreJsonDropzone.classList.remove('has-file');
        if (restorePreviewBox) restorePreviewBox.style.display = 'none';
        return;
      }

      if (restoreJsonFileNameLbl) restoreJsonFileNameLbl.textContent = file.name;
      if (restoreJsonDropzone) restoreJsonDropzone.classList.add('has-file');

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
          const existingIds  = new Set(existing.map(b => b.id));
          const existingRefs = new Set(existing.map(b => b.referenceId));

          let duplicateCount = 0;
          items.forEach(item => {
            const id  = item._docId || item.id;
            const ref = item.referenceId;
            if ((id && existingIds.has(id)) || (ref && existingRefs.has(ref))) {
              duplicateCount++;
            }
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
      if (!Session.requireAdmin('restore bookings')) return;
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
        if (restoreJsonFileInput) restoreJsonFileInput.value = '';
        if (restoreJsonFileNameLbl) restoreJsonFileNameLbl.textContent = 'No backup file selected';
        if (restoreJsonDropzone) restoreJsonDropzone.classList.remove('has-file');
        if (restorePreviewBox) restorePreviewBox.style.display = 'none';
        parsedRestoreItems = [];
      } catch (err) {
        Logger.error(LAYER, 'Restore backup error:', err);
        UiView.showToast('error', 'Restore Failed', err?.message || 'Failed to restore bookings from backup.');
      } finally {
        confirmRestoreJsonBtn.innerHTML = 'Restore Bookings';
        confirmRestoreJsonBtn.classList.remove('loading');
        confirmRestoreJsonBtn.disabled = parsedRestoreItems.length === 0;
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

  // ---- System Security Controls: Testing Mode Switch & Public Schedule Sync ----
  const testingModeStatusBadge        = document.getElementById('testingModeStatusBadge');
  const testingModeDescText           = document.getElementById('testingModeDescText');
  const toggleTestingModeBtn          = document.getElementById('toggleTestingModeBtn');
  const syncPublicScheduleBtn         = document.getElementById('syncPublicScheduleBtn');
  const syncPublicScheduleCountText   = document.getElementById('syncPublicScheduleCountText');
  const syncPublicScheduleProgressWrap= document.getElementById('syncPublicScheduleProgressWrap');
  const syncPublicScheduleProgressBar = document.getElementById('syncPublicScheduleProgressBar');
  const syncPublicScheduleProgressText= document.getElementById('syncPublicScheduleProgressText');

  let currentTestingMode = Boolean(window.SIC_TESTING_MODE);

  function renderTestingModeUi(isTesting) {
    currentTestingMode = Boolean(isTesting);
    if (testingModeStatusBadge) {
      testingModeStatusBadge.className = 'status-badge ' + (currentTestingMode ? 'pending' : 'approved');
      testingModeStatusBadge.innerHTML = `<span class="status-dot"></span> ${currentTestingMode ? 'Testing Mode: ON (24/7 & Backdating Enabled)' : 'Production Mode: ON (8AM–5PM & 3-Day Notice Enforced)'}`;
    }
    if (testingModeDescText) {
      testingModeDescText.innerHTML = currentTestingMode
        ? 'Currently <strong>ON</strong>: Public users can submit bookings 24/7 and pick any date for capstone testing/seeding. Turn this <strong>OFF</strong> before live deployment.'
        : 'Currently <strong>OFF (Production Strict Mode)</strong>: Public bookings are restricted to working hours (8:00 AM – 5:00 PM PHT) and require 3-day advance notice.';
    }
    if (toggleTestingModeBtn) {
      toggleTestingModeBtn.textContent = currentTestingMode
        ? 'Switch to Production Strict Mode (Turn OFF Testing Mode)'
        : 'Enable Testing / Backdate Mode';
      toggleTestingModeBtn.className = currentTestingMode ? 'btn btn-primary btn-sm' : 'btn btn-outline btn-sm';
    }
  }

  if (window.SettingsModel && typeof SettingsModel.listenSystemConfig === 'function') {
    SettingsModel.listenSystemConfig(cfg => {
      renderTestingModeUi(cfg && cfg.testingMode);
    });
  } else {
    renderTestingModeUi(currentTestingMode);
  }

  if (toggleTestingModeBtn) {
    toggleTestingModeBtn.addEventListener('click', async () => {
      if (!Session.requireAdmin('change system testing mode')) return;
      const nextState = !currentTestingMode;
      toggleTestingModeBtn.disabled = true;
      try {
        await SettingsModel.setTestingMode(nextState);
        renderTestingModeUi(nextState);
        if (window.ActivityLogModel) {
          await ActivityLogModel.log('SETTINGS_TESTING_MODE_TOGGLE', 'Settings', {
            targetId:    'system',
            targetLabel: nextState ? 'Testing Mode ON' : 'Production Mode ON (Testing OFF)',
            details:     { testingMode: nextState }
          });
        }
        UiView.showToast(
          nextState ? 'warning' : 'success',
          nextState ? 'Testing Mode Enabled' : 'Production Mode Enabled',
          nextState
            ? '24/7 submissions and past-date backdating are now enabled for testing.'
            : '8:00 AM – 5:00 PM working hours and 3-day advance notice are now strictly enforced.'
        );
      } catch (err) {
        Logger.error(LAYER, 'Toggle testing mode failed:', err);
        UiView.showToast('error', 'Update Failed', 'Could not update settings/system. Make sure updated firestore.rules is published.');
      } finally {
        toggleTestingModeBtn.disabled = false;
      }
    });
  }

  if (syncPublicScheduleBtn) {
    syncPublicScheduleBtn.addEventListener('click', async () => {
      if (!Session.requireAdmin('sync public schedule')) return;
      const all = window._allBookings || [];
      if (all.length === 0) {
        UiView.showToast('info', 'No Bookings to Sync', 'There are currently no bookings in the database.');
        return;
      }

      syncPublicScheduleBtn.innerHTML = '<span class="spinner"></span> Syncing...';
      syncPublicScheduleBtn.classList.add('loading');
      syncPublicScheduleBtn.disabled = true;
      if (syncPublicScheduleProgressWrap) syncPublicScheduleProgressWrap.style.display = 'block';

      try {
        const synced = await BookingModel.syncPublicSchedule(all, (done, total) => {
          const pct = total > 0 ? Math.round((done / total) * 100) : 100;
          if (syncPublicScheduleProgressBar)  syncPublicScheduleProgressBar.style.width = `${pct}%`;
          if (syncPublicScheduleProgressText) syncPublicScheduleProgressText.textContent = `Synced ${done} of ${total} booking(s)...`;
        });

        if (window.ActivityLogModel) {
          await ActivityLogModel.log('DATA_SYNC_PUBLIC_SCHEDULE', 'Data', {
            targetId:    'public_schedule',
            targetLabel: `Synced ${synced} booking(s)`,
            details:     { count: synced }
          });
        }
        UiView.showToast('success', 'Public Schedule Synced', `Synchronized ${synced} booking(s) to public_schedule and booking_lookup.`);
      } catch (err) {
        Logger.error(LAYER, 'Sync public schedule failed:', err);
        UiView.showToast('error', 'Sync Failed', 'Make sure the updated firestore.rules has been published in Firebase Console first.');
      } finally {
        syncPublicScheduleBtn.innerHTML = 'Sync Public Schedule & Lookup Index';
        syncPublicScheduleBtn.classList.remove('loading');
        syncPublicScheduleBtn.disabled = false;
        setTimeout(() => {
          if (syncPublicScheduleProgressWrap) syncPublicScheduleProgressWrap.style.display = 'none';
        }, 1500);
      }
    });
  }

  function refreshView() {
    populateYearOptions();
    populateArchiveYearSelectors();
    updateBackupPreview();
    renderArchiveYearPreview();
    renderDeniedRetentionPreview();
    if (syncPublicScheduleCountText) {
      const count = (window._allBookings || []).length;
      syncPublicScheduleCountText.textContent = `${count} total booking(s) in database ready to sync.`;
    }
  }

  window.DataManagementController = {
    refreshView
  };
})();

