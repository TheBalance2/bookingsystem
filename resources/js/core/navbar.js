/* ============================================================
   Shared Navbar Controller — San Isidro College Reservation System
   Core Layer (resources/js/core/navbar.js)
   Guarantees a single mobile hamburger menu listener, scroll
   state handler, and session-aware Login / My Portal button
   across home, booking, and portal pages.
   ============================================================ */

(function () {
  'use strict';

  if (window.__sicNavInit) return;
  window.__sicNavInit = true;

  function syncPortalNavButton(user) {
    const btn = document.getElementById('navPortalBtn');
    if (!btn) return;

    if (user && user.uid) {
      btn.classList.add('is-authenticated');
      const rawFirst = String(user.firstName || '').trim().split(/\s+/)[0] || '';
      const displayFirst = rawFirst.length > 14 ? `${rawFirst.slice(0, 13)}…` : rawFirst;
      btn.textContent = displayFirst ? `My Portal (${displayFirst})` : 'My Portal';
      btn.setAttribute('title', `Signed in as ${String(user.fullName || user.email || 'Requester')}`);
      btn.setAttribute('aria-label', `Open Requester Portal (${String(user.fullName || user.email || 'Signed in')})`);
    } else {
      btn.classList.remove('is-authenticated');
      btn.textContent = 'Login';
      btn.setAttribute('title', 'Sign in to Requester Portal');
      btn.setAttribute('aria-label', 'Sign in to Requester Portal');
    }
  }

  window.syncPortalNavButton = syncPortalNavButton;

  function initNavbar() {
    const navbar    = document.getElementById('navbar');
    const navToggle = document.getElementById('navToggle');
    const navLinks  = document.getElementById('navLinks');

    if (navbar) {
      window.addEventListener('scroll', () => {
        navbar.classList.toggle('scrolled', window.scrollY > 50);
      });
    }

    if (navToggle && navLinks && !navToggle.dataset.bound) {
      navToggle.dataset.bound = '1';
      navToggle.addEventListener('click', (e) => {
        e.stopPropagation();
        const isOpen = navLinks.classList.toggle('open');
        navToggle.setAttribute('aria-expanded', String(isOpen));
      });

      navLinks.querySelectorAll('a').forEach(link => {
        link.addEventListener('click', () => {
          navLinks.classList.remove('open');
          navToggle.setAttribute('aria-expanded', 'false');
        });
      });

      document.addEventListener('click', (e) => {
        if (
          navLinks.classList.contains('open') &&
          !navLinks.contains(e.target) &&
          !navToggle.contains(e.target)
        ) {
          navLinks.classList.remove('open');
          navToggle.setAttribute('aria-expanded', 'false');
        }
      });

      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && navLinks.classList.contains('open')) {
          navLinks.classList.remove('open');
          navToggle.setAttribute('aria-expanded', 'false');
          navToggle.focus();
        }
      });
    }

    window.addEventListener('sic:requester-auth-changed', (ev) => {
      syncPortalNavButton(ev && ev.detail ? ev.detail.user : null);
    });

    window.addEventListener('sic:requester-revoked', () => {
      syncPortalNavButton(null);
    });

    const pageOwnsRequesterSession = Boolean(
      document.getElementById('portalAuthGate') || document.getElementById('requesterAuthGate')
    );

    if (
      !pageOwnsRequesterSession &&
      document.getElementById('navPortalBtn') &&
      window.RequesterAuthModel &&
      typeof RequesterAuthModel.me === 'function'
    ) {
      RequesterAuthModel.me()
        .then(state => syncPortalNavButton(state && state.user ? state.user : null))
        .catch(() => syncPortalNavButton(null));
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initNavbar);
  } else {
    initNavbar();
  }
})();
