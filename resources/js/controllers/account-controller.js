/* ============================================================
   Account Controller — San Isidro College Reservation System
   Controller Layer (resources/js/controllers/account-controller.js)
   Handles True Admin management of Staff (Admin / Facility-In-Charge)
   and Registered Requester (Internal / External) accounts, including
   direct password resets and status activation/deactivation.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'AccountController';

  let allUsers              = [];
  let allRequesters         = [];
  let activeAccountTab      = 'staff';
  let unsubscribeUsers      = null;
  let unsubscribeRequesters = null;
  let editingUid            = null;
  let deletingUid           = null;
  let resettingPwdUid       = null;

  const accountsTableBody           = document.getElementById('accountsTableBody');
  const accountsEmptyState          = document.getElementById('accountsEmptyState');
  const staffAccountsCard           = document.getElementById('staffAccountsCard');
  const requesterAccountsCard       = document.getElementById('requesterAccountsCard');
  const requesterAccountsTableBody  = document.getElementById('requesterAccountsTableBody');
  const requesterAccountsEmptyState = document.getElementById('requesterAccountsEmptyState');
  const tabStaffAccounts            = document.getElementById('tabStaffAccounts');
  const tabRequesterAccounts        = document.getElementById('tabRequesterAccounts');
  const countStaffAccounts          = document.getElementById('countStaffAccounts');
  const countRequesterAccounts      = document.getElementById('countRequesterAccounts');
  const addAccountBtn               = document.getElementById('addAccountBtn');

  // Create / Edit Staff Modal
  const accountModal              = document.getElementById('accountModal');
  const accountModalTitle         = document.getElementById('accountModalTitle');
  const accountForm               = document.getElementById('accountForm');
  const accLastNameInput          = document.getElementById('accLastName');
  const accFirstNameInput         = document.getElementById('accFirstName');
  const accMiddleInitialInput     = document.getElementById('accMiddleInitial');
  const accEmailInput             = document.getElementById('accEmail');
  const accContactInput           = document.getElementById('accContact');
  const accPositionInput          = document.getElementById('accPosition');
  const accRoleSelect             = document.getElementById('accRole');
  const accStatusSelect           = document.getElementById('accStatus');
  const accPasswordGroup          = document.getElementById('accPasswordGroup');
  const accPasswordInput          = document.getElementById('accPassword');
  const accPasswordConfirmInput   = document.getElementById('accPasswordConfirm');
  const toggleAccPasswordBtn      = document.getElementById('toggleAccPasswordBtn');
  const accountSubmitBtn          = document.getElementById('accountSubmitBtn');

  // Direct Password Reset Modal
  const resetAccountPasswordModal = document.getElementById('resetAccountPasswordModal');
  const resetAccountPasswordForm  = document.getElementById('resetAccountPasswordForm');
  const resetPwdTargetLabel       = document.getElementById('resetPwdTargetLabel');
  const resetPwdNewInput          = document.getElementById('resetPwdNewInput');
  const resetPwdConfirmInput      = document.getElementById('resetPwdConfirmInput');
  const resetPwdAdminInput        = document.getElementById('resetPwdAdminInput');
  const resetPwdToggleBtn         = document.getElementById('resetPwdToggleBtn');
  const resetPwdError             = document.getElementById('resetPwdError');
  const resetPwdCancelBtn         = document.getElementById('resetPwdCancelBtn');
  const resetPwdSubmitBtn         = document.getElementById('resetPwdSubmitBtn');

  // Delete Account Modal
  const deleteAccountConfirmModal = document.getElementById('deleteAccountConfirmModal');
  const deleteAccountNameEl       = document.getElementById('deleteAccountName');
  const confirmDeleteAccountBtn   = document.getElementById('confirmDeleteAccountBtn');

  function bindPhMobileInput(el) {
    if (!el) return;
    if (window.Utils && typeof Utils.stripNonDigitsInput === 'function') {
      Utils.stripNonDigitsInput(el);
    }
    el.addEventListener('input', () => {
      const digits = el.value.replace(/\D+/g, '').slice(0, 11);
      if (el.value !== digits) el.value = digits;
    });
  }

  function bindDefaultNAInput(el) {
    if (!el) return;
    el.addEventListener('focus', () => {
      if (String(el.value || '').trim().toUpperCase() === 'N/A' && typeof el.select === 'function') {
        el.select();
      }
    });
    el.addEventListener('blur', () => {
      const cleaned = String(el.value || '').trim().replace(/\.+$/, '');
      el.value = (window.Utils && typeof Utils.orNA === 'function') ? Utils.orNA(cleaned) : (cleaned || 'N/A');
    });
  }

  bindPhMobileInput(accContactInput);
  bindDefaultNAInput(accMiddleInitialInput);

  if (toggleAccPasswordBtn && accPasswordInput) {
    toggleAccPasswordBtn.addEventListener('click', () => {
      const isPwd = accPasswordInput.type === 'password';
      accPasswordInput.type = isPwd ? 'text' : 'password';
      if (accPasswordConfirmInput) accPasswordConfirmInput.type = isPwd ? 'text' : 'password';
      toggleAccPasswordBtn.textContent = isPwd ? 'Hide' : 'Show';
    });
  }

  if (resetPwdToggleBtn && resetPwdNewInput) {
    resetPwdToggleBtn.addEventListener('click', () => {
      const isPwd = resetPwdNewInput.type === 'password';
      resetPwdNewInput.type = isPwd ? 'text' : 'password';
      if (resetPwdConfirmInput) resetPwdConfirmInput.type = isPwd ? 'text' : 'password';
      resetPwdToggleBtn.textContent = isPwd ? 'Hide' : 'Show';
    });
  }

  function formatTimestamp(ts) {
    if (!ts) return 'Never';
    let ms = 0;
    if (typeof ts.toMillis === 'function') ms = ts.toMillis();
    else if (typeof ts.seconds === 'number') ms = ts.seconds * 1000;
    else ms = new Date(ts).getTime();
    if (!ms || Number.isNaN(ms)) return 'Never';
    return new Date(ms).toLocaleString('en-PH', {
      year: 'numeric', month: 'short', day: 'numeric',
      hour: 'numeric', minute: '2-digit'
    });
  }

  function countActiveAdmins(excludeUid = '') {
    return allUsers.filter(u =>
      u && u.role === 'admin' && u.status === 'Active' && (!excludeUid || u.uid !== excludeUid)
    ).length;
  }

  function findUserByUid(uid) {
    return allUsers.find(u => u.uid === uid) || allRequesters.find(u => u.uid === uid) || null;
  }

  function switchAccountTab(tab) {
    activeAccountTab = tab === 'requester' ? 'requester' : 'staff';
    if (tabStaffAccounts) tabStaffAccounts.classList.toggle('active', activeAccountTab === 'staff');
    if (tabRequesterAccounts) tabRequesterAccounts.classList.toggle('active', activeAccountTab === 'requester');
    if (staffAccountsCard) staffAccountsCard.style.display = activeAccountTab === 'staff' ? 'block' : 'none';
    if (requesterAccountsCard) requesterAccountsCard.style.display = activeAccountTab === 'requester' ? 'block' : 'none';
    if (addAccountBtn) addAccountBtn.style.display = activeAccountTab === 'staff' ? 'inline-flex' : 'none';
  }

  if (tabStaffAccounts) {
    tabStaffAccounts.addEventListener('click', () => switchAccountTab('staff'));
  }
  if (tabRequesterAccounts) {
    tabRequesterAccounts.addEventListener('click', () => switchAccountTab('requester'));
  }

  function renderAccountsTable() {
    if (countStaffAccounts) countStaffAccounts.textContent = String(allUsers.length);
    if (!accountsTableBody) return;

    if (!allUsers || allUsers.length === 0) {
      accountsTableBody.innerHTML = '';
      if (accountsEmptyState) accountsEmptyState.style.display = 'block';
      return;
    }

    if (accountsEmptyState) accountsEmptyState.style.display = 'none';
    const currentUid = (window.Session && Session.profile && Session.profile.uid) || '';

    accountsTableBody.innerHTML = allUsers.map(u => {
      const isSelf      = u.uid === currentUid;
      const isAdmin     = u.role === 'admin';
      const statusClass = u.status === 'Active' ? 'approved' : 'rejected';
      const roleBadge   = isAdmin
        ? '<span class="role-badge role-badge-admin">Administrator</span>'
        : '<span class="role-badge role-badge-fic">Facility-In-Charge</span>';
      const fullName    = Utils.escapeHtml(u.fullName || '—');
      const email       = Utils.escapeHtml(u.email || '—');
      const contact     = Utils.escapeHtml(u.contactNumber || '—');
      const position    = Utils.escapeHtml(u.position || '—');
      const statusText  = Utils.escapeHtml(u.status || 'Active');
      const lastLogin   = Utils.escapeHtml(formatTimestamp(u.lastLoginAt));
      const safeUid     = Utils.escapeHtml(u.uid);
      const isActive    = u.status === 'Active';
      const toggleLabel = isActive ? 'Deactivate Account' : 'Activate Account';
      const isLastAdmin = isAdmin && isActive && countActiveAdmins(u.uid) === 0;

      const actionsHtml = [
        Utils.iconButton({ icon: 'edit', label: 'Edit Profile', onclick: `editAccount('${safeUid}')`, variant: 'edit' }),
        Utils.iconButton({ icon: 'key',  label: 'Reset Password', onclick: `sendAccountPasswordReset('${safeUid}')`, variant: 'view' }),
        Utils.iconButton({ icon: 'logs', label: 'View Activity Logs', onclick: `viewAccountActivity('${safeUid}')`, variant: 'view' }),
        (!isSelf && !isLastAdmin)
          ? Utils.iconButton({
              icon:    isActive ? 'deactivate' : 'activate',
              label:   toggleLabel,
              onclick: `toggleAccountStatus('${safeUid}')`,
              variant: isActive ? 'warning' : 'approve'
            })
          : '',
        (!isSelf && !isLastAdmin)
          ? Utils.iconButton({ icon: 'delete', label: 'Remove Account Access', onclick: `deleteAccount('${safeUid}')`, variant: 'delete' })
          : ''
      ].join('');

      return `
        <tr>
          <td>
            <strong style="color:var(--navy);">${fullName}</strong>
            ${isSelf ? '<span class="user-badge internal" style="margin-left:6px; font-size:0.7rem;">You</span>' : ''}
            <br><small style="color:var(--gray-300); font-family:monospace;">ID: ${safeUid}</small>
          </td>
          <td>${email}</td>
          <td>${position}<br><small style="color:var(--gray-400);">${contact}</small></td>
          <td>${roleBadge}</td>
          <td><span class="status-badge ${statusClass}"><span class="status-dot"></span> ${statusText}</span></td>
          <td><small style="color:var(--gray-400);">${lastLogin}</small></td>
          <td>
            <div class="table-actions">
              ${actionsHtml}
            </div>
          </td>
        </tr>
      `;
    }).join('');
  }

  function renderRequesterAccountsTable() {
    if (countRequesterAccounts) countRequesterAccounts.textContent = String(allRequesters.length);
    if (!requesterAccountsTableBody) return;

    if (!allRequesters || allRequesters.length === 0) {
      requesterAccountsTableBody.innerHTML = '';
      if (requesterAccountsEmptyState) requesterAccountsEmptyState.style.display = 'block';
      return;
    }

    if (requesterAccountsEmptyState) requesterAccountsEmptyState.style.display = 'none';

    requesterAccountsTableBody.innerHTML = allRequesters.map(u => {
      const rp          = u.requesterProfile || {};
      const reqType     = rp.requesterType === 'External' ? 'External' : 'Internal';
      const typeClass   = reqType === 'External' ? 'external' : 'internal';
      const affiliation = reqType === 'Internal'
        ? (rp.collegeSchool || rp.department || rp.parentDepartment || u.position || '—')
        : (rp.organization || rp.agencyName || rp.officeName || u.position || '—');
      const fullName    = Utils.escapeHtml(u.fullName || '—');
      const email       = Utils.escapeHtml(u.email || '—');
      const contact     = Utils.escapeHtml(u.contactNumber || '—');
      const safeAffil   = Utils.escapeHtml(affiliation);
      const statusClass = u.status === 'Active' ? 'approved' : 'rejected';
      const statusText  = Utils.escapeHtml(u.status || 'Active');
      const lastLogin   = Utils.escapeHtml(formatTimestamp(u.lastLoginAt));
      const safeUid     = Utils.escapeHtml(u.uid);
      const isActive    = u.status === 'Active';

      const actionsHtml = [
        Utils.iconButton({ icon: 'key',  label: 'Reset Password', onclick: `sendAccountPasswordReset('${safeUid}')`, variant: 'view' }),
        Utils.iconButton({
          icon:    isActive ? 'deactivate' : 'activate',
          label:   isActive ? 'Deactivate Requester' : 'Activate Requester',
          onclick: `toggleAccountStatus('${safeUid}')`,
          variant: isActive ? 'warning' : 'approve'
        }),
        Utils.iconButton({ icon: 'delete', label: 'Remove Requester Account', onclick: `deleteAccount('${safeUid}')`, variant: 'delete' })
      ].join('');

      return `
        <tr>
          <td>
            <strong style="color:var(--navy);">${fullName}</strong>
            <br><small style="color:var(--gray-300); font-family:monospace;">ID: ${safeUid}</small>
          </td>
          <td>${email}</td>
          <td>
            <span class="user-badge ${typeClass}" style="font-size:0.74rem;">${reqType}</span>
            <br><small style="color:var(--gray-400);">${safeAffil}</small>
          </td>
          <td>${contact}</td>
          <td><span class="status-badge ${statusClass}"><span class="status-dot"></span> ${statusText}</span></td>
          <td><small style="color:var(--gray-400);">${lastLogin}</small></td>
          <td>
            <div class="table-actions">
              ${actionsHtml}
            </div>
          </td>
        </tr>
      `;
    }).join('');
  }

  function startListening(onChanged) {
    if (unsubscribeUsers) {
      unsubscribeUsers();
      unsubscribeUsers = null;
    }
    if (unsubscribeRequesters) {
      unsubscribeRequesters();
      unsubscribeRequesters = null;
    }
    if (!window.Session || !Session.isAdmin()) return;

    unsubscribeUsers = UserModel.listenAll(users => {
      allUsers = users;
      window._allUsers = allUsers;
      renderAccountsTable();
      if (typeof onChanged === 'function') onChanged(allUsers);
    });

    if (typeof UserModel.listenRequesters === 'function') {
      unsubscribeRequesters = UserModel.listenRequesters(requesters => {
        allRequesters = requesters;
        window._allRequesters = allRequesters;
        renderRequesterAccountsTable();
      });
    }
  }

  // ---- Open Create Staff Modal ----
  if (addAccountBtn) {
    addAccountBtn.addEventListener('click', () => {
      if (!Session.requireAdmin('create staff accounts')) return;
      editingUid = null;
      if (accountModalTitle) accountModalTitle.textContent = 'Add Staff Account';
      if (accountForm) accountForm.reset();
      if (accMiddleInitialInput) accMiddleInitialInput.value = 'N/A';
      if (accEmailInput) accEmailInput.disabled = false;
      if (accRoleSelect) {
        accRoleSelect.value = 'facility_incharge';
        accRoleSelect.disabled = false;
      }
      if (accStatusSelect) accStatusSelect.disabled = false;
      if (accPasswordGroup) accPasswordGroup.style.display = 'block';
      if (accPasswordInput) accPasswordInput.type = 'password';
      if (accPasswordConfirmInput) accPasswordConfirmInput.type = 'password';
      if (toggleAccPasswordBtn) toggleAccPasswordBtn.textContent = 'Show';
      if (accountSubmitBtn) accountSubmitBtn.textContent = 'Create Account';
      if (accountModal) accountModal.classList.add('visible');
    });
  }

  // ---- Open Edit Staff Modal ----
  window.editAccount = function (uid) {
    if (!Session.requireAdmin('edit accounts')) return;
    const user = allUsers.find(u => u.uid === uid);
    if (!user) return;

    editingUid = uid;
    if (accountModalTitle) accountModalTitle.textContent = 'Edit Account Details';
    const hasSplit = Boolean(user.lastName || user.firstName);
    const nameParts = hasSplit
      ? {
          lastName:      String(user.lastName || '').trim(),
          firstName:     String(user.firstName || '').trim(),
          middleInitial: Utils.orNA(String(user.middleInitial || '').replace(/\.+$/, ''))
        }
      : Utils.parseFullNameParts(user.fullName || '');

    if (accLastNameInput)      accLastNameInput.value      = nameParts.lastName;
    if (accFirstNameInput)     accFirstNameInput.value     = nameParts.firstName;
    if (accMiddleInitialInput) accMiddleInitialInput.value = nameParts.middleInitial || 'N/A';
    if (accEmailInput) {
      accEmailInput.value = user.email || '';
      accEmailInput.disabled = true;
    }
    if (accContactInput)  accContactInput.value  = user.contactNumber || '';
    if (accPositionInput) accPositionInput.value = user.position || '';
    if (accRoleSelect) {
      accRoleSelect.value = user.role === 'admin' ? 'admin' : 'facility_incharge';
      accRoleSelect.disabled = true;
    }
    if (accStatusSelect) {
      accStatusSelect.value = user.status || 'Active';
      const currentUid = (Session.profile && Session.profile.uid) || '';
      const isLastAdmin = user.role === 'admin' && user.status === 'Active' && countActiveAdmins(uid) === 0;
      accStatusSelect.disabled = (uid === currentUid || isLastAdmin);
    }
    if (accPasswordGroup) accPasswordGroup.style.display = 'none';
    if (accountSubmitBtn) accountSubmitBtn.textContent = 'Save Changes';
    if (accountModal) accountModal.classList.add('visible');
  };

  window.closeAccountModal = function () {
    if (accountModal) accountModal.classList.remove('visible');
    editingUid = null;
  };

  if (accountForm) {
    accountForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!Session.requireAdmin('manage accounts')) return;

      const lastName      = (accLastNameInput ? accLastNameInput.value : '').trim();
      const firstName     = (accFirstNameInput ? accFirstNameInput.value : '').trim();
      const rawMi         = (accMiddleInitialInput ? accMiddleInitialInput.value : '').trim().replace(/\.+$/, '');
      const middleInitial = Utils.orNA(rawMi);
      const fullName      = Utils.formatCombinedName(lastName, firstName, middleInitial);
      const email         = (accEmailInput ? accEmailInput.value : '').trim().toLowerCase();
      const contactNumber = (accContactInput ? accContactInput.value : '').trim();
      const position      = (accPositionInput ? accPositionInput.value : '').trim();
      const role          = (accRoleSelect && accRoleSelect.value === 'admin') ? 'admin' : 'facility_incharge';
      const status        = accStatusSelect ? accStatusSelect.value : 'Active';

      if (!lastName)  { alert('Please enter the last name.'); if (accLastNameInput) accLastNameInput.focus(); return; }
      if (!firstName) { alert('Please enter the first name.'); if (accFirstNameInput) accFirstNameInput.focus(); return; }
      if (!email || !Utils.isValidEmail(email)) { alert('Please enter a valid email address.'); if (accEmailInput) accEmailInput.focus(); return; }
      if (!Utils.isValidPhMobile(contactNumber)) {
        alert('Contact number must be a valid 11-digit Philippine mobile number starting with 09 (e.g. 09171234567).');
        if (accContactInput) accContactInput.focus();
        return;
      }
      if (!position) { alert('Please enter the position or title.'); if (accPositionInput) accPositionInput.focus(); return; }

      if (!editingUid) {
        const pwd        = accPasswordInput ? accPasswordInput.value : '';
        const pwdConfirm = accPasswordConfirmInput ? accPasswordConfirmInput.value : '';
        if (!pwd || pwd.length < 8 || !/[A-Za-z]/.test(pwd) || !/\d/.test(pwd)) {
          alert('Initial password must be at least 8 characters and include at least one letter and one number.');
          return;
        }
        if (pwd !== pwdConfirm) {
          alert('Passwords do not match.');
          return;
        }

        if (accountSubmitBtn) {
          accountSubmitBtn.innerHTML = '<span class="spinner"></span> Creating...';
          accountSubmitBtn.classList.add('loading');
          accountSubmitBtn.disabled = true;
        }

        try {
          const created = await UserModel.create({
            email,
            password: pwd,
            lastName,
            firstName,
            middleInitial,
            fullName,
            contactNumber,
            position,
            role,
            status
          });

          const newUid = (created && created.uid) || email;

          if (window.ActivityLogModel) {
            ActivityLogModel.log('ACCOUNT_CREATE', 'Account', {
              targetId:    newUid,
              targetLabel: `${fullName} (${email})`,
              details:     { email, fullName, contactNumber, position, role, status }
            });
          }

          const roleLabel = role === 'admin' ? 'Administrator' : 'Facility-In-Charge';
          UiView.showToast('success', 'Account Created', `${roleLabel} account for "${fullName}" is ready to use.`);
          window.closeAccountModal();
        } catch (err) {
          Logger.error(LAYER, 'Create account error:', err);
          UiView.showToast('error', 'Failed to Create Account', (err && err.message) || 'Could not create account.');
        } finally {
          if (accountSubmitBtn) {
            accountSubmitBtn.innerHTML = 'Create Account';
            accountSubmitBtn.classList.remove('loading');
            accountSubmitBtn.disabled = false;
          }
        }
      } else {
        const existingUser = allUsers.find(u => u.uid === editingUid);
        if (existingUser && existingUser.role === 'admin' && status === 'Inactive' && countActiveAdmins(editingUid) === 0) {
          UiView.showToast('warning', 'Action Blocked', 'Cannot deactivate the last active Administrator account.');
          return;
        }

        if (accountSubmitBtn) {
          accountSubmitBtn.innerHTML = '<span class="spinner"></span> Saving...';
          accountSubmitBtn.classList.add('loading');
          accountSubmitBtn.disabled = true;
        }

        try {
          await UserModel.update(editingUid, { lastName, firstName, middleInitial, fullName, contactNumber, position, status });
          if (window.ActivityLogModel) {
            ActivityLogModel.log('ACCOUNT_UPDATE', 'Account', {
              targetId:    editingUid,
              targetLabel: `${fullName} (${email})`,
              details:     { fullName, contactNumber, position, status }
            });
          }
          UiView.showToast('success', 'Account Updated', `Changes saved for "${fullName}".`);
          window.closeAccountModal();
        } catch (err) {
          Logger.error(LAYER, 'Update account error:', err);
          UiView.showToast('error', 'Error', (err && err.message) || 'Failed to update account details.');
        } finally {
          if (accountSubmitBtn) {
            accountSubmitBtn.innerHTML = 'Save Changes';
            accountSubmitBtn.classList.remove('loading');
            accountSubmitBtn.disabled = false;
          }
        }
      }
    });
  }

  // ---- Activate / Deactivate ----
  window.toggleAccountStatus = async function (uid) {
    if (!Session.requireAdmin('change account status')) return;
    const currentUid = (Session.profile && Session.profile.uid) || '';
    if (uid === currentUid) {
      UiView.showToast('warning', 'Action Blocked', 'You cannot deactivate your own Administrator account.');
      return;
    }

    const user = findUserByUid(uid);
    if (!user) return;

    const nextStatus = user.status === 'Active' ? 'Inactive' : 'Active';
    if (user.role === 'admin' && nextStatus === 'Inactive' && countActiveAdmins(uid) === 0) {
      UiView.showToast('warning', 'Action Blocked', 'Cannot deactivate the last active Administrator account.');
      return;
    }
    if (!confirm(`${nextStatus === 'Inactive' ? 'Deactivate' : 'Activate'} account for "${user.fullName || user.email}"?`)) {
      return;
    }

    try {
      await UserModel.setStatus(uid, nextStatus);
      if (window.ActivityLogModel) {
        ActivityLogModel.log(nextStatus === 'Active' ? 'ACCOUNT_ACTIVATE' : 'ACCOUNT_DEACTIVATE', 'Account', {
          targetId:    uid,
          targetLabel: `${user.fullName} (${user.email})`,
          details:     { previousStatus: user.status, newStatus: nextStatus, role: user.role }
        });
      }
      UiView.showToast(
        nextStatus === 'Active' ? 'success' : 'warning',
        `Account ${nextStatus}`,
        `"${user.fullName || user.email}" is now ${nextStatus.toLowerCase()}.`
      );
    } catch (err) {
      Logger.error(LAYER, 'Toggle status error:', err);
      UiView.showToast('error', 'Error', (err && err.message) || 'Failed to update account status.');
    }
  };

  // ---- Direct Admin Password Reset ----
  function closeResetPasswordModal() {
    if (resetAccountPasswordModal) resetAccountPasswordModal.classList.remove('visible');
    resettingPwdUid = null;
    if (resetAccountPasswordForm) resetAccountPasswordForm.reset();
    if (resetPwdError) {
      resetPwdError.style.display = 'none';
      resetPwdError.textContent = '';
    }
    if (resetPwdNewInput) resetPwdNewInput.type = 'password';
    if (resetPwdConfirmInput) resetPwdConfirmInput.type = 'password';
    if (resetPwdToggleBtn) resetPwdToggleBtn.textContent = 'Show';
  }

  window.closeResetAccountPasswordModal = closeResetPasswordModal;
  if (resetPwdCancelBtn) {
    resetPwdCancelBtn.addEventListener('click', closeResetPasswordModal);
  }

  window.sendAccountPasswordReset = async function (uid) {
    if (!Session.requireAdmin('reset account passwords')) return;
    const user = findUserByUid(uid);
    if (!user || !user.email) return;

    if (!resetAccountPasswordModal || !resetAccountPasswordForm) {
      const newPassword = prompt(`Enter a new password for ${user.email} (min 8 chars, letter + number):`);
      if (!newPassword) return;
      if (newPassword.length < 8 || !/[A-Za-z]/.test(newPassword) || !/\d/.test(newPassword)) {
        UiView.showToast('error', 'Invalid Password', 'New password must be at least 8 characters and include a letter and a number.');
        return;
      }
      const adminPassword = prompt('Confirm your Administrator password:');
      if (!adminPassword) return;
      try {
        await UserModel.resetPassword(uid, adminPassword, newPassword);
        UiView.showToast('success', 'Password Reset', `Password updated for ${user.email}.`);
      } catch (err) {
        Logger.error(LAYER, 'Password reset error:', err);
        UiView.showToast('error', 'Error', (err && err.message) || 'Failed to reset password.');
      }
      return;
    }

    resettingPwdUid = uid;
    if (resetAccountPasswordForm) resetAccountPasswordForm.reset();
    if (resetPwdTargetLabel) resetPwdTargetLabel.textContent = `${user.fullName || user.email} (${user.email})`;
    if (resetPwdError) {
      resetPwdError.style.display = 'none';
      resetPwdError.textContent = '';
    }
    if (resetPwdNewInput) resetPwdNewInput.type = 'password';
    if (resetPwdConfirmInput) resetPwdConfirmInput.type = 'password';
    if (resetPwdToggleBtn) resetPwdToggleBtn.textContent = 'Show';
    resetAccountPasswordModal.classList.add('visible');
    if (resetPwdNewInput) resetPwdNewInput.focus();
  };

  if (resetAccountPasswordForm) {
    resetAccountPasswordForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!resettingPwdUid || !Session.requireAdmin('reset account passwords')) return;

      const user = findUserByUid(resettingPwdUid);
      const newPassword   = resetPwdNewInput ? resetPwdNewInput.value : '';
      const confirmPwd    = resetPwdConfirmInput ? resetPwdConfirmInput.value : '';
      const adminPassword = resetPwdAdminInput ? resetPwdAdminInput.value : '';

      const showModalError = (msg) => {
        if (!resetPwdError) {
          alert(msg);
          return;
        }
        resetPwdError.textContent = msg;
        resetPwdError.style.display = 'block';
      };

      if (!newPassword || newPassword.length < 8 || !/[A-Za-z]/.test(newPassword) || !/\d/.test(newPassword)) {
        showModalError('New password must be at least 8 characters and include at least one letter and one number.');
        if (resetPwdNewInput) resetPwdNewInput.focus();
        return;
      }
      if (newPassword !== confirmPwd) {
        showModalError('New password and confirmation do not match.');
        if (resetPwdConfirmInput) resetPwdConfirmInput.focus();
        return;
      }
      if (!adminPassword) {
        showModalError('Please enter your Administrator password to confirm.');
        if (resetPwdAdminInput) resetPwdAdminInput.focus();
        return;
      }

      if (resetPwdError) {
        resetPwdError.style.display = 'none';
        resetPwdError.textContent = '';
      }
      if (resetPwdSubmitBtn) {
        resetPwdSubmitBtn.innerHTML = '<span class="spinner"></span> Resetting...';
        resetPwdSubmitBtn.classList.add('loading');
        resetPwdSubmitBtn.disabled = true;
      }

      try {
        await UserModel.resetPassword(resettingPwdUid, adminPassword, newPassword);
        const label = user ? user.email : resettingPwdUid;
        closeResetPasswordModal();
        UiView.showToast('success', 'Password Reset', `Password updated successfully for ${label}.`);
      } catch (err) {
        Logger.error(LAYER, 'Password reset error:', err);
        showModalError((err && err.message) || 'Failed to reset password.');
      } finally {
        if (resetPwdSubmitBtn) {
          resetPwdSubmitBtn.innerHTML = 'Reset Password';
          resetPwdSubmitBtn.classList.remove('loading');
          resetPwdSubmitBtn.disabled = false;
        }
      }
    });
  }

  // ---- View Activity Logs for Specific User ----
  window.viewAccountActivity = function (uid) {
    if (!Session.requireAdmin('view activity logs')) return;
    if (typeof window.showSection === 'function') {
      window.showSection('activityLogs');
    }
    if (window.ActivityLogController && typeof ActivityLogController.filterByActor === 'function') {
      ActivityLogController.filterByActor(uid);
    }
  };

  // ---- Delete Account Profile ----
  window.deleteAccount = function (uid) {
    if (!Session.requireAdmin('delete accounts')) return;
    const currentUid = (Session.profile && Session.profile.uid) || '';
    if (uid === currentUid) {
      UiView.showToast('warning', 'Action Blocked', 'You cannot delete your own Administrator account.');
      return;
    }

    const user = findUserByUid(uid);
    if (!user) return;

    if (user.role === 'admin' && user.status === 'Active' && countActiveAdmins(uid) === 0) {
      UiView.showToast('warning', 'Action Blocked', 'Cannot remove the last active Administrator account.');
      return;
    }

    deletingUid = uid;
    if (deleteAccountNameEl) deleteAccountNameEl.textContent = `"${user.fullName || user.email}" (${user.email})`;
    if (deleteAccountConfirmModal) deleteAccountConfirmModal.classList.add('visible');
  };

  window.closeDeleteAccountModal = function () {
    if (deleteAccountConfirmModal) deleteAccountConfirmModal.classList.remove('visible');
    deletingUid = null;
  };

  if (confirmDeleteAccountBtn) {
    confirmDeleteAccountBtn.addEventListener('click', async () => {
      if (!deletingUid || !Session.requireAdmin('delete accounts')) return;
      const user = findUserByUid(deletingUid);
      const targetUid = deletingUid;
      if (user && user.role === 'admin' && user.status === 'Active' && countActiveAdmins(targetUid) === 0) {
        window.closeDeleteAccountModal();
        UiView.showToast('warning', 'Action Blocked', 'Cannot remove the last active Administrator account.');
        return;
      }
      window.closeDeleteAccountModal();

      if (window.UiView && typeof UiView.requirePassword === 'function') {
        const verified = await UiView.requirePassword(`remove account access for "${user?.fullName || user?.email || targetUid}"`);
        if (!verified) return;
      }

      try {
        await UserModel.remove(targetUid);
        if (window.ActivityLogModel) {
          ActivityLogModel.log('ACCOUNT_DELETE', 'Account', {
            targetId:    targetUid,
            targetLabel: user ? `${user.fullName} (${user.email})` : targetUid,
            details:     { email: user?.email || '', fullName: user?.fullName || '', role: user?.role || '' }
          });
        }
        UiView.showToast('warning', 'Account Access Removed', `"${user?.fullName || user?.email || 'Account'}" has been removed and can no longer sign in.`);
      } catch (err) {
        Logger.error(LAYER, 'Delete account error:', err);
        UiView.showToast('error', 'Error', (err && err.message) || 'Failed to delete account profile.');
      }
    });
  }

  [accountModal, resetAccountPasswordModal, deleteAccountConfirmModal].forEach(modal => {
    if (!modal) return;
    modal.addEventListener('click', (e) => {
      if (e.target === modal) {
        if (modal === accountModal) window.closeAccountModal();
        else if (modal === resetAccountPasswordModal) closeResetPasswordModal();
        else if (modal === deleteAccountConfirmModal) window.closeDeleteAccountModal();
      }
    });
  });

  window.AccountController = {
    startListening,
    getAll:        () => allUsers,
    getRequesters: () => allRequesters
  };
})();
