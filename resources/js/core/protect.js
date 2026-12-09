/* ============================================================
   Client Deterrent Guard — San Isidro College Reservation System
   Core Layer (js/core/protect.js)
   Disables casual right-click (outside form inputs) and DevTools
   keyboard shortcuts on live production domains while remaining
   fully unlocked on localhost / 127.0.0.1 for development.
   ============================================================ */

(function () {
  'use strict';

  if (window.__sicProtectInit) return;
  window.__sicProtectInit = true;

  const host = (typeof window !== 'undefined' && window.location && window.location.hostname)
    ? String(window.location.hostname).toLowerCase()
    : '';
  const isLocal = !host || host === 'localhost' || host === '127.0.0.1' || window.location.protocol === 'file:';
  if (isLocal) return;

  function isEditableElement(target) {
    if (!target || !target.tagName) return false;
    const tag = target.tagName.toUpperCase();
    return tag === 'INPUT' || tag === 'TEXTAREA' || target.isContentEditable === true;
  }

  document.addEventListener('contextmenu', (e) => {
    if (isEditableElement(e.target)) return;
    e.preventDefault();
  });

  document.addEventListener('keydown', (e) => {
    const key = String(e.key || '').toUpperCase();
    const ctrlOrMeta = Boolean(e.ctrlKey || e.metaKey);

    // F12
    if (key === 'F12' || e.keyCode === 123) {
      e.preventDefault();
      return;
    }
    // Ctrl+Shift+I / J / C  or  Cmd+Option+I / J / C
    if (ctrlOrMeta && (e.shiftKey || e.altKey) && (key === 'I' || key === 'J' || key === 'C')) {
      e.preventDefault();
      return;
    }
    // Ctrl+U / Cmd+U (View Page Source)
    if (ctrlOrMeta && !e.shiftKey && !e.altKey && key === 'U') {
      e.preventDefault();
      return;
    }
  });
})();
