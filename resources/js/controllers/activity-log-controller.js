/* ============================================================
   Activity Log Controller — San Isidro College Reservation System
   Controller Layer (js/controllers/activity-log-controller.js)
   Handles the True Admin Activity Logs audit viewer, filtering by
   month/account/category/search, Excel export, and monthly log purge.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'ActivityLogController';
  const LOGS_PAGE_SIZE = 10;

  let monthLogs        = [];
  let currentMonthKey  = ActivityLogModel.getCurrentMonthKey();
  let filterActorUid   = 'all';
  let filterCategory   = 'all';
  let filterSearch     = '';
  let currentPage      = 1;

  const logMonthFilter          = document.getElementById('logMonthFilter');
  const logAccountFilter        = document.getElementById('logAccountFilter');
  const logCategoryFilter       = document.getElementById('logCategoryFilter');
  const logSearchInput          = document.getElementById('logSearchInput');
  const refreshLogsBtn          = document.getElementById('refreshLogsBtn');
  const exportLogsExcelBtn      = document.getElementById('exportLogsExcelBtn');
  const openDeleteLogsModalBtn  = document.getElementById('openDeleteLogsModalBtn');
  const activityLogsTableBody   = document.getElementById('activityLogsTableBody');
  const activityLogsEmptyState  = document.getElementById('activityLogsEmptyState');
  const activityLogsPagination  = document.getElementById('activityLogsPagination');

  // Summary Stats
  const logStatTotal            = document.getElementById('logStatTotal');
  const logStatApprovals        = document.getElementById('logStatApprovals');
  const logStatRejections       = document.getElementById('logStatRejections');
  const logStatTopActor         = document.getElementById('logStatTopActor');

  // Delete Month Logs Modal
  const deleteLogsMonthModal    = document.getElementById('deleteLogsMonthModal');
  const deleteLogsMonthLabel    = document.getElementById('deleteLogsMonthLabel');
  const deleteLogsExpectedText  = document.getElementById('deleteLogsExpectedText');
  const deleteLogsConfirmInput  = document.getElementById('deleteLogsConfirmInput');
  const confirmDeleteLogsBtn    = document.getElementById('confirmDeleteLogsBtn');

  if (logMonthFilter) {
    logMonthFilter.value = currentMonthKey;
  }

  const ACTION_META = {
    AUTH_LOGIN:                 { label: 'Signed In',                 badge: 'approved' },
    AUTH_LOGOUT:                { label: 'Signed Out',                badge: 'pending' },
    BOOKING_APPROVE:            { label: 'Approved Booking',          badge: 'approved' },
    BOOKING_REJECT:             { label: 'Denied Booking',            badge: 'rejected' },
    BOOKING_SPECIAL_CREATE:     { label: 'Created Special Booking',   badge: 'approved' },
    BOOKING_DELETE:             { label: 'Deleted Denied Booking',    badge: 'rejected' },
    BOOKING_BULK_DELETE:        { label: 'Mass Deleted Bookings',     badge: 'rejected' },
    BOOKING_ARCHIVE:            { label: 'Archived Year Bookings',    badge: 'pending' },
    BOOKING_ARCHIVE_RESTORE:    { label: 'Restored Archived Booking', badge: 'approved' },
    BOOKING_AUTO_PURGE:         { label: 'Auto-Purged Denied (30d)',  badge: 'rejected' },
    BOOKING_BACKUP:             { label: 'Downloaded Backup',         badge: 'approved' },
    BOOKING_RESTORE:            { label: 'Restored Backup',           badge: 'approved' },
    REPORT_EXPORT:              { label: 'Exported Report',           badge: 'approved' },
    FACILITY_CREATE:            { label: 'Added Facility',            badge: 'approved' },
    FACILITY_UPDATE:            { label: 'Updated Facility',          badge: 'pending' },
    FACILITY_DELETE:            { label: 'Deleted Facility',          badge: 'rejected' },
    CLASSROOM_CREATE:           { label: 'Added Classroom',           badge: 'approved' },
    CLASSROOM_UPDATE:           { label: 'Updated Classroom',         badge: 'pending' },
    CLASSROOM_DELETE:           { label: 'Deleted Classroom',         badge: 'rejected' },
    VEHICLE_CREATE:             { label: 'Added Vehicle',             badge: 'approved' },
    VEHICLE_UPDATE:             { label: 'Updated Vehicle',           badge: 'pending' },
    VEHICLE_DELETE:             { label: 'Deleted Vehicle',           badge: 'rejected' },
    DRIVER_CREATE:              { label: 'Added Driver',              badge: 'approved' },
    DRIVER_UPDATE:              { label: 'Updated Driver',            badge: 'pending' },
    DRIVER_DELETE:              { label: 'Deleted Driver',            badge: 'rejected' },
    DEPARTMENT_CREATE:          { label: 'Added Office / School',     badge: 'approved' },
    DEPARTMENT_UPDATE:          { label: 'Updated Office / School',   badge: 'pending' },
    DEPARTMENT_DELETE:          { label: 'Deleted Office / School',   badge: 'rejected' },
    EQUIPMENT_CREATE:           { label: 'Added Equipment',           badge: 'approved' },
    EQUIPMENT_UPDATE:           { label: 'Updated Equipment',         badge: 'pending' },
    EQUIPMENT_DELETE:           { label: 'Deleted Equipment',         badge: 'rejected' },
    SETTINGS_BOOKING_ID_UPDATE: { label: 'Updated Booking ID Config', badge: 'pending' },
    SETTINGS_BOOKING_ID_RESET:  { label: 'Reset Booking ID Counter',  badge: 'rejected' },
    SETTINGS_SIGNATORIES_UPDATE:{ label: 'Updated PDF Signatories',   badge: 'pending' },
    ACCOUNT_CREATE:             { label: 'Created Account',           badge: 'approved' },
    ACCOUNT_REGISTER_EXISTING:  { label: 'Registered Existing Login', badge: 'approved' },
    ACCOUNT_UPDATE:             { label: 'Updated Account',           badge: 'pending' },
    ACCOUNT_ACTIVATE:           { label: 'Activated Account',         badge: 'approved' },
    ACCOUNT_DEACTIVATE:         { label: 'Deactivated Account',       badge: 'rejected' },
    ACCOUNT_DELETE:             { label: 'Deleted Account Profile',   badge: 'rejected' },
    ACCOUNT_PASSWORD_RESET:     { label: 'Reset Account Password',    badge: 'pending' },
    REQUESTER_REGISTERED:       { label: 'Requester Registered',      badge: 'approved' },
    REQUESTER_EMAIL_VERIFIED:   { label: 'Verified Requester Email',  badge: 'approved' },
    LOGS_EXPORT:                { label: 'Exported Activity Logs',    badge: 'approved' },
    LOGS_DELETE_MONTH:          { label: 'Purged Monthly Logs',       badge: 'rejected' },
    DATA_SYNC_PUBLIC_SCHEDULE:  { label: 'Synced Public Schedule',    badge: 'approved' },
    SETTINGS_BOOKING_POLICY_UPDATE: { label: 'Updated Booking Policy', badge: 'pending' },
    SETTINGS_TESTING_MODE_TOGGLE:{ label: 'Toggled Testing Mode',     badge: 'pending' }
  };

  function formatLogTimestamp(ms) {
    if (!ms) return '—';
    return new Date(ms).toLocaleString('en-PH', {
      year: 'numeric', month: 'short', day: 'numeric',
      hour: 'numeric', minute: '2-digit', second: '2-digit'
    });
  }

  const FRIENDLY_KEY_LABELS = {
    fullName:                'Name',
    lastName:                'Last Name',
    firstName:               'First Name',
    middleInitial:           'Middle Initial',
    contactNumber:           'Contact Number',
    phone:                   'Contact Number',
    email:                   'Email',
    position:                'Position',
    role:                    'Role',
    status:                  'Status',
    previousStatus:          'Previous Status',
    newStatus:               'New Status',
    requester:               'Requester',
    location:                'Facility / Vehicle',
    department:              'Department',
    driverName:              'Driver',
    driverPhone:             'Driver Contact',
    denialReason:            'Reason',
    capacity:                'Capacity',
    visibility:              'Form Visibility',
    maxQty:                  'Max Qty',
    headName:                'Office Head',
    category:                'Category',
    referenceId:             'Booking Reference',
    archiveYear:             'Archive Year',
    verificationCode:        'Verification Code',
    filterSummary:           'Filters',
    facilitiesInCharge:      'Facilities-In-Charge',
    comptroller:             'Comptroller',
    generalAdminCoordinator: 'General Admin Coordinator',
    vpAdminFinance:          'VP for Admin & Finance',
    ficContactEmail:         'FIC Contact Email',
    resetBy:                 'Reset By',
    requesterType:           'Account Type',
    nextSequence:            'Next Number',
    rule:                    'Policy Rule',
    enabled:                 'Enabled',
    enforceWorkingHours:     'Working Hours Rule',
    enforceAdvanceNotice:    '3-Day Advance Notice',
    allowBackdateBooking:    'Backdate Booking',
    testingMode:             'Testing Mode',
    monthKey:                'Month',
    purgedMonth:             'Month',
    deletedCount:            'Deleted',
    restoredCount:           'Restored',
    skippedCount:            'Skipped',
    sampleRefs:              'References'
  };

  function formatRoleName(role) {
    if (role === 'admin') return 'Administrator';
    if (role === 'facility_incharge') return 'Facility-In-Charge';
    if (role === 'requester') return 'Requester';
    return role ? String(role) : '';
  }

  function getActorRoleDisplay(role) {
    if (role === 'admin') return 'Administrator';
    if (role === 'requester') return 'Requester';
    return 'Facility-In-Charge';
  }

  function formatVisibilityFriendly(vis) {
    if (!vis) return '';
    const norm = String(vis).trim().toLowerCase();
    if (norm === 'internal') return 'Internal Form Only';
    if (norm === 'external') return 'External Form Only';
    if (norm === 'both')     return 'Internal & External Forms';
    return String(vis);
  }

  function formatScheduleRange(startDate, endDate) {
    if (!startDate) return '';
    if (window.Utils && typeof Utils.formatDateRange === 'function') {
      return Utils.formatDateRange(startDate, endDate || startDate);
    }
    return endDate && endDate !== startDate ? `${startDate} to ${endDate}` : startDate;
  }

  function pluralize(count, singular, plural) {
    const n = Number(count) || 0;
    return `${n} ${n === 1 ? singular : (plural || singular + 's')}`;
  }

  function humanizeKey(key) {
    if (FRIENDLY_KEY_LABELS[key]) return FRIENDLY_KEY_LABELS[key];
    return String(key || '')
      .replace(/([a-z0-9])([A-Z])/g, '$1 $2')
      .replace(/[_-]+/g, ' ')
      .replace(/\b\w/g, ch => ch.toUpperCase())
      .trim();
  }

  function humanizeValue(key, val) {
    if (val === undefined || val === null || val === '') return '';
    if (typeof val === 'boolean') return val ? 'Enabled' : 'Disabled';
    if (Array.isArray(val)) return val.filter(Boolean).join(', ');
    if (typeof val === 'object') {
      return Object.entries(val)
        .filter(([, v]) => v !== undefined && v !== null && v !== '')
        .map(([k, v]) => `${humanizeKey(k)}: ${humanizeValue(k, v)}`)
        .join(', ');
    }
    const str = String(val).trim();
    if (str === 'facility_incharge') return 'Facility-In-Charge';
    if (str === 'admin' && /role/i.test(key)) return 'Administrator';
    if (str === 'requester' && /role/i.test(key)) return 'Requester';
    if (str === 'idle_timeout') return 'Inactivity timeout';
    if (key === 'visibility') return formatVisibilityFriendly(str);
    if (key === 'status' || key === 'newStatus' || key === 'previousStatus') {
      return Utils.formatStatusLabel(str);
    }
    return str;
  }

  function formatDetailsSummary(logItem) {
    const action = (logItem && logItem.action) || '';
    const d = (logItem && logItem.details) || {};
    const roleLabel = formatRoleName(d.role);
    const sched = formatScheduleRange(d.startDate, d.endDate);

    switch (action) {
      case 'AUTH_LOGIN':
        return roleLabel ? `Signed in as ${roleLabel}` : 'Signed in to the portal';

      case 'AUTH_LOGOUT': {
        const suffix = roleLabel ? ` (${roleLabel})` : '';
        if (d.reason === 'idle_timeout') {
          return `Signed out automatically due to inactivity${suffix}`;
        }
        return `Signed out manually${suffix}`;
      }

      case 'BOOKING_APPROVE': {
        const who   = d.requester ? ` by ${d.requester}` : '';
        const where = d.location ? ` for ${d.location}` : '';
        const when  = sched ? ` (${sched})` : '';
        const drv   = d.driverName
          ? ` — Driver: ${d.driverName}${d.driverPhone ? ' (' + d.driverPhone + ')' : ''}`
          : '';
        return `Approved request${who}${where}${when}${drv}`.trim();
      }

      case 'BOOKING_REJECT': {
        const who    = d.requester ? ` by ${d.requester}` : '';
        const where  = d.location ? ` for ${d.location}` : '';
        const when   = sched ? ` (${sched})` : '';
        const reason = d.denialReason ? ` — Reason: ${d.denialReason}` : '';
        return `Denied request${who}${where}${when}${reason}`.trim();
      }

      case 'BOOKING_SPECIAL_CREATE': {
        const who   = d.requester ? ` for ${d.requester}` : '';
        const dept  = d.department ? ` (${d.department})` : '';
        const where = d.location ? ` at ${d.location}` : '';
        const when  = sched ? ` on ${sched}` : '';
        const time  = (d.startTime || d.endTime) && Utils.formatTimeRange12
          ? ` (${Utils.formatTimeRange12(d.startTime, d.endTime)})`
          : '';
        return `Created approved special booking${who}${dept}${where}${when}${time}`.trim();
      }

      case 'BOOKING_DELETE': {
        const who   = d.requester ? ` by ${d.requester}` : '';
        const where = d.location ? ` for ${d.location}` : '';
        const when  = sched ? ` (${sched})` : '';
        return `Permanently deleted denied booking${who}${where}${when}`.trim();
      }

      case 'BOOKING_BULK_DELETE': {
        const refs = (d.sampleRefs && d.sampleRefs.length) ? ` — Refs: ${d.sampleRefs.join(', ')}` : '';
        return `Deleted ${pluralize(d.count, 'booking')}${refs}`;
      }

      case 'BOOKING_ARCHIVE': {
        if (d.count !== undefined && d.count !== null) {
          const yr = d.year ? ` from year ${d.year}` : '';
          return `Archived ${pluralize(d.count, 'booking')}${yr}`;
        }
        const ref = d.referenceId ? ` ${d.referenceId}` : '';
        const who = d.requester ? ` by ${d.requester}` : '';
        const yr  = d.archiveYear ? ` (${d.archiveYear})` : '';
        return `Moved denied booking${ref}${who} to Archive${yr}`.trim();
      }

      case 'BOOKING_ARCHIVE_RESTORE': {
        if (d.count !== undefined) {
          const yr = d.year ? ` from year ${d.year}` : '';
          return `Restored ${pluralize(d.count, 'archived booking')}${yr}`;
        }
        const ref = d.referenceId ? ` ${d.referenceId}` : '';
        const yr  = d.archiveYear ? ` from year ${d.archiveYear}` : '';
        return `Restored archived booking${ref}${yr}`.trim();
      }

      case 'BOOKING_AUTO_PURGE': {
        const refs = (d.sampleRefs && d.sampleRefs.length) ? ` — Refs: ${d.sampleRefs.join(', ')}` : '';
        return `Automatically deleted ${pluralize(d.count, 'expired denied booking')} (30+ days old)${refs}`;
      }

      case 'BOOKING_BACKUP': {
        const fmt   = d.format || 'backup';
        const scope = d.scope ? ` (${d.scope})` : '';
        return `Downloaded ${fmt} backup of ${pluralize(d.count, 'booking')}${scope}`;
      }

      case 'BOOKING_RESTORE': {
        const skipped = d.skippedCount ? ` (${d.skippedCount} skipped)` : '';
        return `Restored ${pluralize(d.restoredCount, 'booking')} from backup${skipped}`;
      }

      case 'DATA_SYNC_PUBLIC_SCHEDULE':
        return `Synced ${pluralize(d.count, 'active booking')} to the public availability calendar`;

      case 'REPORT_EXPORT': {
        const fmt  = d.format || 'PDF';
        const cnt  = d.count !== undefined ? ` with ${pluralize(d.count, 'record')}` : '';
        const code = d.verificationCode ? ` (Verification Code: ${d.verificationCode})` : '';
        const flt  = (!code && d.filterSummary) ? ` — ${d.filterSummary}` : '';
        return `Downloaded ${fmt} report${cnt}${code}${flt}`;
      }

      case 'LOGS_EXPORT':
        return `Exported ${pluralize(d.count, 'activity log entry', 'activity log entries')}${d.monthKey ? ` for ${d.monthKey}` : ''}`;

      case 'LOGS_DELETE_MONTH':
        return `Deleted ${pluralize(d.deletedCount, 'activity log entry', 'activity log entries')}${d.purgedMonth ? ` for ${d.purgedMonth}` : ''}`;

      case 'FACILITY_CREATE':
      case 'FACILITY_UPDATE': {
        const verb = action === 'FACILITY_CREATE' ? 'Added facility' : 'Updated facility';
        const bits = [];
        if (d.capacity)   bits.push(`Capacity: ${d.capacity}`);
        if (d.visibility) bits.push(`Shown on: ${formatVisibilityFriendly(d.visibility)}`);
        if (d.status)     bits.push(`Status: ${Utils.formatStatusLabel(d.status)}`);
        return bits.length ? `${verb} (${bits.join(', ')})` : verb;
      }

      case 'FACILITY_DELETE':
        return d.name ? `Removed facility "${d.name}" from the catalog` : 'Removed facility from the catalog';

      case 'CLASSROOM_CREATE':
      case 'CLASSROOM_UPDATE': {
        const verb = action === 'CLASSROOM_CREATE' ? 'Added classroom' : 'Updated classroom';
        const bits = [];
        if (d.capacity) bits.push(`Capacity: ${d.capacity}`);
        if (d.status)   bits.push(`Status: ${Utils.formatStatusLabel(d.status)}`);
        return bits.length ? `${verb} (${bits.join(', ')})` : verb;
      }

      case 'CLASSROOM_DELETE':
        return d.name ? `Removed classroom "${d.name}"` : 'Removed classroom';

      case 'VEHICLE_CREATE':
      case 'VEHICLE_UPDATE': {
        const verb = action === 'VEHICLE_CREATE' ? 'Added vehicle' : 'Updated vehicle';
        const bits = [];
        if (d.capacity) bits.push(`Capacity: ${d.capacity}`);
        if (d.status)   bits.push(`Status: ${Utils.formatStatusLabel(d.status)}`);
        return bits.length ? `${verb} (${bits.join(', ')})` : verb;
      }

      case 'VEHICLE_DELETE':
        return d.name ? `Removed vehicle "${d.name}"` : 'Removed vehicle';

      case 'DRIVER_CREATE':
      case 'DRIVER_UPDATE': {
        const verb = action === 'DRIVER_CREATE' ? 'Added driver' : 'Updated driver';
        const bits = [];
        if (d.phone)  bits.push(`Contact: ${d.phone}`);
        if (d.status) bits.push(`Status: ${Utils.formatStatusLabel(d.status)}`);
        return bits.length ? `${verb} (${bits.join(', ')})` : verb;
      }

      case 'DRIVER_DELETE':
        return d.name
          ? `Removed driver "${d.name}"${d.phone ? ` (${d.phone})` : ''}`
          : 'Removed driver';

      case 'DEPARTMENT_CREATE':
      case 'DEPARTMENT_UPDATE': {
        const verb = action === 'DEPARTMENT_CREATE' ? 'Added office/school' : 'Updated office/school';
        const bits = [];
        if (d.category) bits.push(`Group: ${d.category}`);
        if (d.headName) bits.push(`Office Head: ${d.headName}`);
        if (d.status)   bits.push(`Status: ${Utils.formatStatusLabel(d.status)}`);
        return bits.length ? `${verb} (${bits.join(', ')})` : verb;
      }

      case 'DEPARTMENT_DELETE':
        return d.name
          ? `Removed "${d.name}"${d.category ? ` from ${d.category}` : ''}`
          : 'Removed office/school';

      case 'EQUIPMENT_CREATE':
      case 'EQUIPMENT_UPDATE': {
        const verb = action === 'EQUIPMENT_CREATE' ? 'Added equipment' : 'Updated equipment';
        const bits = [];
        if (d.visibility) bits.push(`Available on: ${formatVisibilityFriendly(d.visibility)}`);
        if (d.maxQty !== undefined && d.maxQty !== null && d.maxQty !== '') {
          bits.push(`Max Qty: ${d.maxQty}`);
        }
        if (d.status) bits.push(`Status: ${Utils.formatStatusLabel(d.status)}`);
        return bits.length ? `${verb} (${bits.join(', ')})` : verb;
      }

      case 'EQUIPMENT_DELETE':
        return d.name ? `Removed equipment "${d.name}"` : 'Removed equipment';

      case 'SETTINGS_BOOKING_ID_UPDATE':
      case 'SETTINGS_BOOKING_ID_RESET': {
        const formattedId = (d.prefix && d.year && d.nextSequence !== undefined && Utils.formatSequentialBookingId)
          ? Utils.formatSequentialBookingId(d.prefix, d.year, d.nextSequence)
          : (logItem && logItem.targetLabel) || '';
        const verb = action === 'SETTINGS_BOOKING_ID_RESET' ? 'Reset Booking ID counter to' : 'Updated next Booking ID to';
        return formattedId ? `${verb} ${formattedId}` : verb;
      }

      case 'SETTINGS_SIGNATORIES_UPDATE': {
        const bits = [];
        if (d.facilitiesInCharge)      bits.push(`FIC: ${d.facilitiesInCharge}`);
        if (d.comptroller)             bits.push(`Comptroller: ${d.comptroller}`);
        if (d.generalAdminCoordinator) bits.push(`General Admin: ${d.generalAdminCoordinator}`);
        if (d.vpAdminFinance)          bits.push(`VP Admin & Finance: ${d.vpAdminFinance}`);
        if (d.ficContactEmail)         bits.push(`FIC Email: ${d.ficContactEmail}`);
        return bits.length ? `Updated signatories (${bits.join(', ')})` : 'Updated PDF signatories and contact email';
      }

      case 'SETTINGS_BOOKING_POLICY_UPDATE': {
        if (d.rule) {
          const stateWord = d.enabled ? 'Enabled' : 'Disabled';
          return `${stateWord} ${d.rule}`;
        }
        const bits = [];
        if (d.enforceWorkingHours !== undefined) bits.push(`Working Hours: ${d.enforceWorkingHours ? 'ON' : 'OFF'}`);
        if (d.enforceAdvanceNotice !== undefined) bits.push(`3-Day Notice: ${d.enforceAdvanceNotice ? 'ON' : 'OFF'}`);
        if (d.allowBackdateBooking !== undefined) bits.push(`Backdate Booking: ${d.allowBackdateBooking ? 'ON' : 'OFF'}`);
        return bits.length ? `Updated booking policy (${bits.join(', ')})` : 'Updated booking policy controls';
      }

      case 'SETTINGS_TESTING_MODE_TOGGLE':
        return d.testingMode
          ? 'Enabled Testing Mode (past dates and off-hours allowed)'
          : 'Switched to Production Mode (strict scheduling enforced)';

      case 'ACCOUNT_CREATE':
      case 'ACCOUNT_REGISTER_EXISTING': {
        const verb = action === 'ACCOUNT_CREATE'
          ? `Created ${roleLabel || 'staff'} account`
          : `Registered existing login as ${roleLabel || 'staff'}`;
        const bits = [];
        if (d.position)      bits.push(`Position: ${d.position}`);
        if (d.contactNumber) bits.push(`Contact: ${d.contactNumber}`);
        if (d.status)        bits.push(`Status: ${Utils.formatStatusLabel(d.status)}`);
        return bits.length ? `${verb} (${bits.join(', ')})` : verb;
      }

      case 'ACCOUNT_UPDATE': {
        const bits = [];
        if (d.position)      bits.push(`Position: ${d.position}`);
        if (d.contactNumber) bits.push(`Contact: ${d.contactNumber}`);
        if (d.status)        bits.push(`Status: ${Utils.formatStatusLabel(d.status)}`);
        return bits.length ? `Updated account details (${bits.join(', ')})` : 'Updated account details';
      }

      case 'ACCOUNT_ACTIVATE':
      case 'ACCOUNT_DEACTIVATE': {
        if (d.previousStatus && d.newStatus) {
          return `Changed account status from ${Utils.formatStatusLabel(d.previousStatus)} to ${Utils.formatStatusLabel(d.newStatus)}`;
        }
        return action === 'ACCOUNT_ACTIVATE' ? 'Activated staff account' : 'Deactivated staff account';
      }

      case 'ACCOUNT_DELETE': {
        const rolePart = roleLabel ? `${roleLabel} ` : '';
        return d.email
          ? `Removed ${rolePart}account access for ${d.email}`
          : `Removed ${rolePart}account access`;
      }

      case 'ACCOUNT_PASSWORD_RESET': {
        const who = d.email ? ` for ${d.email}` : '';
        const by  = d.resetBy ? ` (reset by ${d.resetBy})` : '';
        return `Directly reset account password${who}${by}`;
      }

      case 'REQUESTER_REGISTERED': {
        const typePart  = d.requesterType ? `${d.requesterType} ` : '';
        const emailPart = d.email ? ` (${d.email})` : '';
        return `Registered ${typePart}requester account${emailPart}`.trim();
      }

      default:
        break;
    }

    // Humanized fallback for any unrecognized future action — never leaks raw camelCase keys or internal slugs
    const fallbackParts = [];
    Object.keys(d).forEach(k => {
      const formattedVal = humanizeValue(k, d[k]);
      if (formattedVal) {
        fallbackParts.push(`${humanizeKey(k)}: ${formattedVal}`);
      }
    });
    return fallbackParts.join(', ') || '—';
  }

  function populateAccountFilterOptions() {
    if (!logAccountFilter) return;
    const prev = filterActorUid;
    const actorMap = new Map();

    (window._allUsers || []).forEach(u => {
      if (u && u.uid) {
        actorMap.set(u.uid, `${u.fullName || u.email} (${u.role === 'admin' ? 'Admin' : 'FIC'})`);
      }
    });

    (window._allRequesters || []).forEach(u => {
      if (u && u.uid && !actorMap.has(u.uid)) {
        actorMap.set(u.uid, `${u.fullName || u.email} (Requester)`);
      }
    });

    monthLogs.forEach(l => {
      if (l.actorUid && !actorMap.has(l.actorUid)) {
        const roleTag = l.actorRole === 'requester' ? ' (Requester)' : (l.actorRole === 'admin' ? ' (Admin)' : '');
        actorMap.set(l.actorUid, `${l.actorName || l.actorEmail || l.actorUid}${roleTag}`);
      }
    });

    logAccountFilter.innerHTML = '<option value="all">All Accounts</option>';
    actorMap.forEach((label, uid) => {
      const opt = document.createElement('option');
      opt.value = uid;
      opt.textContent = label;
      logAccountFilter.appendChild(opt);
    });

    if (prev && (prev === 'all' || actorMap.has(prev))) {
      logAccountFilter.value = prev;
    } else {
      filterActorUid = 'all';
      logAccountFilter.value = 'all';
    }
  }

  function getFilteredLogs() {
    const q = filterSearch.toLowerCase();
    return monthLogs.filter(item => {
      if (filterActorUid !== 'all' && item.actorUid !== filterActorUid) return false;
      if (filterCategory !== 'all' && item.category !== filterCategory) return false;
      if (q) {
        const meta = ACTION_META[item.action] || { label: item.action };
        const summary = formatDetailsSummary(item);
        const hay = `${item.actorName || ''} ${item.actorEmail || ''} ${item.action || ''} ${meta.label || ''} ${item.category || ''} ${item.targetLabel || ''} ${item.targetId || ''} ${summary}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });
  }

  function renderStats() {
    const total     = monthLogs.length;
    const approvals = monthLogs.filter(l => l.action === 'BOOKING_APPROVE').length;
    const rejects   = monthLogs.filter(l => l.action === 'BOOKING_REJECT').length;

    const countsByActor = {};
    monthLogs.forEach(l => {
      const key = l.actorName || l.actorEmail || 'Unknown';
      countsByActor[key] = (countsByActor[key] || 0) + 1;
    });
    let topActor = '—';
    let topCount = 0;
    Object.entries(countsByActor).forEach(([actor, c]) => {
      if (c > topCount) {
        topCount = c;
        topActor = `${actor} (${c})`;
      }
    });

    if (logStatTotal)     logStatTotal.textContent     = String(total);
    if (logStatApprovals) logStatApprovals.textContent = String(approvals);
    if (logStatRejections)logStatRejections.textContent= String(rejects);
    if (logStatTopActor)  logStatTopActor.textContent  = topActor;
  }

  function buildPageNumbers(page, totalPages) {
    if (totalPages <= 7) {
      return Array.from({ length: totalPages }, (_, i) => i + 1);
    }
    const pages = [1];
    const start = Math.max(2, page - 1);
    const end   = Math.min(totalPages - 1, page + 1);
    if (start > 2) pages.push('...');
    for (let p = start; p <= end; p++) pages.push(p);
    if (end < totalPages - 1) pages.push('...');
    pages.push(totalPages);
    return pages;
  }

  function renderTable() {
    if (!activityLogsTableBody) return;
    renderStats();
    const filtered = getFilteredLogs();
    const totalItems = filtered.length;

    if (totalItems === 0) {
      activityLogsTableBody.innerHTML = '';
      if (activityLogsEmptyState) activityLogsEmptyState.style.display = 'block';
      if (activityLogsPagination) {
        activityLogsPagination.style.display = 'none';
        activityLogsPagination.innerHTML = '';
      }
      return;
    }

    if (activityLogsEmptyState) activityLogsEmptyState.style.display = 'none';

    const totalPages = Math.max(1, Math.ceil(totalItems / LOGS_PAGE_SIZE));
    currentPage = Math.min(Math.max(1, currentPage), totalPages);
    const startIdx  = (currentPage - 1) * LOGS_PAGE_SIZE;
    const endIdx    = Math.min(startIdx + LOGS_PAGE_SIZE, totalItems);
    const pageItems = filtered.slice(startIdx, endIdx);

    activityLogsTableBody.innerHTML = pageItems.map(item => {
      const meta        = ACTION_META[item.action] || { label: item.action || 'Action', badge: 'pending' };
      const timeStr     = Utils.escapeHtml(formatLogTimestamp(item._createdMs));
      const actorName   = Utils.escapeHtml(item.actorName || 'Staff');
      const actorEmail  = Utils.escapeHtml(item.actorEmail || '');
      const roleBadge   = item.actorRole === 'admin'
        ? '<span class="role-badge role-badge-admin" style="font-size:0.68rem; padding:1px 6px;">Admin</span>'
        : (item.actorRole === 'requester'
            ? '<span class="user-badge external" style="font-size:0.68rem; padding:1px 6px;">Requester</span>'
            : '<span class="role-badge role-badge-fic" style="font-size:0.68rem; padding:1px 6px;">FIC</span>');
      const category    = Utils.escapeHtml(item.category || 'General');
      const actionLabel = Utils.escapeHtml(meta.label);
      const target      = Utils.escapeHtml(item.targetLabel || item.targetId || '—');
      const detailsText = Utils.escapeHtml(formatDetailsSummary(item));

      return `
        <tr>
          <td style="white-space:nowrap;"><small>${timeStr}</small></td>
          <td>
            <strong style="color:var(--navy);">${actorName}</strong> ${roleBadge}
            <br><small style="color:var(--gray-400);">${actorEmail}</small>
          </td>
          <td><span class="user-badge internal">${category}</span></td>
          <td><span class="status-badge ${meta.badge}"><span class="status-dot"></span> ${actionLabel}</span></td>
          <td><strong style="color:var(--navy);">${target}</strong></td>
          <td style="max-width:320px; font-size:0.84rem; color:var(--gray-500);">${detailsText}</td>
        </tr>
      `;
    }).join('');

    if (activityLogsPagination) {
      const pageButtonsHtml = buildPageNumbers(currentPage, totalPages).map(p => {
        if (p === '...') {
          return '<span class="pagination-btn pagination-ellipsis" aria-hidden="true">&hellip;</span>';
        }
        const isActive = p === currentPage;
        return `<button type="button" class="pagination-btn ${isActive ? 'active' : ''}" data-page="${p}" ${isActive ? 'aria-current="page"' : ''} aria-label="Page ${p}">${p}</button>`;
      }).join('');

      activityLogsPagination.style.display = 'flex';
      activityLogsPagination.innerHTML = `
        <div class="pagination-info">
          Showing <strong>${startIdx + 1}&ndash;${endIdx}</strong> of <strong>${totalItems}</strong> ${totalItems === 1 ? 'log entry' : 'log entries'}
          <span class="pagination-page-indicator">(Page ${currentPage} of ${totalPages})</span>
        </div>
        <div class="pagination-controls">
          <button type="button" class="pagination-btn pagination-nav-btn" data-page="${currentPage - 1}" ${currentPage <= 1 ? 'disabled' : ''} aria-label="Previous page">
            &larr; Previous
          </button>
          ${pageButtonsHtml}
          <button type="button" class="pagination-btn pagination-nav-btn" data-page="${currentPage + 1}" ${currentPage >= totalPages ? 'disabled' : ''} aria-label="Next page">
            Next &rarr;
          </button>
        </div>
      `;

      activityLogsPagination.querySelectorAll('button[data-page]').forEach(btn => {
        btn.addEventListener('click', () => {
          if (btn.disabled) return;
          const targetPage = parseInt(btn.getAttribute('data-page'), 10);
          if (Number.isFinite(targetPage) && targetPage >= 1 && targetPage <= totalPages && targetPage !== currentPage) {
            currentPage = targetPage;
            renderTable();
          }
        });
      });
    }
  }

  async function loadMonthLogs(monthKey) {
    if (!window.Session || !Session.isAdmin()) return;
    currentMonthKey = monthKey || (logMonthFilter ? logMonthFilter.value : ActivityLogModel.getCurrentMonthKey());
    if (logMonthFilter && logMonthFilter.value !== currentMonthKey) {
      logMonthFilter.value = currentMonthKey;
    }

    try {
      monthLogs = await ActivityLogModel.listByMonth(currentMonthKey);
      currentPage = 1;
      populateAccountFilterOptions();
      renderTable();
    } catch (err) {
      Logger.error(LAYER, 'Error loading monthly activity logs:', err);
      UiView.showToast('error', 'Error', 'Could not load activity logs for ' + currentMonthKey);
    }
  }

  if (logMonthFilter) {
    logMonthFilter.addEventListener('change', () => {
      if (logMonthFilter.value) {
        currentPage = 1;
        loadMonthLogs(logMonthFilter.value);
      }
    });
  }
  if (logAccountFilter) {
    logAccountFilter.addEventListener('change', () => {
      filterActorUid = logAccountFilter.value || 'all';
      currentPage = 1;
      renderTable();
    });
  }
  if (logCategoryFilter) {
    logCategoryFilter.addEventListener('change', () => {
      filterCategory = logCategoryFilter.value || 'all';
      currentPage = 1;
      renderTable();
    });
  }
  if (logSearchInput) {
    logSearchInput.addEventListener('input', () => {
      filterSearch = (logSearchInput.value || '').trim();
      currentPage = 1;
      renderTable();
    });
  }
  if (refreshLogsBtn) {
    refreshLogsBtn.addEventListener('click', () => loadMonthLogs(currentMonthKey));
  }

  // ---- Export Activity Logs to Excel ----
  if (exportLogsExcelBtn) {
    exportLogsExcelBtn.addEventListener('click', async () => {
      if (!Session.requireAdmin('export activity logs')) return;
      const filtered = getFilteredLogs();
      if (filtered.length === 0) {
        UiView.showToast('warning', 'No Logs to Export', 'There are no activity logs matching the current filter.');
        return;
      }
      if (typeof XLSX === 'undefined') {
        UiView.showToast('error', 'Error', 'Excel library (SheetJS) is not loaded.');
        return;
      }

      const rows = filtered.map(item => {
        const meta = ACTION_META[item.action] || { label: item.action };
        return {
          'Date & Time': formatLogTimestamp(item._createdMs),
          'Staff Name':  item.actorName || '',
          'Email':       item.actorEmail || '',
          'Role':        getActorRoleDisplay(item.actorRole),
          'Category':    item.category || '',
          'Action':      meta.label || item.action || '',
          'Target':      item.targetLabel || item.targetId || '',
          'Details':     formatDetailsSummary(item)
        };
      });

      const wb = XLSX.utils.book_new();
      const ws = XLSX.utils.json_to_sheet(rows);
      XLSX.utils.book_append_sheet(wb, ws, `Logs_${currentMonthKey}`);
      const filename = `SIC_ActivityLogs_${currentMonthKey}.xlsx`;
      XLSX.writeFile(wb, filename);

      await ActivityLogModel.log('LOGS_EXPORT', 'Data', {
        targetId:    currentMonthKey,
        targetLabel: filename,
        details:     { monthKey: currentMonthKey, count: rows.length }
      });
      UiView.showToast('success', 'Logs Exported', `Downloaded ${filename} (${rows.length} entries).`);
      loadMonthLogs(currentMonthKey);
    });
  }

  // ---- Delete Month's Logs ----
  function getExpectedDeleteLogsPhrase() {
    return `DELETE LOGS ${currentMonthKey}`;
  }

  if (openDeleteLogsModalBtn) {
    openDeleteLogsModalBtn.addEventListener('click', () => {
      if (!Session.requireAdmin('delete activity logs')) return;
      if (monthLogs.length === 0) {
        UiView.showToast('info', 'No Logs', `There are no logs stored in ${currentMonthKey}.`);
        return;
      }
      if (deleteLogsMonthLabel) deleteLogsMonthLabel.textContent = `${currentMonthKey} (${monthLogs.length} log entries)`;
      if (deleteLogsExpectedText) deleteLogsExpectedText.textContent = getExpectedDeleteLogsPhrase();
      if (deleteLogsConfirmInput) deleteLogsConfirmInput.value = '';
      if (deleteLogsMonthModal) deleteLogsMonthModal.classList.add('visible');
    });
  }

  window.closeDeleteLogsMonthModal = function () {
    if (deleteLogsMonthModal) deleteLogsMonthModal.classList.remove('visible');
  };

  if (deleteLogsMonthModal) {
    deleteLogsMonthModal.addEventListener('click', (e) => {
      if (e.target === deleteLogsMonthModal) window.closeDeleteLogsMonthModal();
    });
  }

  if (confirmDeleteLogsBtn) {
    confirmDeleteLogsBtn.addEventListener('click', async () => {
      if (!Session.requireAdmin('delete activity logs')) return;
      const expected = getExpectedDeleteLogsPhrase();
      const typed = (deleteLogsConfirmInput ? deleteLogsConfirmInput.value : '').trim().toUpperCase();
      if (typed !== expected) {
        alert(`Please type "${expected}" to confirm deleting this month's logs.`);
        return;
      }

      window.closeDeleteLogsMonthModal();

      if (window.UiView && typeof UiView.requirePassword === 'function') {
        const verified = await UiView.requirePassword(`permanently purge all activity logs for ${currentMonthKey}`);
        if (!verified) return;
      }

      confirmDeleteLogsBtn.innerHTML = '<span class="spinner"></span> Deleting...';
      confirmDeleteLogsBtn.classList.add('loading');
      confirmDeleteLogsBtn.disabled = true;

      try {
        const deletedCount = await ActivityLogModel.deleteByMonth(currentMonthKey);
        // Record the purge itself in activity_logs so the audit trail remains tamper-evident
        await ActivityLogModel.log('LOGS_DELETE_MONTH', 'Data', {
          targetId:    currentMonthKey,
          targetLabel: `Month ${currentMonthKey}`,
          details:     { purgedMonth: currentMonthKey, deletedCount }
        });

        window.closeDeleteLogsMonthModal();
        UiView.showToast('warning', 'Monthly Logs Deleted', `Deleted ${deletedCount} log entries from ${currentMonthKey}.`);
        await loadMonthLogs(currentMonthKey);
      } catch (err) {
        Logger.error(LAYER, 'Delete monthly logs failed:', err);
        UiView.showToast('error', 'Error', 'Failed to delete monthly logs.');
      } finally {
        confirmDeleteLogsBtn.innerHTML = 'Delete Month Logs';
        confirmDeleteLogsBtn.classList.remove('loading');
        confirmDeleteLogsBtn.disabled = false;
      }
    });
  }

  function filterByActor(uid) {
    filterActorUid = uid || 'all';
    currentPage = 1;
    if (logAccountFilter) logAccountFilter.value = filterActorUid;
    loadMonthLogs(currentMonthKey);
  }

  window.ActivityLogController = {
    loadMonthLogs,
    populateAccountFilterOptions,
    filterByActor,
    formatDetailsSummary
  };
})();

