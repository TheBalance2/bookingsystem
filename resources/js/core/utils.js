/* ============================================================
   Shared Utilities — San Isidro College Reservation System
   Core Layer (js/core/utils.js)
   Single source of truth for sanitizers, date/time formatters,
   sequential ID formatting, and input validators.
   ============================================================ */

(function () {
  'use strict';

  const DEFAULT_BOOKING_ID_PREFIX = 'SIC';
  const DEFAULT_BOOKING_ID_YEAR   = '2026';
  const SHORT_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

  // Escape HTML to prevent XSS when inserting untrusted text into innerHTML
  function escapeHtml(str) {
    if (str === undefined || str === null) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  // Allow only safe URL schemes for src/href (http(s), data:image, and data:application/pdf)
  function sanitizeUrl(url) {
    if (!url) return '';
    const s = String(url).trim();
    if (
      s.startsWith('http://') ||
      s.startsWith('https://') ||
      s.startsWith('data:image/') ||
      s.startsWith('data:application/pdf')
    ) return s;
    return '';
  }

  // Convert 24h time "08:00" to 12h format "8:00 AM"
  function formatTime12(time, fallback = '—') {
    if (!time) return fallback;
    if (/am|pm/i.test(time)) return time;
    const parts = String(time).split(':');
    if (parts.length < 2) return time;
    const h = parseInt(parts[0], 10);
    const m = parseInt(parts[1], 10);
    if (isNaN(h) || isNaN(m)) return time;
    const ampm = h >= 12 ? 'PM' : 'AM';
    const h12 = h % 12 || 12;
    return `${h12}:${String(m).padStart(2, '0')} ${ampm}`;
  }

  // Format a time range in 12h format: "8:00 AM – 12:00 PM"
  function formatTimeRange12(startTime, endTime, separator = ' – ', fallback = '—') {
    if (!startTime && !endTime) return fallback;
    if (startTime && !endTime) return formatTime12(startTime, fallback);
    if (!startTime && endTime) return formatTime12(endTime, fallback);
    return `${formatTime12(startTime, fallback)}${separator}${formatTime12(endTime, fallback)}`;
  }

  // Convert "HH:MM" to minutes since midnight (number)
  function timeToMinutes(time) {
    if (!time || typeof time !== 'string') return NaN;
    const parts = time.split(':').map(Number);
    if (parts.length < 2 || Number.isNaN(parts[0]) || Number.isNaN(parts[1])) return NaN;
    return parts[0] * 60 + parts[1];
  }

  // Local "YYYY-MM-DD" (avoids the UTC shift of toISOString)
  function getLocalDateStr(d = new Date()) {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  }

  // "YYYY-MM-DD" + "HH:MM" -> epoch ms (local time)
  function toDateTimeMs(dateStr, timeStr) {
    if (!dateStr || !timeStr) return NaN;
    return new Date(`${dateStr}T${timeStr}`).getTime();
  }

  // Human-friendly date range: "Oct 18, 2026" / "Oct 18-20, 2026" / "Oct 30 - Nov 2, 2026"
  function formatDateRange(startDate, endDate) {
    const parse = s => {
      const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s || '');
      return m ? { y: +m[1], m: +m[2] - 1, d: +m[3] } : null;
    };
    const s = parse(startDate);
    if (!s) return startDate || '';
    const e = parse(endDate) || s;

    if (!endDate || startDate === endDate) return `${SHORT_MONTHS[s.m]} ${s.d}, ${s.y}`;
    if (s.y === e.y && s.m === e.m) return `${SHORT_MONTHS[s.m]} ${s.d}-${e.d}, ${s.y}`;
    if (s.y === e.y) return `${SHORT_MONTHS[s.m]} ${s.d} - ${SHORT_MONTHS[e.m]} ${e.d}, ${s.y}`;
    return `${SHORT_MONTHS[s.m]} ${s.d}, ${s.y} - ${SHORT_MONTHS[e.m]} ${e.d}, ${e.y}`;
  }

  // Format a date object, timestamp, or ISO date string to "Oct 28, 2026"
  function formatFilingDate(inputDate) {
    if (!inputDate) inputDate = new Date();
    let d;
    if (inputDate instanceof Date) {
      d = inputDate;
    } else if (inputDate && typeof inputDate.toDate === 'function') {
      d = inputDate.toDate();
    } else if (typeof inputDate === 'string' || typeof inputDate === 'number') {
      d = new Date(inputDate);
    }
    if (!d || isNaN(d.getTime())) return String(inputDate);
    return `${SHORT_MONTHS[d.getMonth()]} ${d.getDate()}, ${d.getFullYear()}`;
  }

  function getFilingDate(data) {
    if (!data) return formatFilingDate(new Date());
    if (data.filingDate) return data.filingDate;
    if (data.dateSubmitted) return formatFilingDate(data.dateSubmitted);
    if (data.createdAt) return formatFilingDate(data.createdAt);
    return formatFilingDate(new Date());
  }

  // Format vehicle array or comma-separated string into display text
  function formatVehicleList(vehicleValue) {
    if (!vehicleValue) return '';
    if (Array.isArray(vehicleValue)) return vehicleValue.filter(Boolean).join(', ');
    return String(vehicleValue);
  }

  function getBookingVehicleArray(booking) {
    const raw = booking && booking.vehicle;
    if (!raw) return [];
    if (Array.isArray(raw)) return raw.map(v => String(v || '').trim()).filter(Boolean);
    return String(raw).split(',').map(v => v.trim()).filter(Boolean);
  }

  function isVehicleBooking(booking) {
    if (!booking) return false;
    return booking.facility === 'Vehicle' || getBookingVehicleArray(booking).length > 0;
  }

  function isClassroomFacilityName(name) {
    return /^class\s*rooms?$/i.test(String(name || '').trim());
  }

  function normalizeFacilityVisibility(val) {
    const v = String(val || '').trim().toLowerCase();
    if (v === 'internal' || v === 'external') return v;
    return 'both';
  }

  function formatFacilityVisibilityLabel(val) {
    const v = normalizeFacilityVisibility(val);
    if (v === 'internal') return 'Internal Only';
    if (v === 'external') return 'External Only';
    return 'Both Forms';
  }

  function getBookingLocation(booking, fallback = '—') {
    if (!booking) return fallback;
    if (booking.facility && booking.facility !== 'Vehicle') {
      if (booking.classroom) {
        return `${booking.facility} (${booking.classroom})`;
      }
      return booking.facility;
    }
    return formatVehicleList(booking.vehicle) || booking.facility || fallback;
  }

  // Combine name parts into "LastName, FirstName M.I." format
  function formatCombinedName(lastName, firstName, middleInitial) {
    const last = (lastName || '').trim();
    const first = (firstName || '').trim();
    let mi = (middleInitial || '').trim();

    if (/^(n\/?a|n\.a\.?|none|-|\.)$/i.test(mi)) {
      mi = '';
    } else if (mi) {
      mi = mi.toUpperCase();
      if (!mi.endsWith('.')) {
        mi += '.';
      }
    }

    const firstAndMi = [first, mi].filter(Boolean).join(' ');
    if (last && firstAndMi) {
      return `${last}, ${firstAndMi}`;
    }
    return last || firstAndMi || '';
  }

  // Parse a combined full name ("Dela Cruz, Juan P." or "CHRISTIAN JAY A. PANCHACALA")
  // into { lastName, firstName, middleInitial } (middleInitial defaults to 'N/A').
  function parseFullNameParts(fullName) {
    const raw = String(fullName || '').trim();
    if (!raw) return { lastName: '', firstName: '', middleInitial: 'N/A' };

    const cleanMi = (token) => {
      const stripped = String(token || '').trim().replace(/\.+$/, '');
      return orNA(stripped);
    };

    if (raw.includes(',')) {
      const commaIdx = raw.indexOf(',');
      const lastName = raw.slice(0, commaIdx).trim();
      const rightTokens = raw.slice(commaIdx + 1).trim().split(/\s+/).filter(Boolean);
      let middleInitial = 'N/A';
      if (rightTokens.length >= 2) {
        const lastTok = rightTokens[rightTokens.length - 1];
        if (/^(n\/?a|n\.a\.?|none|-|\.|[a-z]\.?)$/i.test(lastTok)) {
          middleInitial = cleanMi(lastTok);
          rightTokens.pop();
        }
      }
      return { lastName, firstName: rightTokens.join(' '), middleInitial };
    }

    const tokens = raw.split(/\s+/).filter(Boolean);
    if (tokens.length === 1) {
      return { lastName: tokens[0], firstName: '', middleInitial: 'N/A' };
    }
    if (tokens.length === 2) {
      return { lastName: tokens[1], firstName: tokens[0], middleInitial: 'N/A' };
    }

    let miIndex = -1;
    for (let i = tokens.length - 2; i >= 1; i--) {
      if (/^[a-z]\.?$/i.test(tokens[i])) {
        miIndex = i;
        break;
      }
    }
    if (miIndex !== -1) {
      return {
        lastName:      tokens.slice(miIndex + 1).join(' '),
        firstName:     tokens.slice(0, miIndex).join(' '),
        middleInitial: cleanMi(tokens[miIndex])
      };
    }

    return {
      lastName:      tokens[tokens.length - 1],
      firstName:     tokens.slice(0, -1).join(' '),
      middleInitial: 'N/A'
    };
  }

  function getBookingRequesterName(b, fallback = '—') {
    if (!b) return fallback;
    if (b.name) return b.name;
    if (b.lastName || b.firstName) {
      const mi = b.middleInitial ? (b.middleInitial.endsWith('.') ? b.middleInitial : b.middleInitial + '.') : '';
      const firstMi = [b.firstName, mi].filter(Boolean).join(' ');
      return b.lastName ? `${b.lastName}, ${firstMi}` : firstMi;
    }
    return b.contactPerson || fallback;
  }

  // Format sequential booking ID (e.g. SIC-2026-001)
  function formatSequentialBookingId(prefix, year, seq) {
    const cleanPrefix = String(prefix || DEFAULT_BOOKING_ID_PREFIX).trim().toUpperCase() || DEFAULT_BOOKING_ID_PREFIX;
    const cleanYear   = String(year || DEFAULT_BOOKING_ID_YEAR).trim() || DEFAULT_BOOKING_ID_YEAR;
    const parsedSeq   = Number(seq);
    const cleanSeq    = (Number.isFinite(parsedSeq) && parsedSeq >= 1) ? Math.floor(parsedSeq) : 1;
    return `${cleanPrefix}-${cleanYear}-${String(cleanSeq).padStart(3, '0')}`;
  }

  function sanitizeIdSegment(raw) {
    return String(raw || '')
      .trim()
      .toUpperCase()
      .replace(/[^A-Z0-9-]+/g, '')
      .replace(/^-+|-+$/g, '');
  }

  function isValidEmail(email) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(email || '').trim());
  }

  function isAllowedInternalEmail(email) {
    return /^[^\s@]+@(sic\.edu\.ph|gmail\.com)$/i.test(String(email || '').trim());
  }

  function isDigitsOnly(str) {
    return /^\d+$/.test(String(str).trim());
  }

  function isValidPhMobile(str) {
    return /^09\d{9}$/.test(String(str || '').trim());
  }

  function formatStatusLabel(status, fallback = '—') {
    const s = String(status || '').trim();
    if (!s) return fallback;
    if (s === 'Rejected') return 'Denied';
    return s;
  }

  function isValidPersonCount(value) {
    return /^\d+$/.test(String(value).trim()) && parseInt(value, 10) >= 1;
  }

  function stripNonDigitsInput(el) {
    if (!el) return;
    el.addEventListener('input', () => {
      const cleaned = el.value.replace(/\D+/g, '');
      if (el.value !== cleaned) el.value = cleaned;
    });
  }

  function orNA(value) {
    const cleaned = String(value === undefined || value === null ? '' : value).trim().toUpperCase();
    if (!cleaned || /^(N\/?A|N\.A\.?|NONE|-|\.)$/i.test(cleaned)) return 'N/A';
    return cleaned;
  }

  function isEmptyOrNA(value) {
    const cleaned = String(value === undefined || value === null ? '' : value).trim();
    return !cleaned || /^(n\/?a|n\.a\.?|none|-|\.)$/i.test(cleaned);
  }

  function formatExternalOrganization(agencyName, officeName) {
    const parts = [agencyName, officeName]
      .map(v => String(v || '').trim())
      .filter(v => !isEmptyOrNA(v));
    return parts.length > 0 ? parts.join(' - ') : 'N/A';
  }

  const ICON_SVGS = {
    view:       '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>',
    approve:    '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>',
    deny:       '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>',
    edit:       '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>',
    delete:     '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>',
    restore:    '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>',
    activate:   '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
    deactivate: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18.36 6.64a9 9 0 1 1-12.73 0"/><line x1="12" y1="2" x2="12" y2="12"/></svg>',
    key:        '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>',
    logs:       '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>'
  };

  function iconButton({ icon = 'view', label = '', onclick = '', variant = 'view', disabled = false, extraClass = '' } = {}) {
    const safeLabel   = escapeHtml(label);
    const safeVariant = String(variant || 'view').replace(/[^a-z0-9_-]/gi, '');
    const safeExtra   = extraClass ? ' ' + String(extraClass).replace(/[^a-z0-9 _-]/gi, '') : '';
    const svg         = ICON_SVGS[icon] || ICON_SVGS.view;
    const onclickAttr = onclick ? ` onclick="${onclick}"` : '';
    const disabledAttr = disabled ? ' disabled' : '';
    return `<button type="button" class="icon-btn icon-btn--${safeVariant}${safeExtra}"${onclickAttr}${disabledAttr} title="${safeLabel}" aria-label="${safeLabel}">${svg}</button>`;
  }

  function getBookingSubmittedMs(b) {
    if (!b) return 0;
    const ts = b.createdAt;
    if (ts) {
      if (typeof ts.toMillis === 'function') return ts.toMillis();
      if (typeof ts === 'object' && typeof ts.seconds === 'number') return ts.seconds * 1000;
      const parsed = new Date(ts).getTime();
      if (!Number.isNaN(parsed)) return parsed;
    }
    if (b.dateSubmitted) {
      const parsed = new Date(b.dateSubmitted).getTime();
      if (!Number.isNaN(parsed)) return parsed;
    }
    return 0;
  }

  function formatSubmittedDateTime(b) {
    const ms = getBookingSubmittedMs(b);
    if (ms > 0) {
      const d = new Date(ms);
      const dateStr = `${SHORT_MONTHS[d.getMonth()]} ${d.getDate()}, ${d.getFullYear()}`;
      const hasTime = Boolean(b && b.createdAt);
      if (hasTime) {
        const h = d.getHours();
        const m = d.getMinutes();
        const ampm = h >= 12 ? 'PM' : 'AM';
        const h12 = h % 12 || 12;
        const timeStr = `${h12}:${String(m).padStart(2, '0')} ${ampm}`;
        return { date: dateStr, time: timeStr, full: `${dateStr} · ${timeStr}`, ms };
      }
      return { date: dateStr, time: '', full: dateStr, ms };
    }
    const fallback = (b && b.dateSubmitted) ? String(b.dateSubmitted) : '—';
    return { date: fallback, time: '', full: fallback, ms: 0 };
  }

  function formatRelativeTime(ts) {
    if (!ts) return '';
    const diffSec = Math.max(0, Math.floor((Date.now() - ts) / 1000));
    if (diffSec < 45) return 'Just now';
    const diffMin = Math.floor(diffSec / 60);
    if (diffMin < 60) return `${diffMin}m ago`;
    const diffHr = Math.floor(diffMin / 60);
    if (diffHr < 24) return `${diffHr}h ago`;
    const d = new Date(ts);
    return d.toLocaleDateString(undefined, { month: 'short', day: 'numeric' });
  }

  function setPasswordToggleState(btn, input, isVisible) {
    if (input) input.type = isVisible ? 'text' : 'password';
    if (!btn) return;
    const label = isVisible ? 'Hide password' : 'Show password';
    btn.classList.toggle('is-visible', isVisible);
    btn.setAttribute('aria-label', label);
    btn.setAttribute('title', label);
    btn.setAttribute('aria-pressed', String(isVisible));
  }

  function resetPasswordToggles(root) {
    const scope = root && typeof root.querySelectorAll === 'function' ? root : (typeof document !== 'undefined' ? document : null);
    if (!scope) return;
    scope.querySelectorAll('[data-password-toggle]').forEach(btn => {
      const targetId = btn.getAttribute('data-password-toggle');
      const input = targetId ? document.getElementById(targetId) : null;
      setPasswordToggleState(btn, input, false);
    });
  }

  if (typeof document !== 'undefined') {
    document.addEventListener('click', (e) => {
      const btn = e.target && typeof e.target.closest === 'function'
        ? e.target.closest('[data-password-toggle]')
        : null;
      if (!btn) return;
      const targetId = btn.getAttribute('data-password-toggle');
      if (!targetId) return;
      const input = document.getElementById(targetId);
      if (!input) return;
      setPasswordToggleState(btn, input, input.type === 'password');
    });
  }

  window.Utils = {
    DEFAULT_BOOKING_ID_PREFIX,
    DEFAULT_BOOKING_ID_YEAR,
    escapeHtml,
    sanitizeUrl,
    formatTime12,
    formatTimeRange12,
    timeToMinutes,
    getLocalDateStr,
    toDateTimeMs,
    formatDateRange,
    formatFilingDate,
    getFilingDate,
    formatVehicleList,
    getBookingVehicleArray,
    isVehicleBooking,
    isClassroomFacilityName,
    normalizeFacilityVisibility,
    formatFacilityVisibilityLabel,
    getBookingLocation,
    formatCombinedName,
    parseFullNameParts,
    getBookingRequesterName,
    formatSequentialBookingId,
    sanitizeIdSegment,
    isValidEmail,
    isAllowedInternalEmail,
    isDigitsOnly,
    isValidPhMobile,
    formatStatusLabel,
    isValidPersonCount,
    stripNonDigitsInput,
    orNA,
    isEmptyOrNA,
    formatExternalOrganization,
    iconButton,
    getBookingSubmittedMs,
    formatSubmittedDateTime,
    formatRelativeTime,
    resetPasswordToggles
  };
})();

