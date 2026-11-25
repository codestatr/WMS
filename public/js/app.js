/**
 * East Africa WMS — Core JavaScript
 *
 * Vanilla JS only. No build step required for this file (it ships as-is).
 * Alpine.js can be added per-page for richer interactions.
 *
 * Modules:
 *  - Theme (dark/light)
 *  - Locale switcher dropdown
 *  - Sidebar mobile toggle
 *  - Toast notifications
 *  - CSRF injection into fetch/XHR
 *  - Confirm dialogs
 *  - Form helpers
 */

(function () {
  'use strict';

  /* ── WMS namespace ──────────────────────────────────────────────────────── */
  window.WMS = window.WMS || {};

  // Give every password field a keyboard-accessible show/hide control.
  document.querySelectorAll('input[type="password"]').forEach(input => {
    if (input.dataset.visibilityToggle === 'ready') return;
    input.dataset.visibilityToggle = 'ready';

    const wrapper = document.createElement('div');
    wrapper.style.position = 'relative';
    wrapper.style.width = '100%';
    input.parentNode.insertBefore(wrapper, input);
    wrapper.appendChild(input);
    input.style.paddingInlineEnd = '4.5rem';

    const toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.textContent = 'Show';
    toggle.setAttribute('aria-label', 'Show password');
    toggle.setAttribute('aria-controls', input.id || input.name);
    toggle.setAttribute('aria-pressed', 'false');
    toggle.style.position = 'absolute';
    toggle.style.insetInlineEnd = '0.5rem';
    toggle.style.top = '50%';
    toggle.style.transform = 'translateY(-50%)';
    toggle.style.padding = '0.375rem 0.5rem';
    toggle.style.borderRadius = '0.375rem';
    toggle.style.fontSize = '0.75rem';
    toggle.style.fontWeight = '600';
    toggle.style.color = 'var(--color-link, #075985)';
    toggle.style.cursor = 'pointer';
    toggle.addEventListener('click', () => {
      const reveal = input.type === 'password';
      input.type = reveal ? 'text' : 'password';
      toggle.textContent = reveal ? 'Hide' : 'Show';
      toggle.setAttribute('aria-label', `${reveal ? 'Hide' : 'Show'} password`);
      toggle.setAttribute('aria-pressed', reveal ? 'true' : 'false');
      input.focus({ preventScroll: true });
    });
    wrapper.appendChild(toggle);
  });

  /* ── I18N helper (reads from locale JSON bundle) ──────────────────────── */
  const i18nBundle = {};
  (function loadI18n() {
    const el = document.getElementById('i18n-bundle');
    if (el) {
      try {
        Object.assign(i18nBundle, JSON.parse(el.textContent || '{}'));
      } catch (e) {}
    }
  })();

  window.WMS.t = function (key, params = {}) {
    let str = i18nBundle[key] || key;
    for (const [k, v] of Object.entries(params)) {
      str = str.replace(new RegExp(':' + k + '|%' + k + '%|\\{' + k + '\\}', 'g'), v);
    }
    return str;
  };

  /* ── Theme ──────────────────────────────────────────────────────────────── */
  const Theme = {
    KEY: 'wms_theme',
    init() {
      const saved = document.documentElement.getAttribute('data-theme');
      const theme = saved === 'dark' || saved === 'light' ? saved : 'light';
      this.apply(theme);
    },
    apply(theme) {
      document.documentElement.setAttribute('data-theme', theme);
      localStorage.setItem(this.KEY, theme);
      const icon = document.getElementById('theme-icon');
      if (icon) icon.innerHTML = theme === 'dark'
        ? '<svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.9 4.9l1.4 1.4m11.4 11.4 1.4 1.4M2 12h2m16 0h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>'
        : '<svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.5 15.5A8.5 8.5 0 0 1 8.5 3.5 8.5 8.5 0 1 0 20.5 15.5Z"/></svg>';
    },
    toggle() {
      const current = document.documentElement.getAttribute('data-theme') || 'light';
      const next = current === 'dark' ? 'light' : 'dark';
      this.apply(next);
      const endpoint = document.getElementById('theme-toggle')?.dataset.themeEndpoint;
      if (endpoint) {
        fetch(endpoint, {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
            'X-CSRF-Token': window.WMS?.csrfToken || '',
            'Accept': 'application/json',
          },
          body: new URLSearchParams({ theme: next }),
        }).then(response => {
          if (!response.ok) throw new Error('Theme preference was not saved');
        }).catch(() => this.apply(current));
      }
    },
  };
  Theme.init();

  document.getElementById('theme-toggle')?.addEventListener('click', () => Theme.toggle());

  /* ── Sidebar mobile toggle ──────────────────────────────────────────────── */
  const sidebarToggle  = document.getElementById('sidebar-toggle');
  const sidebar        = document.getElementById('sidebar');
  const sidebarBackdrop = document.getElementById('sidebar-backdrop');

  // Keep the sidebar at the same position across full-page navigation.
  const sidebarScrollArea = sidebar?.querySelector('nav');
  const sidebarScrollKey = 'wms_sidebar_scroll';
  if (sidebarScrollArea) {
    const saveSidebarScroll = () => {
      try { sessionStorage.setItem(sidebarScrollKey, String(sidebarScrollArea.scrollTop)); } catch (_) {}
    };
    try {
      const savedScroll = Number(sessionStorage.getItem(sidebarScrollKey));
      if (Number.isFinite(savedScroll) && savedScroll > 0) {
        sidebarScrollArea.scrollTop = savedScroll;
      }
    } catch (_) {}
    sidebarScrollArea.addEventListener('scroll', saveSidebarScroll, { passive: true });
    window.addEventListener('pagehide', saveSidebarScroll);
  }

  // Move the active highlight immediately on normal sidebar navigation. The
  // next page still renders its server-side active item as the source of truth.
  document.querySelectorAll('#sidebar .sidebar-nav-item').forEach(link => {
    link.addEventListener('click', event => {
      if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      if (link.target && link.target !== '_self' || link.hasAttribute('download')) return;

      let destination;
      try {
        destination = new URL(link.href, window.location.href);
      } catch (_) {
        return;
      }
      if (destination.origin !== window.location.origin) return;

      document.querySelectorAll('#sidebar .sidebar-nav-item.active').forEach(item => {
        item.classList.remove('active');
        item.setAttribute('aria-current', 'false');
      });
      link.classList.add('active');
      link.setAttribute('aria-current', 'page');
    });
  });

  const employeeImportForm = document.getElementById('employee-csv-import');
  if (employeeImportForm) {
    const progress = document.getElementById('employee-csv-import-progress');
    const submit = document.getElementById('employee-csv-import-submit');
    employeeImportForm.addEventListener('submit', async event => {
      event.preventDefault();
      if (!progress || !submit) return;
      progress.classList.remove('hidden');
      progress.textContent = 'Uploading CSV…';
      submit.disabled = true;
      const csrfToken = employeeImportForm.querySelector('[name="_token"]')?.value || '';
      try {
        const startResponse = await fetch(employeeImportForm.action, {
          method: 'POST', body: new FormData(employeeImportForm),
          headers: { 'Accept': 'application/json', 'X-Csrf-Token': csrfToken }
        });
        const start = await startResponse.json();
        if (!startResponse.ok || !start.job_id) throw new Error(start.error || 'Could not start the import.');

        let result;
        do {
          const batchResponse = await fetch(`${window.WMS?.baseUrl || ''}/hr/employees/import/${start.job_id}/process`, {
            method: 'POST', headers: { 'Accept': 'application/json', 'X-Csrf-Token': csrfToken }
          });
          result = await batchResponse.json();
          if (!batchResponse.ok) throw new Error(result.error || 'Could not continue the import.');
          progress.textContent = `Importing ${result.processed_rows} of ${result.total_rows} rows… ${result.imported_rows} imported, ${result.skipped_rows} skipped.`;
        } while (result.status !== 'completed');

        progress.textContent = `Import complete: ${result.imported_rows} imported, ${result.skipped_rows} skipped.`;
        if (result.errors?.length) {
          const list = document.createElement('ul');
          list.className = 'mt-2 list-disc pl-5 text-sm text-red-700';
          result.errors.slice(0, 5).forEach(error => {
            const item = document.createElement('li');
            item.textContent = `Row ${error.row}: ${error.message}`;
            list.appendChild(item);
          });
          progress.appendChild(list);
        }
        window.setTimeout(() => window.location.reload(), 1800);
      } catch (error) {
        progress.textContent = error.message || 'Import failed. Please try again.';
        submit.disabled = false;
      }
    });
  }

  if (sidebarToggle && sidebar) {
    sidebarToggle.addEventListener('click', () => {
      const isOpen = !sidebar.classList.contains('hidden') && sidebar.classList.contains('flex');
      if (isOpen) {
        sidebar.classList.add('hidden');
        sidebar.classList.remove('flex');
        sidebarBackdrop?.classList.add('hidden');
        sidebarToggle.setAttribute('aria-expanded', 'false');
      } else {
        sidebar.classList.remove('hidden');
        sidebar.classList.add('flex');
        sidebarBackdrop?.classList.remove('hidden');
        sidebarToggle.setAttribute('aria-expanded', 'true');
        sidebar.querySelector('a')?.focus();
      }
    });
    sidebarBackdrop?.addEventListener('click', () => {
      sidebar.classList.add('hidden');
      sidebar.classList.remove('flex');
      sidebarBackdrop.classList.add('hidden');
      sidebarToggle.setAttribute('aria-expanded', 'false');
    });
  }

  /* ── Portal mobile menu ─────────────────────────────────────────────────── */
  const portalMenuToggle = document.getElementById('portal-menu-toggle');
  const portalMobileMenu = document.getElementById('portal-mobile-menu');
  if (portalMenuToggle && portalMobileMenu) {
    portalMenuToggle.addEventListener('click', () => {
      const isOpen = !portalMobileMenu.classList.contains('hidden');
      portalMobileMenu.classList.toggle('hidden', isOpen);
      portalMenuToggle.setAttribute('aria-expanded', String(!isOpen));
    });
  }

  /* ── Generic dropdown toggle (locale switcher, etc.) ────────────────────── */
  function initDropdown(btnId, listId) {
    const btn  = document.getElementById(btnId);
    const list = document.getElementById(listId);
    if (!btn || !list) return;

    btn.addEventListener('click', (e) => {
      e.stopPropagation();
      const isOpen = !list.classList.contains('hidden');
      list.classList.toggle('hidden', isOpen);
      btn.setAttribute('aria-expanded', String(!isOpen));
      if (!isOpen) list.querySelector('a, [role="option"]')?.focus();
    });

    document.addEventListener('click', () => {
      list.classList.add('hidden');
      btn.setAttribute('aria-expanded', 'false');
    });

    list.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        list.classList.add('hidden');
        btn.setAttribute('aria-expanded', 'false');
        btn.focus();
      }
    });
  }

  initDropdown('locale-switcher-btn', 'locale-switcher-list');
  initDropdown('portal-locale-btn',   'portal-locale-list');

  /* ── Toast notifications ────────────────────────────────────────────────── */
  window.WmsToast = function (type, message, duration = 5000) {
    const container = document.getElementById('toast-container');
    if (!container) return;

    const icons = { success: '✓', warning: '⚠', error: '✕', info: 'ℹ' };
    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    toast.setAttribute('role', 'alert');
    toast.innerHTML = `
      <span aria-hidden="true" style="font-size:1.1rem;flex-shrink:0">${icons[type] || 'ℹ'}</span>
      <p style="flex:1;font-size:.875rem;margin:0">${escHtml(message)}</p>
      <button type="button" onclick="this.parentElement.remove()"
              aria-label="${window.WMS.t('action.close') || 'Close'}"
              style="background:none;border:none;cursor:pointer;color:inherit;opacity:.6;font-size:1rem">✕</button>
    `;
    container.appendChild(toast);

    if (duration > 0) {
      setTimeout(() => toast.remove(), duration);
    }
  };

  function escHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  /* ── CSRF injection for fetch ───────────────────────────────────────────── */
  const _origFetch = window.fetch;
  window.fetch = function (url, options = {}) {
    const method = (options.method || 'GET').toUpperCase();
    if (!['GET', 'HEAD', 'OPTIONS'].includes(method)) {
      options.headers = options.headers || {};
      if (!(options.headers instanceof Headers)) {
        options.headers['X-Csrf-Token'] = window.WMS?.csrfToken || '';
      }
    }
    return _origFetch(url, options);
  };

  /* ── Confirm-delete dialogs ─────────────────────────────────────────────── */
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-confirm]');
    if (!btn) return;
    const msg = btn.dataset.confirm || window.WMS.t('general.confirm_delete') || 'Are you sure?';
    if (!window.confirm(msg)) {
      e.preventDefault();
      e.stopImmediatePropagation();
    }
  });

  /* ── Form: show spinner on submit ───────────────────────────────────────── */
  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (form.dataset.noSpinner) return;
    const btn = form.querySelector('[type="submit"]');
    if (!btn || btn.disabled) return;
    btn.disabled = true;
    const original = btn.innerHTML;
    btn.innerHTML = '…';
    // Re-enable after 10s as safety net
    setTimeout(() => { btn.disabled = false; btn.innerHTML = original; }, 10000);
  });

  /* ── Low-data mode auto-detect ──────────────────────────────────────────── */
  const conn = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
  if (conn?.saveData || conn?.effectiveType === 'slow-2g' || conn?.effectiveType === '2g') {
    document.body.setAttribute('data-low-data', '1');
  }

  /* ── Map / chart lazy-load triggers ────────────────────────────────────── */
  document.querySelectorAll('.map-load-trigger, .chart-load-trigger').forEach((el) => {
    el.addEventListener('click', () => {
      const target = document.getElementById(el.dataset.reveals);
      if (target) {
        target.classList.remove('hidden');
        el.remove();
      }
    });
  });

})();
