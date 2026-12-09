/* ============================================================
   Central Logger — San Isidro College Reservation System
   Core Layer (js/core/logger.js)
   Outputs diagnostic logs on localhost only; silenced on live
   production domains to avoid exposing internal module names.
   ============================================================ */

(function () {
  'use strict';

  const isLocalDev = (function () {
    try {
      if (typeof window === 'undefined' || !window.location) return false;
      const host = String(window.location.hostname || '').toLowerCase();
      return host === 'localhost' || host === '127.0.0.1' || window.location.protocol === 'file:';
    } catch (_) {
      return false;
    }
  })();

  function formatPrefix(layer) {
    return `[${layer || 'App'}]`;
  }

  const Logger = {
    info(layer, message, ...extra) {
      if (!isLocalDev) return;
      console.log(formatPrefix(layer), message, ...extra);
    },
    warn(layer, message, ...extra) {
      if (!isLocalDev) return;
      console.warn(formatPrefix(layer), message, ...extra);
    },
    error(layer, message, ...extra) {
      if (!isLocalDev) return;
      console.error(formatPrefix(layer), message, ...extra);
    },
    create(layer) {
      return {
        info: (message, ...extra) => Logger.info(layer, message, ...extra),
        warn: (message, ...extra) => Logger.warn(layer, message, ...extra),
        error: (message, ...extra) => Logger.error(layer, message, ...extra)
      };
    }
  };

  window.Logger = Logger;
})();
