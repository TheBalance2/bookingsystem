/* ============================================================
   Equipment Controller — San Isidro College Reservation System
   Controller Layer (js/controllers/equipment-controller.js)
   Manages Admin-only Equipment catalog CRUD (Name, Form
   Visibility, Optional Max Qty, Status) on dashboard.html.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'EquipmentController';

  let allEquipments       = [];
  let editingEquipmentId  = null;
  let deletingEquipmentId = null;
  let onEquipmentsChange  = null;

  const equipmentModal              = document.getElementById('equipmentModal');
  const equipmentForm               = document.getElementById('equipmentForm');
  const equipmentModalTitle         = document.getElementById('equipmentModalTitle');
  const addEquipmentBtn             = document.getElementById('addEquipmentBtn');
  const deleteEquipmentConfirmModal = document.getElementById('deleteEquipmentConfirmModal');
  const deleteEquipmentName         = document.getElementById('deleteEquipmentName');
  const confirmDeleteEquipmentBtn   = document.getElementById('confirmDeleteEquipmentBtn');

  function startListening(onChangeCallback) {
    if (typeof onChangeCallback === 'function') onEquipmentsChange = onChangeCallback;
    if (!window.EquipmentModel) return;

    EquipmentModel.listenAll((equipments) => {
      allEquipments = equipments;
      window._allEquipments = allEquipments;
      if (typeof onEquipmentsChange === 'function') onEquipmentsChange(allEquipments);
      if (window.AdminCrudView && typeof AdminCrudView.renderEquipmentsTable === 'function') {
        AdminCrudView.renderEquipmentsTable(allEquipments);
      }
    });
  }

  window.listenEquipments = startListening;

  if (addEquipmentBtn) {
    addEquipmentBtn.addEventListener('click', () => {
      if (window.Session && !Session.requireAdmin('manage equipments')) return;
      editingEquipmentId = null;
      if (equipmentModalTitle) equipmentModalTitle.textContent = 'Add Equipment';
      if (equipmentForm) equipmentForm.reset();
      if (equipmentModal) equipmentModal.classList.add('visible');
    });
  }

  window.editEquipment = function (docId) {
    if (window.Session && !Session.requireAdmin('manage equipments')) return;
    const eq = allEquipments.find(e => e.id === docId);
    if (!eq) return;

    editingEquipmentId = docId;
    if (equipmentModalTitle) equipmentModalTitle.textContent = 'Edit Equipment';

    const nameEl   = document.getElementById('eqName');
    const visEl    = document.getElementById('eqVisibility');
    const maxQtyEl = document.getElementById('eqMaxQty');
    const statusEl = document.getElementById('eqStatus');

    if (nameEl)   nameEl.value   = eq.name || '';
    if (visEl)    visEl.value    = Utils.normalizeFacilityVisibility(eq.visibility);
    if (maxQtyEl) maxQtyEl.value = eq.maxQty ? String(eq.maxQty) : '';
    if (statusEl) statusEl.value = eq.status || 'Active';

    if (equipmentModal) equipmentModal.classList.add('visible');
  };

  if (equipmentForm) {
    equipmentForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (window.Session && !Session.requireAdmin('manage equipments')) return;

      const name       = (document.getElementById('eqName')?.value || '').trim();
      const visibility = Utils.normalizeFacilityVisibility(document.getElementById('eqVisibility')?.value);
      const maxQtyRaw  = (document.getElementById('eqMaxQty')?.value || '').trim();
      const status     = document.getElementById('eqStatus')?.value || 'Active';

      if (!name) {
        alert('Please enter the equipment name.');
        return;
      }

      if (maxQtyRaw !== '' && (!/^\d+$/.test(maxQtyRaw) || parseInt(maxQtyRaw, 10) < 1)) {
        alert('Max quantity must be a whole number of 1 or higher (or leave blank for unlimited).');
        return;
      }

      const duplicate = allEquipments.find(item =>
        item && item.id !== editingEquipmentId &&
        String(item.name || '').trim().toLowerCase() === name.toLowerCase()
      );
      if (duplicate) {
        alert(`"${name}" already exists in the equipment list.`);
        return;
      }

      const submitBtn = document.getElementById('equipmentSubmitBtn');
      if (submitBtn) {
        submitBtn.innerHTML = '<span class="spinner"></span> Saving...';
        submitBtn.classList.add('loading');
        submitBtn.disabled = true;
      }

      try {
        const wasEditing = Boolean(editingEquipmentId);
        const savedId = await EquipmentModel.save(
          editingEquipmentId,
          { name, visibility, maxQty: maxQtyRaw === '' ? null : parseInt(maxQtyRaw, 10), status },
          allEquipments.length
        );

        if (window.ActivityLogModel) {
          ActivityLogModel.log(wasEditing ? 'EQUIPMENT_UPDATE' : 'EQUIPMENT_CREATE', 'Equipment', {
            targetId:    savedId,
            targetLabel: name,
            details:     { name, visibility, maxQty: maxQtyRaw === '' ? 'Unlimited' : Number(maxQtyRaw), status }
          });
        }

        UiView.showToast(
          'success',
          wasEditing ? 'Equipment Updated' : 'Equipment Added',
          `"${name}" has been ${wasEditing ? 'updated' : 'added'} successfully.`
        );
        window.closeEquipmentModal();
      } catch (err) {
        Logger.error(LAYER, 'Equipment save error:', err);
        UiView.showToast('error', 'Error', 'Failed to save equipment. Please publish updated firestore.rules and try again.');
      } finally {
        if (submitBtn) {
          submitBtn.innerHTML = 'Save Equipment';
          submitBtn.classList.remove('loading');
          submitBtn.disabled = false;
        }
      }
    });
  }

  window.deleteEquipment = function (docId) {
    if (window.Session && !Session.requireAdmin('delete equipments')) return;
    const eq = allEquipments.find(e => e.id === docId);
    if (!eq) return;

    deletingEquipmentId = docId;
    if (deleteEquipmentName) deleteEquipmentName.textContent = `"${eq.name}"`;
    if (deleteEquipmentConfirmModal) deleteEquipmentConfirmModal.classList.add('visible');
  };

  if (confirmDeleteEquipmentBtn) {
    confirmDeleteEquipmentBtn.addEventListener('click', async () => {
      if (!deletingEquipmentId) return;
      if (window.Session && !Session.requireAdmin('delete equipments')) return;

      try {
        const eq = allEquipments.find(e => e.id === deletingEquipmentId);
        const targetId = deletingEquipmentId;
        await EquipmentModel.remove(deletingEquipmentId);
        if (window.ActivityLogModel) {
          ActivityLogModel.log('EQUIPMENT_DELETE', 'Equipment', {
            targetId,
            targetLabel: eq ? eq.name : targetId,
            details:     { name: eq?.name || '' }
          });
        }
        UiView.showToast('warning', 'Equipment Deleted', `"${eq?.name || 'Equipment'}" has been removed.`);
        window.closeDeleteEquipmentModal();
      } catch (err) {
        Logger.error(LAYER, 'Delete equipment error:', err);
        UiView.showToast('error', 'Error', 'Failed to delete equipment.');
      }
    });
  }

  window.closeEquipmentModal = function () {
    if (equipmentModal) equipmentModal.classList.remove('visible');
    editingEquipmentId = null;
  };

  window.closeDeleteEquipmentModal = function () {
    if (deleteEquipmentConfirmModal) deleteEquipmentConfirmModal.classList.remove('visible');
    deletingEquipmentId = null;
  };

  [equipmentModal, deleteEquipmentConfirmModal].forEach(modal => {
    if (modal) {
      modal.addEventListener('click', (e) => {
        if (e.target === modal) {
          if (modal === equipmentModal) window.closeEquipmentModal();
          else if (modal === deleteEquipmentConfirmModal) window.closeDeleteEquipmentModal();
        }
      });
    }
  });

  window.EquipmentController = {
    startListening,
    getAll: () => allEquipments
  };
})();
