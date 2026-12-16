/* ============================================================
   Calendar View — San Isidro College Reservation System
   View Layer (js/views/calendar-view.js)
   Renders FullCalendar widget, synchronized facility/vehicle
   color map & legend, date availability popup, and event
   details modal on index.html. Never calls the API directly.
   ============================================================ */

(function () {
  'use strict';

  const VEHICLE_COLOR  = '#9f1239'; // Institutional burgundy for school vehicles
  const FALLBACK_COLOR = '#475569'; // Neutral slate for unknown/legacy venues

  // High-contrast, color-distinct non-violet palette (16 unique colors for existing + new facilities)
  const PALETTE = [
    '#1d4ed8', // Institutional Blue (Gymnasium)
    '#854d0e', // Deep Bronze / Ochre (Chapel)
    '#15803d', // Forest Green (Guest House / College H.E)
    '#c2410c', // Burnt Terracotta (Field / Oval)
    '#b91c1c', // Crimson Red (SDMC / SMDC Conference Room)
    '#0f766e', // Deep Teal (Laboratory)
    '#b45309', // Warm Amber (Student Center)
    '#334155', // Charcoal Slate (Classroom)
    '#0369a1', // Cerulean Blue (New facility #9)
    '#1e3a5f', // Deep Harbor Blue (New facility #10)
    '#4d7c0f', // Moss Green (New facility #11)
    '#9a3412', // Rust Copper (New facility #12)
    '#be123c', // Rose Crimson (New facility #13)
    '#115e59', // Pine Teal (New facility #14)
    '#3f6212', // Olive Pine (New facility #15)
    '#713f12'  // Espresso Brown (New facility #16)
  ];

  // Canonical default colors keyed by normalized facility name
  const CANONICAL_DEFAULTS = {
    'gymnasium':               '#1d4ed8',
    'chapel':                  '#854d0e',
    'guest house/college h.e': '#15803d',
    'field/oval':              '#c2410c',
    'sdmc conference room':    '#b91c1c',
    'laboratory':              '#0f766e',
    'student center':          '#b45309',
    'classroom':               '#334155'
  };

  function normalizeFacilityKey(name) {
    const clean = String(name || '').trim().toLowerCase().replace(/\s*\/\s*/g, '/').replace(/\s+/g, ' ');
    if (!clean) return '';
    // Unify conference room naming variations (SDMC / SMDC / Conference Room)
    if (clean === 'conference room' || clean === 'smdc conference room' || clean === 'sdmc conference room') {
      return 'sdmc conference room';
    }
    if (/^class\s*rooms?$/.test(clean)) {
      return 'classroom';
    }
    return clean;
  }

  function generateOverflowColor(index) {
    // Deterministic high-contrast HSL color if more than 16 facilities ever exist
    const hue = (index * 137.508) % 360;
    return `hsl(${Math.round(hue)}, 68%, 42%)`;
  }

  function buildFacilityColorMap(facilities) {
    const exact   = {};
    const byNorm  = {};
    const used    = new Set([VEHICLE_COLOR.toLowerCase()]);

    // Pre-seed known defaults so historical bookings always match even before/after edits,
    // and reserve their colors so new custom facilities never collide with historical events.
    Object.keys(CANONICAL_DEFAULTS).forEach(normKey => {
      const c = CANONICAL_DEFAULTS[normKey];
      byNorm[normKey] = c;
      used.add(c.toLowerCase());
    });

    const list = Array.isArray(facilities) ? facilities : [];

    // Pass 1: assign known canonical colors (or explicit facility.color if present)
    list.forEach(f => {
      if (!f || !f.name) return;
      const name = String(f.name).trim();
      const norm = normalizeFacilityKey(name);
      const explicit = f.color && String(f.color).trim();
      if (explicit) {
        exact[name]  = explicit;
        byNorm[norm] = explicit;
        used.add(explicit.toLowerCase());
      } else if (CANONICAL_DEFAULTS[norm]) {
        const c = CANONICAL_DEFAULTS[norm];
        exact[name]  = c;
        byNorm[norm] = c;
        used.add(c.toLowerCase());
      }
    });

    // Pass 2: assign every newly added/custom facility the next unused distinct color
    let overflowIdx = 0;
    list.forEach(f => {
      if (!f || !f.name) return;
      const name = String(f.name).trim();
      if (exact[name]) return;
      const norm = normalizeFacilityKey(name);

      let chosen = PALETTE.find(c => !used.has(c.toLowerCase()));
      if (!chosen) {
        chosen = generateOverflowColor(list.length + overflowIdx++);
      }
      exact[name]  = chosen;
      byNorm[norm] = chosen;
      used.add(chosen.toLowerCase());
    });

    return {
      exact,
      byNorm,
      vehicleColor: VEHICLE_COLOR,
      fallbackColor: FALLBACK_COLOR
    };
  }

  function getFacilityColor(facilityName, colorMap) {
    if (!colorMap) return FALLBACK_COLOR;
    const raw = String(facilityName || '').trim();
    if (!raw) return colorMap.fallbackColor || FALLBACK_COLOR;
    if (colorMap.exact && colorMap.exact[raw]) {
      return colorMap.exact[raw];
    }
    const norm = normalizeFacilityKey(raw);
    if (norm && colorMap.byNorm && colorMap.byNorm[norm]) {
      return colorMap.byNorm[norm];
    }
    // Support legacy flat map shape { [facilityName]: '#hex' }
    if (colorMap[raw]) return colorMap[raw];
    return colorMap.fallbackColor || FALLBACK_COLOR;
  }

  function resolveBookingColor(booking, colorMap) {
    const facName = String((booking && booking.facility) || '').trim();
    if (facName && facName.toLowerCase() !== 'vehicle') {
      return getFacilityColor(facName, colorMap);
    }
    if (
      facName.toLowerCase() === 'vehicle' ||
      (booking && typeof Utils !== 'undefined' && typeof Utils.isVehicleBooking === 'function' && Utils.isVehicleBooking(booking))
    ) {
      return (colorMap && colorMap.vehicleColor) || VEHICLE_COLOR;
    }
    return (colorMap && colorMap.fallbackColor) || FALLBACK_COLOR;
  }

  function renderCalendarLegend(facilities, colorMap) {
    const calendarLegend = document.querySelector('.calendar-legend');
    if (!calendarLegend) return;

    const list = Array.isArray(facilities) ? facilities : [];
    const itemsHtml = list.map(f => {
      const color = getFacilityColor(f.name, colorMap);
      return `
        <div class="legend-item">
          <span class="legend-dot" style="background:${color}" aria-hidden="true"></span>
          ${Utils.escapeHtml(f.name)}
        </div>
      `;
    });

    const vehColor = (colorMap && colorMap.vehicleColor) || VEHICLE_COLOR;
    itemsHtml.push(`
      <div class="legend-item">
        <span class="legend-dot" style="background:${vehColor}" aria-hidden="true"></span>
        Vehicle
      </div>
    `);

    calendarLegend.innerHTML = itemsHtml.join('');
  }

  function injectDayCellStyles() {
    const style = document.createElement('style');
    style.textContent = `
      .fc .fc-daygrid-day { cursor: pointer; }
      .fc .fc-daygrid-day:hover { background: rgba(14, 34, 68, 0.04) !important; }
    `;
    document.head.appendChild(style);
  }

  function createCalendar(calendarEl, { onEventClick, onDateClick }) {
    const calendar = new FullCalendar.Calendar(calendarEl, {
      initialView: 'dayGridMonth',
      headerToolbar: {
        left:   'prev,next today',
        center: 'title',
        right:  'dayGridMonth,timeGridWeek'
      },
      height: 'auto',
      nowIndicator: true,
      selectable: false,
      editable: false,
      eventDisplay: 'block',
      eventTimeFormat: {
        hour:   '2-digit',
        minute: '2-digit',
        hour12: true
      },
      eventClick(info) {
        if (typeof onEventClick === 'function') onEventClick(info.event);
      },
      dateClick(info) {
        if (typeof onDateClick === 'function') onDateClick(info.dateStr);
      },
      events: []
    });

    calendar.render();
    injectDayCellStyles();
    return calendar;
  }

  function renderApprovedEvents(calendar, bookings, colorMap) {
    calendar.getEvents().forEach(e => e.remove());

    (bookings || []).forEach(d => {
      if (d.status !== 'Approved' || d.archived === true) return;
      const color = resolveBookingColor(d, colorMap);
      const sDate = d.startDate || d.date;
      const eDate = d.endDate || sDate;
      const location = Utils.getBookingLocation(d, 'Vehicle');

      calendar.addEvent({
        id:              d.id,
        title:           location + (d.userType ? ' — ' + d.userType : ' — Reserved'),
        start:           sDate + 'T' + d.startTime,
        end:             eDate + 'T' + d.endTime,
        backgroundColor: color,
        borderColor:     color,
        textColor:       '#ffffff',
        extendedProps: {
          facility:  location,
          userType:  d.userType || '—',
          startDate: sDate,
          endDate:   eDate,
          startTime: d.startTime,
          endTime:   d.endTime
        }
      });
    });
  }

  function renderDemoEvents(calendar, colorMap) {
    const today = new Date();
    const yyyy  = today.getFullYear();
    const mm    = String(today.getMonth() + 1).padStart(2, '0');
    const dd    = String(today.getDate()).padStart(2, '0');
    const base  = `${yyyy}-${mm}`;

    const demoData = [
      { title: 'Gymnasium — Internal',               fac: 'Gymnasium',               start: `${base}-${dd}T08:00`,                                               end: `${base}-${dd}T12:00`,                                               userType: 'Internal' },
      { title: 'Chapel — Internal',                  fac: 'Chapel',                  start: `${base}-${String(Math.min(28, today.getDate() + 2)).padStart(2, '0')}T13:00`, end: `${base}-${String(Math.min(28, today.getDate() + 2)).padStart(2, '0')}T16:00`, userType: 'Internal' },
      { title: 'Guest House/College H.E — External', fac: 'Guest House/College H.E', start: `${base}-${String(Math.min(28, today.getDate() + 4)).padStart(2, '0')}T09:00`, end: `${base}-${String(Math.min(28, today.getDate() + 4)).padStart(2, '0')}T11:30`, userType: 'External' },
      { title: 'SDMC Conference Room — Internal',    fac: 'SDMC Conference Room',    start: `${base}-${String(Math.min(28, today.getDate() + 1)).padStart(2, '0')}T14:00`, end: `${base}-${String(Math.min(28, today.getDate() + 1)).padStart(2, '0')}T15:30`, userType: 'Internal' },
      { title: 'Field/Oval — External',              fac: 'Field/Oval',              start: `${base}-${String(Math.min(28, today.getDate() + 5)).padStart(2, '0')}T10:00`, end: `${base}-${String(Math.min(28, today.getDate() + 5)).padStart(2, '0')}T12:00`, userType: 'External' }
    ];

    demoData.forEach(item => {
      const color = getFacilityColor(item.fac, colorMap);
      calendar.addEvent({
        title:           item.title,
        start:           item.start,
        end:             item.end,
        backgroundColor: color,
        borderColor:     color,
        textColor:       '#ffffff',
        extendedProps:   { facility: item.fac, userType: item.userType }
      });
    });
  }

  function getManilaTodayStr() {
    try {
      const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Manila',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit'
      }).formatToParts(new Date());
      const map = {};
      parts.forEach(p => { if (p.type !== 'literal') map[p.type] = p.value; });
      if (map.year && map.month && map.day) {
        return `${map.year}-${map.month}-${map.day}`;
      }
    } catch (_) {}
    return Utils.getLocalDateStr(new Date());
  }

  function addDaysToYmd(ymd, days) {
    const parts = String(ymd || '').split('-').map(Number);
    if (parts.length !== 3 || parts.some(Number.isNaN)) return '';
    const dt = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2] + days));
    return `${dt.getUTCFullYear()}-${String(dt.getUTCMonth() + 1).padStart(2, '0')}-${String(dt.getUTCDate()).padStart(2, '0')}`;
  }

  function renderDateAvailabilityModal(dateStr, allApprovedBookings, activeFacilities, colorMap, bookingPolicy) {
    const modal   = document.getElementById('dateAvailModal');
    const title   = document.getElementById('dateAvailTitle');
    const content = document.getElementById('dateAvailContent');
    if (!modal || !title || !content) return;

    const dateObj = new Date(dateStr + 'T00:00:00');
    const options = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' };
    title.textContent = dateObj.toLocaleDateString('en-US', options);

    const policy = (window.SettingsModel && typeof SettingsModel.normalizeBookingPolicy === 'function')
      ? SettingsModel.normalizeBookingPolicy(bookingPolicy)
      : {
          enforceWorkingHours: true,
          enforceAdvanceNotice: bookingPolicy && bookingPolicy.enforceAdvanceNotice !== undefined ? Boolean(bookingPolicy.enforceAdvanceNotice) : true,
          allowBackdateBooking: Boolean(bookingPolicy && bookingPolicy.allowBackdateBooking)
        };

    const todayStr = getManilaTodayStr();
    const minNoticeStr = addDaysToYmd(todayStr, 3);
    const isPast = !policy.allowBackdateBooking && (dateStr < todayStr);
    const isTooClose = policy.enforceAdvanceNotice && (dateStr >= todayStr && dateStr < minNoticeStr);

    const dayBookings = allApprovedBookings.filter(b => {
      if (!b || b.archived === true) return false;
      const s = b.startDate || b.date;
      const e = b.endDate || s;
      return dateStr >= s && dateStr <= e;
    });

    if (activeFacilities.length === 0) {
      content.innerHTML = '<p style="text-align:center; color:var(--gray-400); padding:var(--space-xl);">No facilities available. Please check back later.</p>';
      modal.classList.add('visible');
      return;
    }

    let html = '<div class="avail-grid">';

    activeFacilities.forEach((facility) => {
      const normTarget = normalizeFacilityKey(facility.name);
      const facilityBookings = dayBookings.filter(b => normalizeFacilityKey(b.facility) === normTarget);
      const bookingCount = facilityBookings.length;
      const color = getFacilityColor(facility.name, colorMap);

      let statusLabel, statusClass, isClickable;
      if (isPast) {
        statusLabel = 'Past Date';
        statusClass = 'avail-past';
        isClickable = false;
      } else if (isTooClose) {
        statusLabel = 'Unavailable (3-day notice required)';
        statusClass = 'avail-past';
        isClickable = false;
      } else if (bookingCount === 0) {
        statusLabel = 'Available All Day';
        statusClass = 'avail-free';
        isClickable = true;
      } else {
        statusLabel = `${bookingCount} booking${bookingCount > 1 ? 's' : ''} — Partially Available`;
        statusClass = 'avail-partial';
        isClickable = true;
      }

      let slotsHtml = '';
      if (facilityBookings.length > 0) {
        slotsHtml = '<div class="avail-slots">';
        facilityBookings.forEach(b => {
          slotsHtml += `<span class="avail-slot-chip">${Utils.escapeHtml(Utils.formatTime12(b.startTime))} – ${Utils.escapeHtml(Utils.formatTime12(b.endTime))}</span>`;
        });
        slotsHtml += '</div>';
      }

      const clickAttr = isClickable
        ? `onclick="goToBooking('${dateStr}', '${encodeURIComponent(facility.name)}')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();goToBooking('${dateStr}', '${encodeURIComponent(facility.name)}');}" role="button" tabindex="0"`
        : '';

      html += `
        <div class="avail-card ${statusClass} ${isClickable ? 'clickable' : ''}" ${clickAttr}>
          <div class="avail-card-accent" style="background:${color};"></div>
          <div class="avail-card-body">
            <div class="avail-card-header">
              <div>
                <h4 class="avail-card-name">${Utils.escapeHtml(facility.name)}</h4>
                ${facility.capacity ? `<span class="avail-card-capacity">Capacity: ${Utils.escapeHtml(facility.capacity)}</span>` : ''}
              </div>
            </div>
            <div class="avail-card-status ${statusClass}">
              <span class="avail-status-dot"></span>
              ${Utils.escapeHtml(statusLabel)}
            </div>
            ${slotsHtml}
            ${isClickable ? '<div class="avail-card-action">Click to book</div>' : ''}
          </div>
        </div>
      `;
    });

    html += '</div>';

    if (isPast) {
      html += '<p class="avail-past-notice">This date is in the past. You cannot make reservations for past dates.</p>';
    } else if (isTooClose) {
      html += '<p class="avail-past-notice">You must book at least 3 days in advance.</p>';
    }

    content.innerHTML = html;
    modal.classList.add('visible');
  }

  function renderEventDetailsModal(event) {
    const modal   = document.getElementById('eventModal');
    const title   = document.getElementById('modalTitle');
    const details = document.getElementById('modalDetails');
    if (!modal || !title || !details) return;

    const p = event.extendedProps || {};
    const formatDateTime12 = (d, fallbackDate, fallbackTime) => {
      if (d instanceof Date && !isNaN(d.getTime())) {
        const datePart = d.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
        const timePart = Utils.formatTime12(`${d.getHours()}:${String(d.getMinutes()).padStart(2, '0')}`);
        return `${datePart}, ${timePart}`;
      }
      if (fallbackDate) {
        return fallbackTime ? `${fallbackDate}, ${Utils.formatTime12(fallbackTime)}` : fallbackDate;
      }
      return '—';
    };
    const startStr = formatDateTime12(event.start, p.startDate, p.startTime);
    const endStr   = formatDateTime12(event.end, p.endDate, p.endTime);

    title.textContent = p.facility || 'Reservation Details';

    const userTypeClass = (p.userType === 'Internal') ? 'internal' : (p.userType === 'External' ? 'external' : '');
    const userTypeBadge = userTypeClass
      ? `<span class="type-badge ${userTypeClass}">${Utils.escapeHtml(p.userType)}</span>`
      : Utils.escapeHtml(p.userType || '—');

    details.innerHTML = `
      <div class="detail-row"><span class="detail-label">Type</span><span class="detail-value">${userTypeBadge}</span></div>
      <div class="detail-row"><span class="detail-label">Start Date</span><span class="detail-value">${Utils.escapeHtml(startStr)}</span></div>
      <div class="detail-row"><span class="detail-label">End Date</span><span class="detail-value">${Utils.escapeHtml(endStr)}</span></div>
    `;

    modal.classList.add('visible');
  }

  window.CalendarView = {
    VEHICLE_COLOR,
    PALETTE,
    normalizeFacilityKey,
    buildFacilityColorMap,
    getFacilityColor,
    resolveBookingColor,
    renderCalendarLegend,
    createCalendar,
    renderApprovedEvents,
    renderDemoEvents,
    renderDateAvailabilityModal,
    renderEventDetailsModal
  };
})();
