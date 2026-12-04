/* ============================================================
   Admin CRUD View — San Isidro College Reservation System
   View Layer (js/views/admin-crud-view.js)
   Renders Facilities, Classrooms, Vehicles, Drivers, Departments,
   Accounts, and Activity Logs tables, amenity tag chips, and
   facility image upload previews on dashboard.html. Never calls Firestore.
   ============================================================ */

(function () {
  'use strict';

  function canEditCatalog() {
    if (!window.Session || !Session.profile) return false;
    return Session.isAdmin();
  }

  function viewOnlyLabelHtml() {
    return '<span style="font-size:0.8rem; color:var(--gray-300); font-style:italic;">View only</span>';
  }

  function renderFacilitiesTable(allFacilities) {
    const facilitiesTableBody  = document.getElementById('facilitiesTableBody');
    const facilitiesEmptyState = document.getElementById('facilitiesEmptyState');
    if (!facilitiesTableBody) return;

    if (!allFacilities || allFacilities.length === 0) {
      facilitiesTableBody.innerHTML = '';
      if (facilitiesEmptyState) facilitiesEmptyState.style.display = 'block';
      return;
    }

    if (facilitiesEmptyState) facilitiesEmptyState.style.display = 'none';
    const editable = canEditCatalog();

    facilitiesTableBody.innerHTML = allFacilities.map(f => {
      const statusClass = f.status === 'Active' ? 'approved' :
                          f.status === 'Inactive' ? 'rejected' : 'pending';
      const visKey   = Utils.normalizeFacilityVisibility(f.visibility);
      const visLabel = Utils.escapeHtml(Utils.formatFacilityVisibilityLabel(visKey));
      const visBadgeClass = visKey === 'internal' ? 'internal' :
                            visKey === 'external' ? 'external' : '';
      const name   = Utils.escapeHtml(f.name || '—');
      const desc   = Utils.escapeHtml(f.description || '—');
      const cap    = Utils.escapeHtml(f.capacity || '—');
      const status = Utils.escapeHtml(f.status || 'Active');
      const safeId = Utils.escapeHtml(f.id);

      return `
        <tr>
          <td><strong style="color:var(--navy);">${name}</strong></td>
          <td style="max-width:250px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="${desc}">${desc}</td>
          <td>${cap}</td>
          <td><span class="user-badge ${visBadgeClass}" style="${visKey === 'both' ? 'background:rgba(10,22,40,0.08); color:var(--navy);' : ''}">${visLabel}</span></td>
          <td><span class="status-badge ${statusClass}"><span class="status-dot"></span> ${status}</span></td>
          <td>
            ${editable ? `
              <div class="table-actions">
                ${Utils.iconButton({ icon: 'edit',   label: 'Edit Facility',   onclick: `editFacility('${safeId}')`,   variant: 'edit' })}
                ${Utils.iconButton({ icon: 'delete', label: 'Delete Facility', onclick: `deleteFacility('${safeId}')`, variant: 'delete' })}
              </div>
            ` : viewOnlyLabelHtml()}
          </td>
        </tr>
      `;
    }).join('');
  }

  function renderClassroomsTable(allClassrooms) {
    const classroomsTableBody  = document.getElementById('classroomsTableBody');
    const classroomsEmptyState = document.getElementById('classroomsEmptyState');
    if (!classroomsTableBody) return;

    if (!allClassrooms || allClassrooms.length === 0) {
      classroomsTableBody.innerHTML = '';
      if (classroomsEmptyState) classroomsEmptyState.style.display = 'block';
      return;
    }

    if (classroomsEmptyState) classroomsEmptyState.style.display = 'none';
    const editable = canEditCatalog();

    classroomsTableBody.innerHTML = allClassrooms.map(c => {
      const statusClass = c.status === 'Active' ? 'approved' :
                          c.status === 'Inactive' ? 'rejected' : 'pending';
      const name   = Utils.escapeHtml(c.name || '—');
      const cap    = Utils.escapeHtml(c.capacity || '—');
      const status = Utils.escapeHtml(c.status || 'Active');
      const safeId = Utils.escapeHtml(c.id);

      return `
        <tr>
          <td><strong style="color:var(--navy);">${name}</strong></td>
          <td>${cap}</td>
          <td><span class="status-badge ${statusClass}"><span class="status-dot"></span> ${status}</span></td>
          <td>
            ${editable ? `
              <div class="table-actions">
                ${Utils.iconButton({ icon: 'edit',   label: 'Edit Classroom',   onclick: `editClassroom('${safeId}')`,   variant: 'edit' })}
                ${Utils.iconButton({ icon: 'delete', label: 'Delete Classroom', onclick: `deleteClassroom('${safeId}')`, variant: 'delete' })}
              </div>
            ` : viewOnlyLabelHtml()}
          </td>
        </tr>
      `;
    }).join('');
  }

  function renderAmenityTags(amenitiesWrapper, amenityInput, currentAmenities) {
    if (!amenitiesWrapper) return;
    amenitiesWrapper.querySelectorAll('.amenity-tag').forEach(t => t.remove());
    currentAmenities.forEach((a, i) => {
      const tag = document.createElement('span');
      tag.className = 'amenity-tag';
      tag.appendChild(document.createTextNode(a + ' '));
      const rm = document.createElement('span');
      rm.className = 'remove-amenity';
      rm.dataset.index = String(i);
      rm.textContent = 'Remove';
      tag.appendChild(rm);
      amenitiesWrapper.insertBefore(tag, amenityInput);
    });
  }

  function renderImagePreviews(facImagesPreview, currentImages) {
    if (!facImagesPreview) return;
    facImagesPreview.innerHTML = '';
    currentImages.forEach((src, i) => {
      const safeSrc = Utils.sanitizeUrl(src);
      const item = document.createElement('div');
      item.className = 'fac-img-preview-item';
      const img = document.createElement('img');
      img.src = safeSrc;
      img.alt = `Photo ${i + 1}`;
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'remove-img';
      btn.dataset.index = String(i);
      btn.innerHTML = '&times;';

      item.appendChild(img);
      item.appendChild(btn);
      facImagesPreview.appendChild(item);
    });
  }

  function renderVehiclesTable(allVehicles) {
    const vehiclesTableBody  = document.getElementById('vehiclesTableBody');
    const vehiclesEmptyState = document.getElementById('vehiclesEmptyState');
    if (!vehiclesTableBody) return;

    if (!allVehicles || allVehicles.length === 0) {
      vehiclesTableBody.innerHTML = '';
      if (vehiclesEmptyState) vehiclesEmptyState.style.display = 'block';
      return;
    }

    if (vehiclesEmptyState) vehiclesEmptyState.style.display = 'none';
    const editable = canEditCatalog();

    vehiclesTableBody.innerHTML = allVehicles.map(v => {
      const statusClass = v.status === 'Active' ? 'approved' :
                          v.status === 'Inactive' ? 'rejected' : 'pending';
      const name   = Utils.escapeHtml(v.name || '—');
      const desc   = Utils.escapeHtml(v.description || '—');
      const cap    = Utils.escapeHtml(v.capacity || '—');
      const status = Utils.escapeHtml(v.status || 'Active');
      const safeId = Utils.escapeHtml(v.id);

      return `
        <tr>
          <td><strong style="color:var(--navy);">${name}</strong></td>
          <td style="max-width:250px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="${desc}">${desc}</td>
          <td>${cap}</td>
          <td><span class="status-badge ${statusClass}"><span class="status-dot"></span> ${status}</span></td>
          <td>
            ${editable ? `
              <div class="table-actions">
                ${Utils.iconButton({ icon: 'edit',   label: 'Edit Vehicle',   onclick: `editVehicle('${safeId}')`,   variant: 'edit' })}
                ${Utils.iconButton({ icon: 'delete', label: 'Delete Vehicle', onclick: `deleteVehicle('${safeId}')`, variant: 'delete' })}
              </div>
            ` : viewOnlyLabelHtml()}
          </td>
        </tr>
      `;
    }).join('');
  }

  function renderDriversTable(allDrivers) {
    const driversTableBody  = document.getElementById('driversTableBody');
    const driversEmptyState = document.getElementById('driversEmptyState');
    if (!driversTableBody) return;

    if (!allDrivers || allDrivers.length === 0) {
      driversTableBody.innerHTML = '';
      if (driversEmptyState) driversEmptyState.style.display = 'block';
      return;
    }

    if (driversEmptyState) driversEmptyState.style.display = 'none';
    const editable = canEditCatalog();

    driversTableBody.innerHTML = allDrivers.map(d => {
      const statusClass = d.status === 'Active' ? 'approved' :
                          d.status === 'Inactive' ? 'rejected' : 'pending';
      const name   = Utils.escapeHtml(d.name || '—');
      const phone  = Utils.escapeHtml(d.phone || '—');
      const status = Utils.escapeHtml(d.status || 'Active');
      const safeId = Utils.escapeHtml(d.id);

      return `
        <tr>
          <td><strong style="color:var(--navy);">${name}</strong></td>
          <td>${phone}</td>
          <td><span class="status-badge ${statusClass}"><span class="status-dot"></span> ${status}</span></td>
          <td>
            ${editable ? `
              <div class="table-actions">
                ${Utils.iconButton({ icon: 'edit',   label: 'Edit Driver',   onclick: `editDriver('${safeId}')`,   variant: 'edit' })}
                ${Utils.iconButton({ icon: 'delete', label: 'Delete Driver', onclick: `deleteDriver('${safeId}')`, variant: 'delete' })}
              </div>
            ` : viewOnlyLabelHtml()}
          </td>
        </tr>
      `;
    }).join('');
  }

  function renderDepartmentsTable(allDepartments, selectedCategory = 'all') {
    const departmentsTableBody  = document.getElementById('departmentsTableBody');
    const departmentsEmptyState = document.getElementById('departmentsEmptyState');
    if (!departmentsTableBody) return;

    const list = Array.isArray(allDepartments)
      ? (selectedCategory && selectedCategory !== 'all'
          ? allDepartments.filter(d => d.category === selectedCategory)
          : allDepartments)
      : [];

    if (list.length === 0) {
      departmentsTableBody.innerHTML = '';
      if (departmentsEmptyState) departmentsEmptyState.style.display = 'block';
      return;
    }

    if (departmentsEmptyState) departmentsEmptyState.style.display = 'none';
    const editable = canEditCatalog();

    departmentsTableBody.innerHTML = list.map(d => {
      const statusClass = d.status === 'Active' ? 'approved' :
                          d.status === 'Inactive' ? 'rejected' : 'pending';
      const category = Utils.escapeHtml(d.category || 'College');
      const name     = Utils.escapeHtml(d.name || '—');
      const headUpper = String(d.headName || '').trim().toUpperCase();
      const headName = headUpper
        ? `<strong>${Utils.escapeHtml(headUpper)}</strong>`
        : '<span style="color:var(--gray-300); font-style:italic;">Not set (blank line on PDF)</span>';
      const status   = Utils.escapeHtml(d.status || 'Active');
      const safeId   = Utils.escapeHtml(d.id);

      return `
        <tr>
          <td><span class="user-badge internal">${category}</span></td>
          <td><strong style="color:var(--navy);">${name}</strong></td>
          <td>${headName}</td>
          <td><span class="status-badge ${statusClass}"><span class="status-dot"></span> ${status}</span></td>
          <td>
            ${editable ? `
              <div class="table-actions">
                ${Utils.iconButton({ icon: 'edit',   label: 'Edit Office / School',   onclick: `editDepartment('${safeId}')`,   variant: 'edit' })}
                ${Utils.iconButton({ icon: 'delete', label: 'Delete Office / School', onclick: `deleteDepartment('${safeId}')`, variant: 'delete' })}
              </div>
            ` : viewOnlyLabelHtml()}
          </td>
        </tr>
      `;
    }).join('');
  }

  function renderEquipmentsTable(allEquipments) {
    const equipmentsTableBody  = document.getElementById('equipmentsTableBody');
    const equipmentsEmptyState = document.getElementById('equipmentsEmptyState');
    if (!equipmentsTableBody) return;

    if (!allEquipments || allEquipments.length === 0) {
      equipmentsTableBody.innerHTML = '';
      if (equipmentsEmptyState) equipmentsEmptyState.style.display = 'block';
      return;
    }

    if (equipmentsEmptyState) equipmentsEmptyState.style.display = 'none';
    const editable = canEditCatalog();

    equipmentsTableBody.innerHTML = allEquipments.map(eq => {
      const statusClass   = eq.status === 'Active' ? 'approved' : 'rejected';
      const visKey        = Utils.normalizeFacilityVisibility(eq.visibility);
      const visLabel      = Utils.escapeHtml(Utils.formatFacilityVisibilityLabel(visKey));
      const visBadgeClass = visKey === 'internal' ? 'internal' : (visKey === 'external' ? 'external' : '');
      const name          = Utils.escapeHtml(eq.name || '—');
      const maxQtyText    = eq.maxQty ? Utils.escapeHtml(String(eq.maxQty)) : '<span style="color:var(--gray-300);">Unlimited</span>';
      const status        = Utils.escapeHtml(eq.status || 'Active');
      const safeId        = Utils.escapeHtml(eq.id);

      return `
        <tr>
          <td><strong style="color:var(--navy);">${name}</strong></td>
          <td><span class="user-badge ${visBadgeClass}" style="${visKey === 'both' ? 'background:rgba(10,22,40,0.08); color:var(--navy);' : ''}">${visLabel}</span></td>
          <td>${maxQtyText}</td>
          <td><span class="status-badge ${statusClass}"><span class="status-dot"></span> ${status}</span></td>
          <td>
            ${editable ? `
              <div class="table-actions">
                ${Utils.iconButton({ icon: 'edit',   label: 'Edit Equipment',   onclick: `editEquipment('${safeId}')`,   variant: 'edit' })}
                ${Utils.iconButton({ icon: 'delete', label: 'Delete Equipment', onclick: `deleteEquipment('${safeId}')`, variant: 'delete' })}
              </div>
            ` : viewOnlyLabelHtml()}
          </td>
        </tr>
      `;
    }).join('');
  }

  window.AdminCrudView = {
    renderFacilitiesTable,
    renderClassroomsTable,
    renderAmenityTags,
    renderImagePreviews,
    renderVehiclesTable,
    renderDriversTable,
    renderDepartmentsTable,
    renderEquipmentsTable
  };
})();
