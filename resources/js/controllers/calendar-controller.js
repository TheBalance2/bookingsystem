/* ============================================================
   Calendar Controller — San Isidro College Reservation System
   Controller Layer (js/controllers/calendar-controller.js)
   Coordinates FacilityModel, BookingModel, and CalendarView on
   index.html using a single synchronized facility/vehicle
   color map for calendar events, legend, and availability modal.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'CalendarController';
  let bookingPolicy = (window.SettingsModel && typeof SettingsModel.normalizeBookingPolicy === 'function')
    ? SettingsModel.normalizeBookingPolicy(window.SIC_BOOKING_POLICY)
    : { enforceWorkingHours: true, enforceAdvanceNotice: true, allowBackdateBooking: false };

  if (window.SettingsModel && typeof SettingsModel.listenSystemConfig === 'function') {
    SettingsModel.listenSystemConfig(cfg => {
      bookingPolicy = SettingsModel.normalizeBookingPolicy(cfg);
    });
  }

  const DEFAULT_FACILITIES = [
    { name: 'Gymnasium',               description: '', capacity: '' },
    { name: 'Chapel',                  description: '', capacity: '' },
    { name: 'Guest House/College H.E', description: '', capacity: '' },
    { name: 'Field/Oval',              description: '', capacity: '' },
    { name: 'SDMC Conference Room',    description: '', capacity: '' },
    { name: 'Laboratory',              description: '', capacity: '' },
    { name: 'Student Center',          description: '', capacity: '' },
    { name: 'Classroom',               description: '', capacity: '' }
  ];

  let activeFacilities    = [];
  let colorMap            = CalendarView.buildFacilityColorMap(DEFAULT_FACILITIES);
  let allApprovedBookings = [];
  let lastDateClickTime   = 0;

  // Navbar scroll & mobile toggle are handled centrally by js/core/navbar.js

  // Event & Date availability modal close helpers
  function closeEventModal() {
    const el = document.getElementById('eventModal');
    if (el) el.classList.remove('visible');
  }

  function closeDateAvailModal() {
    const el = document.getElementById('dateAvailModal');
    if (el) el.classList.remove('visible');
  }

  window.closeEventModal = closeEventModal;
  window.closeDateAvailModal = closeDateAvailModal;

  const eventModalEl     = document.getElementById('eventModal');
  const dateAvailModalEl = document.getElementById('dateAvailModal');
  if (eventModalEl) {
    eventModalEl.addEventListener('click', (e) => {
      if (e.target === e.currentTarget) closeEventModal();
    });
  }
  if (dateAvailModalEl) {
    dateAvailModalEl.addEventListener('click', (e) => {
      if (e.target === e.currentTarget) closeDateAvailModal();
    });
  }

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      closeEventModal();
      closeDateAvailModal();
    }
  });

  window.goToBooking = function (date, facilityEncoded) {
    const facility = decodeURIComponent(facilityEncoded);
    const rel = `portal?tab=newBooking&date=${encodeURIComponent(date)}&facility=${encodeURIComponent(facility)}`;
    window.location.href = window.ApiClient ? ApiClient.url(rel) : rel;
  };

  const calendarEl = document.getElementById('calendar');
  if (!calendarEl) return;

  const calendar = CalendarView.createCalendar(calendarEl, {
    onEventClick(event) {
      CalendarView.renderEventDetailsModal(event);
    },
    onDateClick(dateStr) {
      lastDateClickTime = Date.now();
      openDateAvailability(dateStr);
    }
  });

  function applyFacilitiesAndRefreshColors(facilities) {
    activeFacilities = (facilities && facilities.length > 0)
      ? facilities.map(f => ({
          name:        f.name,
          description: f.description || '',
          capacity:    f.capacity || '',
          color:       f.color || ''
        }))
      : DEFAULT_FACILITIES.slice();

    colorMap = CalendarView.buildFacilityColorMap(activeFacilities);
    CalendarView.renderCalendarLegend(activeFacilities, colorMap);

    // Re-render calendar events immediately once facilities finish loading so colors
    // are ALWAYS 100% synchronized regardless of whether bookings or facilities loaded first.
    if (allApprovedBookings.length > 0) {
      CalendarView.renderApprovedEvents(calendar, allApprovedBookings, colorMap);
    }
  }

  function loadFacilities() {
    return FacilityModel.getActive()
      .then(facilities => {
        applyFacilitiesAndRefreshColors(facilities);
      })
      .catch(err => {
        Logger.warn(LAYER, 'Could not load facilities for calendar:', err);
        applyFacilitiesAndRefreshColors(DEFAULT_FACILITIES);
      });
  }

  function openDateAvailability(dateStr) {
    CalendarView.renderDateAvailabilityModal(
      dateStr,
      allApprovedBookings,
      activeFacilities,
      colorMap,
      bookingPolicy
    );
  }

  // Fallback native click listener for day cells
  calendarEl.addEventListener('click', (e) => {
    if (Date.now() - lastDateClickTime < 300) return;
    const dayCell = e.target.closest('.fc-daygrid-day[data-date]');
    if (!dayCell) return;
    if (e.target.closest('.fc-event')) return;
    const dateStr = dayCell.getAttribute('data-date');
    if (dateStr) openDateAvailability(dateStr);
  });

  // Listen to bookings via BookingModel
  try {
    BookingModel.listenApprovedAndPending(
      (bookings) => {
        allApprovedBookings = bookings;
        CalendarView.renderApprovedEvents(calendar, bookings, colorMap);
      },
      (err) => {
        Logger.warn(LAYER, 'Calendar listener error:', err);
      }
    );
  } catch (err) {
    Logger.warn(LAYER, 'Calendar listener unavailable. Calendar will run in demo mode.', err);
    CalendarView.renderDemoEvents(calendar, colorMap);
  }

  loadFacilities();
})();
