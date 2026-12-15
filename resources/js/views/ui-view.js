/* ============================================================
   UI View Helpers — San Isidro College Reservation System
   View Layer (js/views/ui-view.js)
   Handles shared toast alerts, modal open/close, and receipt
   image viewer window. Never touches backend APIs directly.
   ============================================================ */

(function () {
  'use strict';

  const TOAST_ICONS = {
    success: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>',
    error: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>',
    warning: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
    info: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>'
  };

  function showToast(type, title, message, onClick) {
    const toastContainer = document.getElementById('toastContainer');
    if (!toastContainer) return;

    const normalizedType = TOAST_ICONS[type] ? type : 'info';
    const toast = document.createElement('div');
    toast.className = `toast ${normalizedType}${typeof onClick === 'function' ? ' clickable' : ''}`;
    toast.setAttribute('role', normalizedType === 'error' ? 'alert' : 'status');

    toast.innerHTML = `
      <span class="toast-icon" aria-hidden="true">${TOAST_ICONS[normalizedType]}</span>
      <div class="toast-body">
        <h4>${Utils.escapeHtml(title)}</h4>
        <p>${Utils.escapeHtml(message)}</p>
      </div>
      <button type="button" class="toast-close" aria-label="Dismiss notification" onclick="event.stopPropagation(); this.parentElement.remove()">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
    `;

    if (typeof onClick === 'function') {
      toast.addEventListener('click', () => {
        onClick();
        toast.remove();
      });
    }

    toastContainer.appendChild(toast);

    setTimeout(() => {
      if (toast.parentElement) {
        toast.style.animation = 'fadeIn 0.3s ease reverse';
        setTimeout(() => toast.remove(), 300);
      }
    }, 5000);
  }

  function openReceiptImage(url) {
    const safeUrl = Utils.sanitizeUrl(url);
    if (!safeUrl) return;
    if (safeUrl.startsWith('data:image/')) {
      const win = window.open('', '_blank');
      if (win) {
        win.document.write('<!DOCTYPE html><html><head><title>Receipt</title></head><body style="margin:0;display:flex;justify-content:center;align-items:center;background:#000;height:100vh;"></body></html>');
        win.document.close();
        const img = win.document.createElement('img');
        img.src = safeUrl;
        img.alt = 'Payment Receipt';
        img.style.cssText = 'max-width:100%;max-height:100%;object-fit:contain;';
        win.document.body.appendChild(img);
      } else {
        alert('Pop-up blocked. Please allow pop-ups for this site.');
      }
    } else {
      window.open(safeUrl, '_blank', 'noopener');
    }
  }

  // Prompts the currently signed-in True Admin to re-enter their password
  // before executing a destructive operation. Resolves true if verified, false if cancelled.
  function requirePassword(actionLabel = 'perform this sensitive action') {
    return new Promise((resolve) => {
      const modal       = document.getElementById('passwordReauthModal');
      const form        = document.getElementById('passwordReauthForm');
      const descEl      = document.getElementById('passwordReauthActionLabel');
      const inputEl     = document.getElementById('passwordReauthInput');
      const errEl       = document.getElementById('passwordReauthError');
      const cancelBtn   = document.getElementById('passwordReauthCancelBtn');
      const submitBtn   = document.getElementById('passwordReauthSubmitBtn');

      if (!modal || !form || !inputEl || !window.AuthModel || typeof AuthModel.reauthenticate !== 'function') {
        resolve(false);
        return;
      }

      if (descEl) descEl.textContent = actionLabel;
      inputEl.value = '';
      if (window.Utils && typeof Utils.resetPasswordToggles === 'function') {
        Utils.resetPasswordToggles(modal);
      }
      if (errEl) {
        errEl.textContent = '';
        errEl.style.display = 'none';
      }
      modal.classList.add('visible');
      setTimeout(() => inputEl.focus(), 50);

      let settled = false;
      const cleanup = (result) => {
        if (settled) return;
        settled = true;
        modal.classList.remove('visible');
        inputEl.value = '';
        if (window.Utils && typeof Utils.resetPasswordToggles === 'function') {
          Utils.resetPasswordToggles(modal);
        }
        form.removeEventListener('submit', onSubmit);
        if (cancelBtn) cancelBtn.removeEventListener('click', onCancel);
        modal.removeEventListener('click', onOverlayClick);
        resolve(result);
      };

      const onCancel = () => cleanup(false);
      const onOverlayClick = (e) => {
        if (e.target === modal) cleanup(false);
      };

      const onSubmit = async (e) => {
        e.preventDefault();
        const pwd = inputEl.value;
        if (!pwd) {
          if (errEl) {
            errEl.textContent = 'Please enter your current password.';
            errEl.style.display = 'block';
          }
          inputEl.focus();
          return;
        }

        if (submitBtn) {
          submitBtn.innerHTML = '<span class="spinner"></span> Verifying...';
          submitBtn.classList.add('loading');
          submitBtn.disabled = true;
        }
        if (errEl) errEl.style.display = 'none';

        try {
          await AuthModel.reauthenticate(pwd);
          cleanup(true);
        } catch (err) {
          if (errEl) {
            errEl.textContent =
              err && err.code === 'auth/too-many-requests'
                ? 'Too many failed attempts. Please wait before trying again.'
                : 'Incorrect password. Please try again.';
            errEl.style.display = 'block';
          }
          inputEl.select();
        } finally {
          if (submitBtn) {
            submitBtn.innerHTML = 'Verify & Continue';
            submitBtn.classList.remove('loading');
            submitBtn.disabled = false;
          }
        }
      };

      form.addEventListener('submit', onSubmit);
      if (cancelBtn) cancelBtn.addEventListener('click', onCancel);
      modal.addEventListener('click', onOverlayClick);
    });
  }

  // Prompts the currently signed-in True Admin for their current password without
  // pre-verifying via /api/auth/reauthenticate, returning the raw password string
  // (or null if cancelled) so callers can send it directly to server endpoints.
  function promptPassword(actionLabel = 'perform this sensitive action') {
    return new Promise((resolve) => {
      const modal     = document.getElementById('passwordReauthModal');
      const form      = document.getElementById('passwordReauthForm');
      const descEl    = document.getElementById('passwordReauthActionLabel');
      const inputEl   = document.getElementById('passwordReauthInput');
      const errEl     = document.getElementById('passwordReauthError');
      const cancelBtn = document.getElementById('passwordReauthCancelBtn');
      const submitBtn = document.getElementById('passwordReauthSubmitBtn');

      if (!modal || !form || !inputEl) {
        resolve(null);
        return;
      }

      if (descEl) descEl.textContent = actionLabel;
      inputEl.value = '';
      if (window.Utils && typeof Utils.resetPasswordToggles === 'function') {
        Utils.resetPasswordToggles(modal);
      }
      if (errEl) {
        errEl.textContent = '';
        errEl.style.display = 'none';
      }
      if (submitBtn) {
        submitBtn.innerHTML = 'Verify &amp; Continue';
        submitBtn.classList.remove('loading');
        submitBtn.disabled = false;
      }
      modal.classList.add('visible');
      setTimeout(() => inputEl.focus(), 50);

      let settled = false;
      const cleanup = (result) => {
        if (settled) return;
        settled = true;
        modal.classList.remove('visible');
        inputEl.value = '';
        if (window.Utils && typeof Utils.resetPasswordToggles === 'function') {
          Utils.resetPasswordToggles(modal);
        }
        form.removeEventListener('submit', onSubmit);
        if (cancelBtn) cancelBtn.removeEventListener('click', onCancel);
        modal.removeEventListener('click', onOverlayClick);
        document.removeEventListener('keydown', onKeyDown);
        resolve(result);
      };

      const onCancel = () => cleanup(null);
      const onOverlayClick = (e) => {
        if (e.target === modal) cleanup(null);
      };
      const onKeyDown = (e) => {
        if (e.key === 'Escape' && modal.classList.contains('visible')) {
          cleanup(null);
        }
      };

      const onSubmit = (e) => {
        e.preventDefault();
        const pwd = inputEl.value;
        if (!pwd) {
          if (errEl) {
            errEl.textContent = 'Please enter your current password.';
            errEl.style.display = 'block';
          }
          inputEl.focus();
          return;
        }
        cleanup(pwd);
      };

      form.addEventListener('submit', onSubmit);
      if (cancelBtn) cancelBtn.addEventListener('click', onCancel);
      modal.addEventListener('click', onOverlayClick);
      document.addEventListener('keydown', onKeyDown);
    });
  }

  window.showAdminToast = showToast;
  window.openReceiptImage = openReceiptImage;

  window.UiView = {
    showToast,
    openReceiptImage,
    requirePassword,
    promptPassword
  };
})();

