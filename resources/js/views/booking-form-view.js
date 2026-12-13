/* ============================================================
   Booking Form View — San Isidro College Reservation System
   View Layer (js/views/booking-form-view.js)
   Handles DOM updates, field error highlighting, dynamic option
   rendering, and conditional field visibility on booking.html.
   Never calls API endpoints directly.
   ============================================================ */

(function () {
  'use strict';

  const VEHICLE_OPTION = 'Vehicle';

  function appendVehicleOption(select) {
    if (!select) return;
    const existing = Array.from(select.options).find(o => o.value === VEHICLE_OPTION);
    if (existing) existing.remove();
    const option = document.createElement('option');
    option.value = VEHICLE_OPTION;
    option.textContent = 'Vehicle';
    select.appendChild(option);
  }

  function populateFacilitySelects(activeFacilities) {
    const intFacilitySelect = document.getElementById('intFacility');
    const extFacilitySelect = document.getElementById('extFacility');
    if (!activeFacilities || activeFacilities.length === 0) return;

    const prevIntChoice = intFacilitySelect ? intFacilitySelect.value : '';
    const prevExtChoice = extFacilitySelect ? extFacilitySelect.value : '';

    [intFacilitySelect, extFacilitySelect].forEach(select => {
      if (!select) return;
      while (select.options.length > 1) {
        select.remove(1);
      }
    });

    activeFacilities.forEach(f => {
      const vis = Utils.normalizeFacilityVisibility(f.visibility);
      if (intFacilitySelect && (vis === 'both' || vis === 'internal')) {
        const option = document.createElement('option');
        option.value = f.name;
        option.textContent = f.name;
        intFacilitySelect.appendChild(option);
      }
      if (extFacilitySelect && (vis === 'both' || vis === 'external')) {
        const option = document.createElement('option');
        option.value = f.name;
        option.textContent = f.name;
        extFacilitySelect.appendChild(option);
      }
    });

    appendVehicleOption(intFacilitySelect);
    if (intFacilitySelect && prevIntChoice &&
        Array.from(intFacilitySelect.options).some(o => o.value === prevIntChoice)) {
      intFacilitySelect.value = prevIntChoice;
    }
    if (extFacilitySelect && prevExtChoice &&
        Array.from(extFacilitySelect.options).some(o => o.value === prevExtChoice)) {
      extFacilitySelect.value = prevExtChoice;
    }
  }

  function populateClassroomSelects(activeClassrooms) {
    const selects = [
      document.getElementById('intClassroom'),
      document.getElementById('extClassroom'),
      document.getElementById('sbClassroom')
    ];

    selects.forEach(select => {
      if (!select) return;
      const prev = select.value;
      while (select.options.length > 1) {
        select.remove(1);
      }
      (activeClassrooms || []).forEach(c => {
        const opt = document.createElement('option');
        opt.value = c.name;
        opt.textContent = c.capacity ? `${c.name} (${c.capacity})` : c.name;
        select.appendChild(opt);
      });
      if (prev && Array.from(select.options).some(o => o.value === prev)) {
        select.value = prev;
      }
    });
  }

  function updateClassroomVisibility(prefix) {
    const facEl   = document.getElementById(prefix + 'Facility');
    const groupEl = document.getElementById(prefix + 'ClassroomGroup');
    const selEl   = document.getElementById(prefix + 'Classroom');
    if (!facEl || !groupEl) return;

    const isClassroom = Utils.isClassroomFacilityName(facEl.value);
    const wasHidden = groupEl.style.display === 'none';
    groupEl.style.display = isClassroom ? '' : 'none';

    if (isClassroom) {
      if (selEl) selEl.required = true;
      if (wasHidden) {
        groupEl.classList.remove('revealed');
        void groupEl.offsetWidth;
        groupEl.classList.add('revealed');
      }
    } else {
      if (selEl) {
        selEl.required = false;
        selEl.value = '';
        selEl.classList.remove('error');
      }
      const errEl = document.getElementById(prefix + 'ClassroomError');
      if (errEl) errEl.classList.remove('visible');
    }
  }

  function populateVehicleCheckboxes(vehicleNames) {
    const vehicleOptions = document.getElementById('vehicleOptions');
    if (!vehicleOptions) return;

    vehicleOptions.innerHTML = '';
    vehicleNames.forEach(name => {
      const label = document.createElement('label');
      label.className = 'equipment-item';
      const cb = document.createElement('input');
      cb.type = 'checkbox';
      cb.name = 'vehicle';
      cb.value = name;
      label.appendChild(cb);
      label.appendChild(document.createTextNode(' ' + name));
      vehicleOptions.appendChild(label);
    });
  }

  function renderEquipmentGrid(containerEl, items, inputName) {
    if (!containerEl) return;
    containerEl.innerHTML = '';
    if (!items || items.length === 0) {
      const span = document.createElement('span');
      span.style.cssText = 'font-size:0.88rem; color:var(--gray-400);';
      span.textContent = 'No equipment items available.';
      containerEl.appendChild(span);
      return;
    }

    items.forEach(eq => {
      if (!eq || !eq.name) return;
      const label = document.createElement('label');
      label.className = 'equipment-item';

      const cb = document.createElement('input');
      cb.type = 'checkbox';
      cb.name = inputName;
      cb.value = eq.name;
      cb.className = 'eq-checkbox';

      const qty = document.createElement('input');
      qty.type = 'number';
      qty.name = 'qty_' + eq.name;
      qty.min = '1';
      if (eq.maxQty && Number(eq.maxQty) >= 1) {
        qty.max = String(Math.floor(Number(eq.maxQty)));
        qty.title = `Max available: ${qty.max}`;
      }
      qty.value = '1';
      qty.className = 'eq-qty';
      qty.style.cssText = 'display:none; width:60px; margin-left:auto; padding:2px 4px; border:1px solid var(--gray-200); border-radius:4px;';

      label.appendChild(cb);
      label.appendChild(document.createTextNode(' ' + eq.name));
      label.appendChild(qty);
      containerEl.appendChild(label);
    });
  }

  function populateEquipmentCheckboxes(activeEquipments) {
    const list = Array.isArray(activeEquipments) ? activeEquipments : [];
    const internalItems = list.filter(eq => {
      if (!eq || eq.status === 'Inactive' || !eq.name) return false;
      const vis = Utils.normalizeFacilityVisibility(eq.visibility);
      return vis === 'both' || vis === 'internal';
    });
    const externalItems = list.filter(eq => {
      if (!eq || eq.status === 'Inactive' || !eq.name) return false;
      const vis = Utils.normalizeFacilityVisibility(eq.visibility);
      return vis === 'both' || vis === 'external';
    });

    renderEquipmentGrid(document.getElementById('intEquipmentOptions'), internalItems, 'equipment');
    renderEquipmentGrid(document.getElementById('extEquipmentOptions'), externalItems, 'extEquipment');
  }

  function findVisibleField(group) {
    if (!group) return null;
    return Array.from(group.querySelectorAll('input, select, textarea')).find(f =>
      f.type !== 'checkbox' && f.type !== 'hidden' && f.offsetParent !== null
    ) || null;
  }

  function showError(id, message) {
    const el = document.getElementById(id);
    if (!el) return;
    if (el.dataset.defaultText === undefined) el.dataset.defaultText = el.textContent;
    el.textContent = message || el.dataset.defaultText;
    el.classList.add('visible');

    const group = el.closest('.form-group');
    const field = findVisibleField(group);
    if (field) {
      field.classList.add('error');
    } else if (group) {
      const grid = group.querySelector('.equipment-grid, .receipt-file-upload');
      if (grid) grid.classList.add('error');
    }
  }

  function clearFieldError(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.classList.remove('visible');

    const group = el.closest('.form-group');
    if (group) {
      group.querySelectorAll('input, select, textarea, .equipment-grid, .receipt-file-upload')
        .forEach(node => node.classList.remove('error'));
    }
  }

  function clearErrors(prefix) {
    document.querySelectorAll(`[id^="${prefix}"]`).forEach(el => {
      if (el.classList.contains('error-message')) el.classList.remove('visible');
    });
    const containerId = prefix === 'int' ? 'internalForm' : 'externalForm';
    document.querySelectorAll(`#${containerId} input, #${containerId} select, #${containerId} textarea, #${containerId} .equipment-grid, #${containerId} .receipt-file-upload`)
      .forEach(inp => inp.classList.remove('error'));
  }

  function focusFirstError(formEl) {
    if (!formEl) return;
    const firstMsg = formEl.querySelector('.error-message.visible');
    if (!firstMsg) return;

    const group = firstMsg.closest('.form-group') || firstMsg.parentElement;
    const field = findVisibleField(group);
    const target = field || group;

    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
    if (field && !field.disabled) {
      try { field.focus({ preventScroll: true }); } catch (_) { field.focus(); }
    }

    target.classList.remove('field-shake');
    void target.offsetWidth;
    target.classList.add('field-shake');
    setTimeout(() => target.classList.remove('field-shake'), 500);
  }

  function renderConflictWarning(warningId, textId, conflictState, facility, startDate, endDate, startTime, endTime) {
    const warningEl = document.getElementById(warningId);
    const textEl    = document.getElementById(textId);
    if (!warningEl || !textEl) return;

    const effectiveEnd = endDate || startDate;
    const scheduleStr = `${Utils.formatDateRange(startDate, effectiveEnd)}, ${Utils.formatTimeRange12(startTime, endTime)}`;
    const severity = (conflictState === 'approved' || conflictState === 'pending' || conflictState === 'none')
      ? conflictState
      : (conflictState ? 'pending' : 'none');

    if (severity === 'approved') {
      textEl.textContent = `${facility} is already reserved and APPROVED for ${scheduleStr}. Submission is blocked — please select a different date, time, or venue.`;
      warningEl.classList.add('visible', 'blocked');
      warningEl.setAttribute('role', 'alert');
    } else if (severity === 'pending') {
      textEl.textContent = `${facility} already has a pending request overlapping ${scheduleStr}. You may still submit, though your request may be denied if the earlier request is approved.`;
      warningEl.classList.remove('blocked');
      warningEl.classList.add('visible');
      warningEl.setAttribute('role', 'status');
    } else {
      warningEl.classList.remove('visible', 'blocked');
    }
  }

  function updateExtAgencyOtherVisibility() {
    const extAgencyTypeEl = document.getElementById('extAgencyType');
    const extAgencyTypeOtherGroup = document.getElementById('extAgencyTypeOtherGroup');
    const extAgencyTypeOtherInput = document.getElementById('extAgencyTypeOther');
    if (!extAgencyTypeEl || !extAgencyTypeOtherGroup) return;

    const isOther = extAgencyTypeEl.value.startsWith('Other');
    extAgencyTypeOtherGroup.style.display = isOther ? '' : 'none';
    if (!isOther && extAgencyTypeOtherInput) {
      extAgencyTypeOtherInput.value = '';
      extAgencyTypeOtherInput.classList.remove('error');
      const otherErr = document.getElementById('extAgencyTypeOtherError');
      if (otherErr) otherErr.classList.remove('visible');
    }
  }

  function updateVehicleVisibility() {
    const intFacilityEl = document.getElementById('intFacility');
    const vehicleFields = document.querySelectorAll('#internalForm .vehicle-field');
    const isVehicle = !!intFacilityEl && intFacilityEl.value === VEHICLE_OPTION;

    vehicleFields.forEach(el => {
      const wasHidden = el.style.display === 'none';
      el.style.display = isVehicle ? '' : 'none';
      if (isVehicle && wasHidden) {
        el.classList.remove('revealed');
        void el.offsetWidth;
        el.classList.add('revealed');
      }
    });

    if (!isVehicle) {
      document.querySelectorAll('input[name="vehicle"]:checked').forEach(cb => { cb.checked = false; });
      const dest = document.getElementById('intDestination');
      if (dest) { dest.value = ''; dest.classList.remove('error'); }
      ['intFacilityVehicleError', 'intDestinationError'].forEach(id => {
        const err = document.getElementById(id);
        if (err) err.classList.remove('visible');
      });
      const grid = document.getElementById('vehicleOptions');
      if (grid) grid.classList.remove('error');
    }
  }

  let cachedDepartments = [];

  function setDepartmentsData(departments) {
    cachedDepartments = Array.isArray(departments) ? departments : [];
    updateIntDepartmentSchoolVisibility();
  }

  function updateIntDepartmentSchoolVisibility() {
    const intDepartmentEl = document.getElementById('intDepartment');
    const intCollegeSchoolGroup = document.getElementById('intCollegeSchoolGroup');
    const intCollegeSchoolEl = document.getElementById('intCollegeSchool');
    if (!intDepartmentEl || !intCollegeSchoolGroup) return;

    const selectedCategory = intDepartmentEl.value;
    const hasCategory = Boolean(selectedCategory);
    const wasHidden = intCollegeSchoolGroup.style.display === 'none';
    intCollegeSchoolGroup.style.display = hasCategory ? '' : 'none';

    if (hasCategory && intCollegeSchoolEl) {
      const prevVal = intCollegeSchoolEl.value;
      const matching = cachedDepartments.filter(
        d => d.status === 'Active' && d.category === selectedCategory && d.name
      );

      intCollegeSchoolEl.innerHTML = '';
      if (matching.length > 0) {
        intCollegeSchoolEl.dataset.hasOffices = '1';
        intCollegeSchoolEl.required = true;
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = 'Select Office / School';
        intCollegeSchoolEl.appendChild(placeholder);

        matching.forEach(d => {
          const opt = document.createElement('option');
          opt.value = d.name;
          opt.textContent = d.name;
          opt.dataset.headName = d.headName || '';
          intCollegeSchoolEl.appendChild(opt);
        });

        if (prevVal && matching.some(d => d.name === prevVal)) {
          intCollegeSchoolEl.value = prevVal;
        }
      } else {
        intCollegeSchoolEl.dataset.hasOffices = '0';
        intCollegeSchoolEl.required = false;
        const emptyOpt = document.createElement('option');
        emptyOpt.value = '';
        emptyOpt.textContent = `No offices configured for ${selectedCategory} yet`;
        intCollegeSchoolEl.appendChild(emptyOpt);
      }

      if (wasHidden) {
        intCollegeSchoolGroup.classList.remove('revealed');
        void intCollegeSchoolGroup.offsetWidth;
        intCollegeSchoolGroup.classList.add('revealed');
      }
    } else {
      if (intCollegeSchoolEl) {
        intCollegeSchoolEl.dataset.hasOffices = '0';
        intCollegeSchoolEl.required = false;
        intCollegeSchoolEl.value = '';
        intCollegeSchoolEl.classList.remove('error');
      }
      const schoolErr = document.getElementById('intCollegeSchoolError');
      if (schoolErr) schoolErr.classList.remove('visible');
    }
  }

  window.BookingFormView = {
    VEHICLE_OPTION,
    appendVehicleOption,
    populateFacilitySelects,
    populateClassroomSelects,
    populateVehicleCheckboxes,
    populateEquipmentCheckboxes,
    setDepartmentsData,
    findVisibleField,
    showError,
    clearFieldError,
    clearErrors,
    focusFirstError,
    renderConflictWarning,
    updateExtAgencyOtherVisibility,
    updateVehicleVisibility,
    updateClassroomVisibility,
    updateIntDepartmentSchoolVisibility
  };
})();

