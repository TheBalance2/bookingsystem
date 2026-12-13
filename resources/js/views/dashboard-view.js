/* ============================================================
   Dashboard View — San Isidro College Reservation System
   View Layer (js/views/dashboard-view.js)
   Renders stats cards, filter dropdowns, bookings table, and
   booking details modal on dashboard.html. Never calls API endpoints directly.
   ============================================================ */

(function () {
  'use strict';

  const BASE_INTERNAL_DEPTS = [
    'Administration',
    'College',
    'IBED',
    'Non-teaching Personnel'
  ];

  const KNOWN_COLLEGE_SCHOOLS = [
    'School of Education',
    'School of Business Administration',
    'School of Office Administration',
    'School of Information Technology',
    'School of Accountancy',
    'School of Nursing',
    'School of Midwifery',
    'School of Arts & Sciences',
    'School of Engineering'
  ];

  function isCollegeSchoolName(name) {
    if (!name) return false;
    const s = String(name).trim();
    if (!s) return false;
    if (KNOWN_COLLEGE_SCHOOLS.some(k => k.toLowerCase() === s.toLowerCase())) return true;
    return /^(School|College)\s+of\b/i.test(s);
  }

  function isCollegeBooking(b) {
    if (!b) return false;
    const pDept = String(b.parentDepartment || '').trim();
    const dept  = String(b.department || '').trim();
    const cSch  = String(b.collegeSchool || '').trim();
    if (pDept.toLowerCase() === 'college' || dept.toLowerCase() === 'college') return true;
    if (cSch) return true;
    return isCollegeSchoolName(dept) || isCollegeSchoolName(pDept);
  }

  function getExternalOrgName(b) {
    if (!b) return '';
    return String(b.agencyName || b.agency || b.organization || '').trim();
  }

  function renderAdminInfo(user, profile) {
    const adminEmail     = document.getElementById('adminEmail');
    const adminAvatar    = document.getElementById('adminAvatar');
    const adminRoleBadge = document.getElementById('adminRoleBadge');
    const effectiveProfile = profile || (window.Session && Session.profile) || null;
    const displayName    = (effectiveProfile && effectiveProfile.fullName)
      ? effectiveProfile.fullName
      : (user && user.email ? user.email : 'Staff');

    if (adminEmail) adminEmail.textContent = displayName;
    if (adminAvatar) adminAvatar.textContent = (displayName || 'A')[0].toUpperCase();
    if (adminRoleBadge) {
      const role = effectiveProfile ? effectiveProfile.role : '';
      adminRoleBadge.textContent = role === 'admin' ? 'Administrator' : 'Facility-In-Charge';
      adminRoleBadge.className = 'role-badge ' + (role === 'admin' ? 'role-badge-admin' : 'role-badge-fic');
      adminRoleBadge.style.display = 'inline-block';
    }
  }

  function renderStats(allBookings) {
    const active   = (allBookings || []).filter(b => b && b.archived !== true);
    const archived = (allBookings || []).filter(b => b && b.archived === true).length;
    const pending  = active.filter(b => b.status === 'Pending' || b.status === 'Pending Payment').length;
    const review   = active.filter(b => b.status === 'Payment Under Review').length;
    const approved = active.filter(b => b.status === 'Approved').length;
    const rejected = active.filter(b => b.status === 'Rejected').length;
    const total    = active.length;

    if (document.getElementById('statPending'))  document.getElementById('statPending').textContent  = pending + review;
    if (document.getElementById('statApproved')) document.getElementById('statApproved').textContent = approved;
    if (document.getElementById('statRejected')) document.getElementById('statRejected').textContent = rejected;
    if (document.getElementById('statTotal'))    document.getElementById('statTotal').textContent    = total;

    if (document.getElementById('countAll'))      document.getElementById('countAll').textContent      = total;
    if (document.getElementById('countPending'))  document.getElementById('countPending').textContent  = pending;
    if (document.getElementById('countReview'))   document.getElementById('countReview').textContent   = review;
    if (document.getElementById('countApproved')) document.getElementById('countApproved').textContent = approved;
    if (document.getElementById('countRejected')) document.getElementById('countRejected').textContent = rejected;
    if (document.getElementById('countArchived')) document.getElementById('countArchived').textContent = archived;

    if (window.BookingModel && typeof BookingModel.buildConflictIndex === 'function') {
      const conflictIndex = BookingModel.buildConflictIndex(allBookings || []);
      window._conflictIndex = conflictIndex;
      if (document.getElementById('countConflicts')) {
        document.getElementById('countConflicts').textContent = conflictIndex.totalConflictingCount;
      }
    }
  }

  function populateFilterDropdowns(allBookings, allFacilities, allVehicles, filterState) {
    const filterFacilityVehicle = document.getElementById('filterFacilityVehicle');
    const filterDeptOrg         = document.getElementById('filterDeptOrg');

    if (filterFacilityVehicle) {
      const prevFacVal = filterState.facility;
      const facilitySet = new Set();
      const vehicleSet  = new Set();

      (allFacilities || []).forEach(f => {
        if (f && f.name) facilitySet.add(String(f.name).trim());
      });
      (allVehicles || []).forEach(v => {
        if (v && v.name) vehicleSet.add(String(v.name).trim());
      });

      allBookings.forEach(b => {
        if (b.facility) facilitySet.add(String(b.facility).trim());
        Utils.getBookingVehicleArray(b).forEach(vName => vehicleSet.add(vName));
      });

      filterFacilityVehicle.innerHTML = '<option value="">All Facilities &amp; Vehicles</option>';

      if (facilitySet.size > 0) {
        const facGroup = document.createElement('optgroup');
        facGroup.label = 'Facilities';
        Array.from(facilitySet).filter(Boolean).forEach(name => {
          const opt = document.createElement('option');
          opt.value = `fac:${name}`;
          opt.textContent = name;
          facGroup.appendChild(opt);
        });
        filterFacilityVehicle.appendChild(facGroup);
      }

      if (vehicleSet.size > 0) {
        const vehGroup = document.createElement('optgroup');
        vehGroup.label = 'Vehicles';

        const anyVehOpt = document.createElement('option');
        anyVehOpt.value = '__any_vehicle__';
        anyVehOpt.textContent = 'All Vehicles (Any)';
        vehGroup.appendChild(anyVehOpt);

        Array.from(vehicleSet).filter(Boolean).forEach(name => {
          const opt = document.createElement('option');
          opt.value = `veh:${name}`;
          opt.textContent = name;
          vehGroup.appendChild(opt);
        });
        filterFacilityVehicle.appendChild(vehGroup);
      }

      const validFacValues = Array.from(filterFacilityVehicle.options).map(o => o.value);
      if (prevFacVal && validFacValues.includes(prevFacVal)) {
        filterFacilityVehicle.value = prevFacVal;
      } else {
        filterState.facility = '';
        filterFacilityVehicle.value = '';
      }
    }

    if (filterDeptOrg) {
      const prevDeptVal      = filterState.deptOrg;
      const parentDeptSet    = new Set(BASE_INTERNAL_DEPTS);
      const officesByCategory = {
        'College': new Set(KNOWN_COLLEGE_SCHOOLS),
        'IBED': new Set(),
        'Non-teaching Personnel': new Set(),
        'Administration': new Set()
      };
      const otherIntDeptSet  = new Set();
      const externalOrgSet   = new Set();

      (window._allDepartments || []).forEach(d => {
        if (d && d.name && officesByCategory[d.category]) {
          officesByCategory[d.category].add(d.name);
        }
      });

      allBookings.forEach(b => {
        const uType = b.userType || 'Internal';
        if (uType === 'External') {
          const org = getExternalOrgName(b);
          if (org) externalOrgSet.add(org);
        } else {
          const pDept = String(b.parentDepartment || '').trim();
          const dept  = String(b.department || '').trim();
          const cSch  = String(b.collegeSchool || '').trim();

          if (pDept && officesByCategory[pDept] && cSch) {
            officesByCategory[pDept].add(cSch);
          } else if (cSch) {
            officesByCategory['College'].add(cSch);
          }

          [pDept, dept].forEach(val => {
            if (!val) return;
            if (BASE_INTERNAL_DEPTS.includes(val)) {
              parentDeptSet.add(val);
            } else if (isCollegeSchoolName(val)) {
              officesByCategory['College'].add(val);
            } else if (pDept && officesByCategory[pDept]) {
              officesByCategory[pDept].add(val);
            } else {
              otherIntDeptSet.add(val);
            }
          });
        }
      });

      filterDeptOrg.innerHTML = '<option value="">All Departments / Orgs</option>';

      const intGroup = document.createElement('optgroup');
      intGroup.label = 'Internal Departments';

      Array.from(parentDeptSet).forEach(dept => {
        const subOffices = Array.from(officesByCategory[dept] || [])
          .filter(Boolean)
          .sort((a, b) => a.localeCompare(b, undefined, { sensitivity: 'base' }));

        const opt = document.createElement('option');
        opt.value = `int:${dept}`;
        opt.textContent = subOffices.length > 0 ? `${dept} (All Offices/Schools)` : dept;
        intGroup.appendChild(opt);

        subOffices.forEach(office => {
          const schoolOpt = document.createElement('option');
          schoolOpt.value = `int:${office}`;
          schoolOpt.textContent = `\u00A0\u00A0— ${office}`;
          intGroup.appendChild(schoolOpt);
        });
      });

      Array.from(otherIntDeptSet)
        .filter(Boolean)
        .sort((a, b) => a.localeCompare(b, undefined, { sensitivity: 'base' }))
        .forEach(dept => {
          const opt = document.createElement('option');
          opt.value = `int:${dept}`;
          opt.textContent = dept;
          intGroup.appendChild(opt);
        });

      filterDeptOrg.appendChild(intGroup);

      if (externalOrgSet.size > 0) {
        const extGroup = document.createElement('optgroup');
        extGroup.label = 'External Organizations';
        Array.from(externalOrgSet)
          .sort((a, b) => a.localeCompare(b, undefined, { sensitivity: 'base' }))
          .forEach(org => {
            const opt = document.createElement('option');
            opt.value = `ext:${org}`;
            opt.textContent = org;
            extGroup.appendChild(opt);
          });
        filterDeptOrg.appendChild(extGroup);
      }

      const validDeptValues = Array.from(filterDeptOrg.options).map(o => o.value);
      if (prevDeptVal && validDeptValues.includes(prevDeptVal)) {
        filterDeptOrg.value = prevDeptVal;
      } else {
        filterState.deptOrg = '';
        filterDeptOrg.value = '';
      }
    }
  }

  function buildPageNumbers(currentPage, totalPages) {
    if (totalPages <= 7) {
      return Array.from({ length: totalPages }, (_, i) => i + 1);
    }
    const pages = [1];
    const start = Math.max(2, currentPage - 1);
    const end   = Math.min(totalPages - 1, currentPage + 1);
    if (start > 2) pages.push('...');
    for (let p = start; p <= end; p++) pages.push(p);
    if (end < totalPages - 1) pages.push('...');
    pages.push(totalPages);
    return pages;
  }

  function renderBookingsTable(filtered, baseTotal, filtersActive, pagination = {}) {
    const tableBody              = document.getElementById('bookingsTableBody');
    const emptyState             = document.getElementById('emptyState');
    const emptyStateTitle        = document.getElementById('emptyStateTitle');
    const emptyStateText         = document.getElementById('emptyStateText');
    const clearBookingFiltersBtn = document.getElementById('clearBookingFiltersBtn');
    const bookingResultsSummary  = document.getElementById('bookingResultsSummary');
    const paginationContainer    = document.getElementById('bookingsPagination');

    const pageSize    = Number(pagination.pageSize) > 0 ? Number(pagination.pageSize) : 10;
    const totalItems  = filtered.length;
    const totalPages  = Math.max(1, Math.ceil(totalItems / pageSize));
    const currentPage = Math.min(Math.max(1, Number(pagination.currentPage) || 1), totalPages);
    const startIdx    = totalItems === 0 ? 0 : (currentPage - 1) * pageSize;
    const endIdx      = Math.min(startIdx + pageSize, totalItems);
    const pageItems   = filtered.slice(startIdx, endIdx);

    if (clearBookingFiltersBtn) {
      clearBookingFiltersBtn.disabled = !filtersActive;
    }

    if (bookingResultsSummary) {
      const countWord = totalItems === 1 ? 'reservation' : 'reservations';
      if (totalItems === 0) {
        bookingResultsSummary.textContent = `Showing 0 of ${baseTotal} ${baseTotal === 1 ? 'reservation' : 'reservations'}`;
      } else if (filtersActive && totalItems !== baseTotal) {
        bookingResultsSummary.textContent = `Showing ${startIdx + 1}–${endIdx} of ${totalItems} ${countWord} (filtered from ${baseTotal})`;
      } else {
        bookingResultsSummary.textContent = `Showing ${startIdx + 1}–${endIdx} of ${totalItems} ${countWord}`;
      }
    }

    if (!tableBody || !emptyState) return;

    if (totalItems === 0) {
      tableBody.innerHTML = '';
      emptyState.style.display = 'block';
      if (paginationContainer) {
        paginationContainer.style.display = 'none';
        paginationContainer.innerHTML = '';
      }
      if (emptyStateTitle && emptyStateText) {
        if (filtersActive) {
          emptyStateTitle.textContent = 'No reservations match your search/filters';
          emptyStateText.textContent  = 'Try adjusting your search keywords or click "Clear" to reset filters.';
        } else {
          emptyStateTitle.textContent = 'No reservations found';
          emptyStateText.textContent  = 'There are no reservations matching the current filter.';
        }
      }
      return;
    }

    emptyState.style.display = 'none';

    const conflictIndex = pagination.conflictIndex
      || (window.BookingModel && typeof BookingModel.buildConflictIndex === 'function'
            ? BookingModel.buildConflictIndex(window._allBookings || filtered)
            : null);
    const isConflictView = Boolean(pagination.isConflictView);

    tableBody.innerHTML = pageItems.map(b => {
      const statusClass = (b.status || '').toLowerCase().replace(/\s+/g, '-');
      const typeClass = (b.userType || 'Internal').toLowerCase();
      const showActions = b.status === 'Pending' || b.status === 'Payment Under Review';
      const locationBase = Utils.escapeHtml(Utils.getBookingLocation(b));
      const driverSub = b.assignedDriverName
        ? `<br><small style="color:var(--gray-400);">Driver: ${Utils.escapeHtml(b.assignedDriverName)}</small>`
        : '';
      const locationText = locationBase + driverSub;
      const isNewUnread = Boolean(
        window.BookingNotifier &&
        typeof window.BookingNotifier.isUnreadBooking === 'function' &&
        window.BookingNotifier.isUnreadBooking(b.id)
      );

      const dateRangeText = (b.startDate && b.endDate && b.startDate !== b.endDate)
        ? `${b.startDate} to ${b.endDate}`
        : (b.date || '—');
      const dateText = Utils.escapeHtml(dateRangeText);
      const timeFormatted = (b.startTime && b.endTime)
        ? `${Utils.formatTime12(b.startTime)} – ${Utils.formatTime12(b.endTime)}`
        : (b.startTime || b.endTime || '—');
      const timeText = Utils.escapeHtml(timeFormatted);
      const dateTime = `${dateText}<br><small style="color:var(--gray-300)">${timeText}</small>`;

      const subInfo = (typeof Utils.formatSubmittedDateTime === 'function')
        ? Utils.formatSubmittedDateTime(b)
        : { date: b.dateSubmitted || '—', time: '', full: b.dateSubmitted || '—' };
      const submittedBase = subInfo.time
        ? `${Utils.escapeHtml(subInfo.date)}<br><small style="color:var(--gray-300)">${Utils.escapeHtml(subInfo.time)}</small>`
        : Utils.escapeHtml(subInfo.date);

      const ref = Utils.escapeHtml(b.referenceId || '—');
      const name = Utils.escapeHtml(Utils.getBookingRequesterName(b));
      const userType = Utils.escapeHtml(b.userType || '—');
      const purpose = Utils.escapeHtml(b.purpose || '—');
      const statusText = Utils.escapeHtml(Utils.formatStatusLabel(b.status));
      const safeId = Utils.escapeHtml(b.id);
      const isAdminRole = Boolean(window.Session && Session.isAdmin());
      const isStaffRole = Boolean(window.Session && (typeof Session.isStaff === 'function' ? Session.isStaff() : (Session.isAdmin() || Session.isFacilityInCharge())));
      const isArchived  = b.archived === true;
      const isDenied    = b.status === 'Rejected';

      const conflictMeta = (!isArchived && conflictIndex && conflictIndex.byId)
        ? conflictIndex.byId.get(b.id)
        : null;

      let rankBadgeHtml = '';
      let conflictBadgeHtml = '';
      if (conflictMeta) {
        if (conflictMeta.rankInGroup === 1) {
          rankBadgeHtml = '<br><span class="conflict-rank-pill conflict-rank-first" title="Earliest submitted request in this conflicting schedule">#1 First Submitted</span>';
        } else {
          rankBadgeHtml = `<br><span class="conflict-rank-pill conflict-rank-later" title="Submitted after an earlier request for this schedule">#${conflictMeta.rankInGroup} Later Request</span>`;
        }

        const partnerSummary = conflictMeta.partners
          .slice(0, 2)
          .map(p => `${p.referenceId} (${Utils.formatStatusLabel(p.status)})`)
          .join(', ');
        const moreSuffix = conflictMeta.partners.length > 2 ? ` +${conflictMeta.partners.length - 2}` : '';
        const isHard = conflictMeta.hasApprovedPartner || b.status === 'Approved';
        const pillClass = isHard ? 'conflict-badge-approved' : 'conflict-badge-pending';
        const tip = Utils.escapeHtml(`Click to compare all ${conflictMeta.groupSize} conflicting bookings side-by-side: ${partnerSummary}${moreSuffix}`);
        const label = Utils.escapeHtml(`Conflict #${conflictMeta.groupId} · vs. ${partnerSummary}${moreSuffix}`);
        conflictBadgeHtml = `<br><button type="button" class="conflict-badge-inline conflict-badge-btn ${pillClass}" onclick="focusConflictGroup('${safeId}')" title="${tip}">&#9888; ${label}</button>`;
      }

      const archivedTagHtml = isArchived
        ? `<br><span class="user-badge" style="margin-top:4px; background:rgba(10,22,40,0.08); color:var(--navy); font-size:0.68rem;">Archived${b.archiveYear ? ' ' + Utils.escapeHtml(String(b.archiveYear)) : ''}</span>`
        : '';

      const actionButtons = [
        Utils.iconButton({ icon: 'view', label: 'View Details', onclick: `viewBookingDetails('${safeId}')`, variant: 'view' })
      ];

      if (isArchived) {
        if (isAdminRole) {
          actionButtons.push(
            Utils.iconButton({ icon: 'restore', label: 'Restore Archived Reservation', onclick: `restoreBooking('${safeId}')`, variant: 'restore' })
          );
          if (isDenied) {
            actionButtons.push(
              Utils.iconButton({ icon: 'delete', label: 'Permanently Delete Archived Denied Reservation', onclick: `deleteBooking('${safeId}')`, variant: 'delete' })
            );
          }
        }
      } else {
        if (isStaffRole && showActions) {
          actionButtons.push(
            Utils.iconButton({ icon: 'approve', label: 'Approve Reservation', onclick: `approveBooking('${safeId}')`, variant: 'approve' }),
            Utils.iconButton({ icon: 'deny',    label: 'Deny Reservation',    onclick: `rejectBooking('${safeId}')`,  variant: 'deny' })
          );
        }
        if (isAdminRole && isDenied) {
          actionButtons.push(
            Utils.iconButton({ icon: 'delete', label: 'Move Denied Reservation to Archive (Archive Before Deleting)', onclick: `deleteBooking('${safeId}')`, variant: 'delete' })
          );
        }
      }

      const actionsHtml = `<div class="table-actions">${actionButtons.join('')}</div>`;
      const rowClasses = [
        isNewUnread ? 'booking-row-new' : '',
        (isConflictView && conflictMeta) ? (conflictMeta.groupId % 2 === 1 ? 'conflict-group-row-a' : 'conflict-group-row-b') : ''
      ].filter(Boolean).join(' ');

      return `
        <tr data-booking-id="${safeId}" data-conflict-group="${conflictMeta ? conflictMeta.groupId : ''}" class="${rowClasses}">
          <td><strong style="color:var(--navy); cursor:pointer;" onclick="viewBookingDetails('${safeId}')">${ref}</strong></td>
          <td>${name}</td>
          <td><span class="user-badge ${typeClass}">${userType}</span></td>
          <td>${locationText}</td>
          <td>${dateTime}</td>
          <td style="white-space:nowrap;">${submittedBase}${rankBadgeHtml}</td>
          <td style="max-width:170px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="${purpose}">${purpose}</td>
          <td><span class="status-badge ${statusClass}"><span class="status-dot"></span> ${statusText}</span>${archivedTagHtml}${conflictBadgeHtml}</td>
          <td>${actionsHtml}</td>
        </tr>
      `;
    }).join('');

    if (paginationContainer) {
      const pageButtonsHtml = buildPageNumbers(currentPage, totalPages).map(p => {
        if (p === '...') {
          return `<span class="pagination-btn pagination-ellipsis" aria-hidden="true">&hellip;</span>`;
        }
        const isActive = p === currentPage;
        return `<button type="button" class="pagination-btn ${isActive ? 'active' : ''}" data-page="${p}" ${isActive ? 'aria-current="page"' : ''} aria-label="Page ${p}">${p}</button>`;
      }).join('');

      paginationContainer.style.display = 'flex';
      paginationContainer.innerHTML = `
        <div class="pagination-info">
          Showing <strong>${startIdx + 1}&ndash;${endIdx}</strong> of <strong>${totalItems}</strong> ${totalItems === 1 ? 'reservation' : 'reservations'}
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

      paginationContainer.querySelectorAll('button[data-page]').forEach(btn => {
        btn.addEventListener('click', () => {
          if (btn.disabled) return;
          const targetPage = parseInt(btn.getAttribute('data-page'), 10);
          if (Number.isFinite(targetPage) && targetPage >= 1 && targetPage <= totalPages && targetPage !== currentPage) {
            if (typeof pagination.onPageChange === 'function') {
              pagination.onPageChange(targetPage);
            }
          }
        });
      });
    }
  }

  function renderBookingDetailsModal(booking, receiptUrl, { onApprove, onReject, onDelete, onClose, loiData, onOpenLoiPdf, onDownloadLoiPdf, onOpenBookingForm, onDownloadBookingForm }) {
    const detailsModal   = document.getElementById('detailsModal');
    const detailsContent = document.getElementById('detailsContent');
    if (!detailsModal || !detailsContent || !booking) return;

    const submittedDisplay = (typeof Utils.formatSubmittedDateTime === 'function')
      ? Utils.formatSubmittedDateTime(booking).full
      : (booking.dateSubmitted || '—');

    const rows = [
      ['Reference',      booking.referenceId || '—'],
      ['Date Submitted', submittedDisplay],
      ['Requester',      Utils.getBookingRequesterName(booking)],
      ['Type',           booking.userType || '—']
    ];

    if (booking.userType === 'Internal') {
      const deptDisplay = (booking.parentDepartment && booking.collegeSchool)
        ? `${booking.parentDepartment} — ${booking.collegeSchool}`
        : (booking.department || '—');
      rows.push(['Department / Office', deptDisplay]);
      if (booking.officeHead) {
        rows.push(['Dean / Office Head', String(booking.officeHead).trim().toUpperCase()]);
      }
      if (booking.position) {
        rows.push(['Position / Designation', booking.position]);
      }
      if (booking.contactNumber) {
        rows.push(['Contact', booking.contactNumber]);
      }
      if (booking.employeeId) {
        rows.push(['Employee ID', booking.employeeId]);
      }
      rows.push(['Address', booking.address || 'San Isidro College Impalambong Malaybalay City Bukidnon']);
    }

    if (booking.userType === 'External') {
      if (booking.agencyType) {
        rows.push(['Agency Type', booking.agencyType]);
      }
      rows.push(['Agency / Organization', booking.agencyName || booking.agency || booking.organization || '—']);
      if (booking.officeName) {
        rows.push(['Office / Department', booking.officeName]);
      }
      if (booking.position) {
        rows.push(['Position / Designation', booking.position]);
      }
      rows.push(['Contact', booking.contactNumber || '—']);
      rows.push(['Address', booking.address || '—']);
    }

    rows.push(
      ['Email',        booking.email || '—'],
      ['Facility',     booking.facility || '—']
    );

    if (booking.classroom) {
      rows.push(['Classroom', booking.classroom]);
    }

    rows.push(
      ['Vehicle',      Utils.formatVehicleList(booking.vehicle) || '—']
    );

    if (booking.destination) rows.push(['Destination', booking.destination]);
    if (booking.assignedDriverName) {
      const driverDisplay = booking.assignedDriverPhone
        ? `${booking.assignedDriverName} (${booking.assignedDriverPhone})`
        : booking.assignedDriverName;
      rows.push(['Assigned Driver', driverDisplay]);
    }

    const dateDisplay = (booking.startDate && booking.endDate && booking.startDate !== booking.endDate)
      ? `${booking.startDate} to ${booking.endDate}`
      : (booking.date || '—');

    rows.push(
      ['Date',         dateDisplay],
      ['Time',         (booking.startTime && booking.endTime) ? `${Utils.formatTime12(booking.startTime)} – ${Utils.formatTime12(booking.endTime)}` : (booking.startTime || booking.endTime || '—')],
      ['Num. of Persons', booking.numPersons || '—'],
      ['Purpose',      booking.purpose || '—'],
      ['Equipment',    (booking.equipment && booking.equipment.length) ? booking.equipment.map(e => typeof e === 'string' ? e : `${e.item} (x${e.qty})`).join(', ') : 'None']
    );

    if (booking.otherEquipment) rows.push(['Other Equip.', booking.otherEquipment]);
    if (booking.considerations) rows.push(['Considerations', booking.considerations]);

    rows.push(['Status', Utils.formatStatusLabel(booking.status) + (booking.archived === true ? ` (Archived${booking.archiveYear ? ' ' + booking.archiveYear : ''})` : '')]);

    let html = '';
    if (
      booking.archived !== true &&
      window.BookingModel &&
      typeof BookingModel.buildConflictIndex === 'function'
    ) {
      const idx = BookingModel.buildConflictIndex(window._allBookings || []);
      const meta = idx && idx.byId ? idx.byId.get(booking.id) : null;
      if (meta && meta.partners.length > 0) {
        const rankText = meta.rankInGroup === 1
          ? 'This is the #1 EARLIEST submitted request in this conflict group.'
          : `This is request #${meta.rankInGroup} of ${meta.groupSize} (another conflicting request was submitted earlier).`;
        const partnerLines = meta.partners.map(p => {
          const pBooking = (window._allBookings || []).find(x => x.id === p.id);
          const pSub = pBooking && typeof Utils.formatSubmittedDateTime === 'function'
            ? Utils.formatSubmittedDateTime(pBooking).full
            : '—';
          const pReason = Utils.escapeHtml((p.reasons || []).join(' • '));
          return `<div><strong>${Utils.escapeHtml(p.referenceId)}</strong> (${Utils.escapeHtml(Utils.formatStatusLabel(p.status))}) — ${Utils.escapeHtml(p.requester)} · Submitted: ${Utils.escapeHtml(pSub)}${pReason ? ` · ${pReason}` : ''}</div>`;
        }).join('');
        const isHard = meta.hasApprovedPartner && booking.status !== 'Approved';
        html += `
          <div class="details-conflict-banner${isHard ? '' : ' details-conflict-pending'}" role="alert">
            <strong>&#9888; ${isHard ? 'Schedule Conflict Warning (Approval Blocked):' : `Competing Schedule Conflict (Group #${meta.groupId}):`}</strong>
            ${Utils.escapeHtml(rankText)}
            <div style="margin-top:6px;">${partnerLines}</div>
          </div>`;
      }
    }

    html += rows.map(([label, value]) =>
      `<div class="detail-row"><span class="detail-label">${Utils.escapeHtml(label)}</span><span class="detail-value">${Utils.escapeHtml(value)}</span></div>`
    ).join('');

    if (booking.denialReason) {
      html += `
        <div style="margin-top:var(--space-sm); padding:10px 12px; background:var(--danger-light); border:1px solid rgba(220,38,38,0.22); border-radius:var(--radius-sm); text-align:left;">
          <div style="font-size:0.74rem; font-weight:700; text-transform:uppercase; letter-spacing:0.04em; color:var(--danger); margin-bottom:3px;">Reason for Denial</div>
          <div style="font-size:0.86rem; color:var(--navy); line-height:1.5; white-space:pre-wrap;">${Utils.escapeHtml(booking.denialReason)}</div>
        </div>`;
    }

    const bookingFormFileName = (window.PdfService && typeof PdfService.getBookingPdfFilename === 'function')
      ? PdfService.getBookingPdfFilename(booking.userType || 'Internal', booking.referenceId)
      : `${booking.userType === 'External' ? 'External' : 'Internal'}-SIC-${booking.referenceId || '001'}.pdf`;
    const approverBadgeText = booking.userType === 'External'
      ? 'Approved by: VP for Admin & Finance'
      : 'Approved by: General Admin Service Coordinator';

    html += `
      <div class="gcash-receipt-section loi-pdf-section booking-form-pdf-section">
        <div class="gcash-receipt-header">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
          <span>Request for the Use of Facilities Form (PDF)</span>
        </div>
        <div class="loi-modal-file-row">
          <span class="loi-modal-file-name" title="${Utils.escapeHtml(bookingFormFileName)}">📄 ${Utils.escapeHtml(bookingFormFileName)}</span>
          <span style="font-size:0.72rem; color:var(--gray-400); white-space:nowrap; margin-left:8px;">${Utils.escapeHtml(approverBadgeText)}</span>
        </div>
        <div class="loi-modal-actions">
          <button type="button" id="detailsOpenBookingFormPdfBtn" class="gcash-view-full-btn loi-action-btn primary">Open PDF in New Tab</button>
          <button type="button" id="detailsDownloadBookingFormPdfBtn" class="gcash-view-full-btn loi-action-btn secondary">Download PDF</button>
        </div>
      </div>`;

    if (booking.userType === 'External') {
      const loiFileName = (loiData && loiData.fileName) || booking.letterOfIntentFileName || `Letter_of_Intent_${booking.referenceId || 'Booking'}.pdf`;
      if (loiData && loiData.dataUrl) {
        html += `
          <div class="gcash-receipt-section loi-pdf-section">
            <div class="gcash-receipt-header">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#b02a1e" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
              <span>Letter of Intent (PDF)</span>
              <span class="loi-modal-badge">PDF Attached</span>
            </div>
            <div class="loi-modal-file-row">
              <span class="loi-modal-file-name" title="${Utils.escapeHtml(loiFileName)}">📄 ${Utils.escapeHtml(loiFileName)}</span>
            </div>
            <div class="loi-modal-actions">
              <button type="button" id="detailsOpenLoiPdfBtn" class="gcash-view-full-btn loi-action-btn primary">Open PDF in New Tab</button>
              <button type="button" id="detailsDownloadLoiPdfBtn" class="gcash-view-full-btn loi-action-btn secondary">Download PDF</button>
            </div>
          </div>`;
      } else {
        html += `
          <div class="gcash-receipt-section no-receipt">
            <div class="gcash-receipt-header">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
              <span>Letter of Intent (PDF)</span>
            </div>
            <p class="gcash-no-receipt-text">No Letter of Intent PDF was uploaded for this booking.</p>
          </div>`;
      }

      if (receiptUrl) {
        html += `
          <div class="gcash-receipt-section">
            <div class="gcash-receipt-header">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="12" fill="#007DFE"/><path d="M7 12l3 3 7-7" stroke="white" stroke-width="2" fill="none"/></svg>
              <span>Business Office Payment Receipt</span>
            </div>
            <div class="gcash-receipt-img-wrapper">
              <img src="${receiptUrl}" alt="Payment Receipt" class="gcash-receipt-img" onclick="openReceiptImage(this.src)">
            </div>
            <button onclick="openReceiptImage(this.previousElementSibling.querySelector('img').src)" class="gcash-view-full-btn" style="border:none; cursor:pointer; width:100%; display:block; font-family:inherit;">View Full Receipt</button>
          </div>`;
      } else {
        html += `
          <div class="gcash-receipt-section no-receipt">
            <div class="gcash-receipt-header">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="12" fill="#007DFE"/><path d="M7 12l3 3 7-7" stroke="white" stroke-width="2" fill="none"/></svg>
              <span>Business Office Payment Receipt</span>
            </div>
            <p class="gcash-no-receipt-text">No receipt was uploaded for this booking.</p>
          </div>`;
      }
    }

    const isAdminRole = Boolean(window.Session && Session.isAdmin());
    const isStaffRole = Boolean(window.Session && (typeof Session.isStaff === 'function' ? Session.isStaff() : (Session.isAdmin() || Session.isFacilityInCharge())));
    const isArchived  = booking.archived === true;
    const isPendingActionable = isStaffRole && !isArchived && (booking.status === 'Pending' || booking.status === 'Payment Under Review');
    const isVehBooking = Utils.isVehicleBooking(booking);

    if (isVehBooking && isPendingActionable) {
      const activeDrivers = (window._allDrivers || []).filter(d => d.status === 'Active' && d.name);
      const bStart = Utils.toDateTimeMs(booking.startDate || booking.date, booking.startTime);
      const bEnd   = Utils.toDateTimeMs(booking.endDate || booking.startDate || booking.date, booking.endTime);

      const busyDriverIds = new Set();
      const busyDriverNames = new Set();
      (window._allBookings || []).forEach(other => {
        if (other.id === booking.id || other.status !== 'Approved') return;
        if (!other.assignedDriverId && !other.assignedDriverName) return;
        const oStart = Utils.toDateTimeMs(other.startDate || other.date, other.startTime);
        const oEnd   = Utils.toDateTimeMs(other.endDate || other.startDate || other.date, other.endTime);
        if (!Number.isNaN(bStart) && !Number.isNaN(bEnd) && !Number.isNaN(oStart) && !Number.isNaN(oEnd)) {
          if (bStart < oEnd && bEnd > oStart) {
            if (other.assignedDriverId) busyDriverIds.add(other.assignedDriverId);
            if (other.assignedDriverName) busyDriverNames.add(other.assignedDriverName);
          }
        }
      });

      const driverOptionsHtml = activeDrivers.map(d => {
        const isBusy = busyDriverIds.has(d.id) || busyDriverNames.has(d.name);
        const selected = (booking.assignedDriverId === d.id || booking.assignedDriverName === d.name) ? 'selected' : '';
        const phoneText = d.phone ? ` — ${d.phone}` : '';
        const busyTag = isBusy ? ' (Already assigned on this date/time)' : '';
        return `<option value="${Utils.escapeHtml(d.id)}" data-name="${Utils.escapeHtml(d.name)}" data-phone="${Utils.escapeHtml(d.phone || '')}" ${selected}>${Utils.escapeHtml(d.name + phoneText + busyTag)}</option>`;
      }).join('');

      html += `
        <div class="gcash-receipt-section" id="driverAssignSection" style="margin-top:var(--space-md); border-color:rgba(212,168,67,0.45); background:rgba(212,168,67,0.06);">
          <div class="gcash-receipt-header" style="color:var(--navy);">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 17h14M5 17a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h4l2 2h4a2 2 0 0 1 2 2v1M5 17l-1 4h16l-1-4"/><circle cx="7.5" cy="17" r="1.5"/><circle cx="16.5" cy="17" r="1.5"/></svg>
            <span>Assign Driver (Required Before Approval)</span>
          </div>
          <div style="padding:var(--space-sm) 0;">
            <select id="modalDriverSelect" style="width:100%; padding:10px 12px; border:1px solid var(--gray-200); border-radius:var(--radius-sm); background:var(--white); font-size:0.9rem; color:var(--navy);">
              <option value="">-- Select an Available Driver --</option>
              ${driverOptionsHtml}
            </select>
            ${activeDrivers.length === 0 ? `<p style="font-size:0.8rem; color:var(--warning); margin-top:6px;">No active drivers found. Add drivers in <strong>Manage Vehicles &rarr; Manage Drivers</strong>.</p>` : ''}
            <p id="modalDriverError" style="display:none; color:var(--danger); font-size:0.82rem; margin-top:6px; font-weight:600;">Please select a driver before approving this vehicle booking.</p>
          </div>
        </div>
      `;
    }

    detailsContent.innerHTML = html;

    const openBookingFormBtn     = document.getElementById('detailsOpenBookingFormPdfBtn');
    const downloadBookingFormBtn = document.getElementById('detailsDownloadBookingFormPdfBtn');
    if (openBookingFormBtn && typeof onOpenBookingForm === 'function') {
      openBookingFormBtn.onclick = () => onOpenBookingForm(booking);
    }
    if (downloadBookingFormBtn && typeof onDownloadBookingForm === 'function') {
      downloadBookingFormBtn.onclick = () => onDownloadBookingForm(booking);
    }

    const openLoiBtn     = document.getElementById('detailsOpenLoiPdfBtn');
    const downloadLoiBtn = document.getElementById('detailsDownloadLoiPdfBtn');
    if (openLoiBtn && loiData && loiData.dataUrl && typeof onOpenLoiPdf === 'function') {
      openLoiBtn.onclick = () => onOpenLoiPdf(loiData.dataUrl);
    }
    if (downloadLoiBtn && loiData && loiData.dataUrl && typeof onDownloadLoiPdf === 'function') {
      const downloadName = loiData.fileName || booking.letterOfIntentFileName || `Letter_of_Intent_${booking.referenceId || 'Booking'}.pdf`;
      downloadLoiBtn.onclick = () => onDownloadLoiPdf(loiData.dataUrl, downloadName);
    }

    const approveBtn = document.getElementById('modalApproveBtn');
    const rejectBtn  = document.getElementById('modalRejectBtn');
    const deleteBtn  = document.getElementById('modalDeleteBookingBtn');

    if (isPendingActionable) {
      approveBtn.style.display = 'inline-flex';
      rejectBtn.style.display  = 'inline-flex';
      approveBtn.onclick = () => {
        if (isVehBooking) {
          const driverSelect = document.getElementById('modalDriverSelect');
          const driverErr    = document.getElementById('modalDriverError');
          if (!driverSelect || !driverSelect.value) {
            if (driverErr) driverErr.style.display = 'block';
            if (driverSelect) {
              driverSelect.style.borderColor = 'var(--danger)';
              driverSelect.focus();
            }
            return;
          }
          const selOpt = driverSelect.options[driverSelect.selectedIndex];
          const driverPayload = {
            assignedDriverId:    driverSelect.value,
            assignedDriverName:  selOpt ? (selOpt.dataset.name || '') : '',
            assignedDriverPhone: selOpt ? (selOpt.dataset.phone || '') : ''
          };
          if (onClose) onClose();
          if (onApprove) onApprove(booking.id, driverPayload);
          return;
        }
        if (onClose) onClose();
        if (onApprove) onApprove(booking.id);
      };
      rejectBtn.onclick = () => { if (onClose) onClose(); if (onReject) onReject(booking.id); };
    } else {
      approveBtn.style.display = 'none';
      rejectBtn.style.display  = 'none';
    }

    if (deleteBtn) {
      if (isAdminRole && booking.status === 'Rejected') {
        deleteBtn.style.display = 'inline-flex';
        deleteBtn.textContent = isArchived ? 'Permanently Delete' : 'Move to Archive';
        deleteBtn.onclick = () => { if (onClose) onClose(); if (onDelete) onDelete(booking.id); };
      } else {
        deleteBtn.style.display = 'none';
        deleteBtn.onclick = null;
      }
    }

    detailsModal.classList.add('visible');
  }

  function formatBookingScheduleText(b) {
    if (!b) return '—';
    const sDate = b.startDate || b.date || '';
    const eDate = b.endDate || sDate;
    const dateRange = (sDate && eDate && sDate !== eDate)
      ? `${Utils.formatDateRange(sDate, eDate)}`
      : (sDate ? Utils.formatDateRange(sDate, sDate) : '—');
    const timeRange = (b.startTime && b.endTime)
      ? `${Utils.formatTime12(b.startTime)} – ${Utils.formatTime12(b.endTime)}`
      : (b.startTime || b.endTime || '');
    return timeRange ? `${dateRange} · ${timeRange}` : dateRange;
  }

  function renderApproveConflictModal(targetBooking, conflicts, options = {}) {
    const modal       = document.getElementById('approveConflictModal');
    const titleEl     = document.getElementById('approveConflictModalTitle');
    const messageEl   = document.getElementById('approveConflictMessage');
    const targetTitle = document.getElementById('approveConflictTargetTitle');
    const targetEl    = document.getElementById('approveConflictTarget');
    const listTitle   = document.getElementById('approveConflictListTitle');
    const listEl      = document.getElementById('approveConflictList');
    const denyBtn     = document.getElementById('denyFromConflictBtn');
    const cancelBtn   = document.getElementById('cancelApproveConflictBtn');
    if (!modal || !targetEl || !listEl) return false;

    const mode = options.mode === 'special' ? 'special' : 'approve';
    const count = Array.isArray(conflicts) ? conflicts.length : 0;
    const countLabel = count === 1 ? '1 existing approved reservation' : `${count} existing approved reservations`;

    if (titleEl) {
      titleEl.textContent = mode === 'special'
        ? 'Special Booking Schedule Conflict'
        : 'Schedule Conflict Detected';
    }
    if (messageEl) {
      messageEl.textContent = mode === 'special'
        ? `Cannot create this auto-approved special booking because it overlaps in date and time with ${countLabel} for the same resource. Please adjust the schedule or choose another venue/vehicle.`
        : `Cannot approve this reservation because it overlaps in date and time with ${countLabel} for the same resource. Review the conflicting reservation below or deny this request to prevent a double booking.`;
    }
    if (targetTitle) {
      targetTitle.textContent = mode === 'special' ? 'Special Booking Being Created' : 'Reservation You Tried to Approve';
    }
    if (listTitle) {
      listTitle.textContent = `Conflicting Approved Reservation${count === 1 ? '' : 's'} (${count})`;
    }

    const reqRows = [];
    if (targetBooking && targetBooking.referenceId) {
      reqRows.push(['Reference ID', targetBooking.referenceId]);
    }
    reqRows.push(
      ['Requester', Utils.getBookingRequesterName(targetBooking)],
      ['Facility / Vehicle', Utils.getBookingLocation(targetBooking)]
    );
    if (options.driverPayload && options.driverPayload.assignedDriverName) {
      reqRows.push(['Assigned Driver', options.driverPayload.assignedDriverName]);
    } else if (targetBooking && targetBooking.assignedDriverName) {
      reqRows.push(['Assigned Driver', targetBooking.assignedDriverName]);
    }
    reqRows.push(['Schedule', formatBookingScheduleText(targetBooking)]);
    if (typeof Utils.formatSubmittedDateTime === 'function') {
      reqRows.push(['Date Submitted', Utils.formatSubmittedDateTime(targetBooking).full]);
    }

    targetEl.innerHTML = reqRows.map(([label, val]) =>
      `<div class="detail-row"><span class="detail-label">${Utils.escapeHtml(label)}</span><span class="detail-value">${Utils.escapeHtml(val)}</span></div>`
    ).join('');

    listEl.innerHTML = (conflicts || []).map((item, idx) => {
      const cb = item.booking || {};
      const refStr = Utils.escapeHtml(cb.referenceId || cb.id || 'Approved Reservation');
      const requesterStr = Utils.escapeHtml(Utils.getBookingRequesterName(cb));
      const deptOrOrg = cb.userType === 'External'
        ? getExternalOrgName(cb)
        : ((cb.parentDepartment && cb.collegeSchool) ? `${cb.parentDepartment} — ${cb.collegeSchool}` : (cb.department || ''));
      const deptHtml = deptOrOrg ? ` <span style="color:var(--gray-400);">(${Utils.escapeHtml(deptOrOrg)})</span>` : '';
      const locStr = Utils.escapeHtml(Utils.getBookingLocation(cb));
      const schedStr = Utils.escapeHtml(formatBookingScheduleText(cb));
      const subStr   = Utils.escapeHtml(typeof Utils.formatSubmittedDateTime === 'function' ? Utils.formatSubmittedDateTime(cb).full : (cb.dateSubmitted || '—'));
      const purposeStr = cb.purpose ? Utils.escapeHtml(cb.purpose) : '';
      const reasonsHtml = (item.reasons || []).map(r =>
        `<span class="conflict-reason-pill">${Utils.escapeHtml(r)}</span>`
      ).join('');
      const driverHtml = cb.assignedDriverName
        ? `<div><strong>Driver:</strong> ${Utils.escapeHtml(cb.assignedDriverName)}</div>`
        : '';
      const viewBtnHtml = (cb.id && typeof options.onViewConflict === 'function')
        ? `<div class="conflict-card-actions"><button type="button" class="conflict-card-view-btn" data-conflict-index="${idx}">View Approved Booking</button></div>`
        : '';

      return `
        <div class="conflict-card">
          <div class="conflict-card-top">
            <span class="conflict-card-ref">${refStr}</span>
            <div class="conflict-card-badges">
              <span class="status-badge approved" style="font-size:0.7rem; padding:2px 8px;"><span class="status-dot"></span> Approved</span>
              ${reasonsHtml}
            </div>
          </div>
          <div class="conflict-card-meta">
            <div><strong>Requester:</strong> ${requesterStr}${deptHtml}</div>
            <div><strong>Resource:</strong> ${locStr}</div>
            ${driverHtml}
            <div><strong>Schedule:</strong> ${schedStr}</div>
            <div><strong>Submitted:</strong> ${subStr}</div>
            ${purposeStr ? `<div><strong>Purpose:</strong> ${purposeStr}</div>` : ''}
          </div>
          ${viewBtnHtml}
        </div>
      `;
    }).join('');

    if (typeof options.onViewConflict === 'function') {
      listEl.querySelectorAll('.conflict-card-view-btn[data-conflict-index]').forEach(btn => {
        btn.addEventListener('click', () => {
          const idx = parseInt(btn.getAttribute('data-conflict-index'), 10);
          const item = (conflicts || [])[idx];
          if (item && item.booking && item.booking.id) {
            options.onViewConflict(item.booking.id);
          }
        });
      });
    }

    if (denyBtn) {
      denyBtn.style.display = mode === 'approve' ? 'inline-flex' : 'none';
    }
    if (cancelBtn) {
      cancelBtn.textContent = mode === 'special' ? 'Back to Form' : 'Cancel';
    }

    modal.classList.add('visible');
    return true;
  }

  window.DashboardView = {
    BASE_INTERNAL_DEPTS,
    KNOWN_COLLEGE_SCHOOLS,
    isCollegeSchoolName,
    isCollegeBooking,
    getExternalOrgName,
    renderAdminInfo,
    renderStats,
    populateFilterDropdowns,
    renderBookingsTable,
    renderBookingDetailsModal,
    renderApproveConflictModal
  };
})();

