/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

import { Offcanvas } from 'bootstrap';

/**
 * The notifications in a panel at the side of the page, the way the admin panel shows them.
 *
 *     <a href="/notifications/" data-site-notifications-open aria-controls="site-notifications">
 *
 * The bell and the item of the account menu open the panel and load /notifications into it with
 * X-Requested-With: the controller answers with the contents of the panel alone. The pages of the
 * list and the clearing of it, asked in the dialog of the site first, stay in the panel too. The
 * events the panel shows are marked read as it loads them, so the dot on the bell follows what is
 * still unread.
 *
 * Without the script the links lead to the page of the notifications, which holds the same list;
 * a request that fails falls back to that page as well.
 */
const panel = document.querySelector('[data-site-notifications-panel]');

if (panel) {
  const loading = document.querySelector('template[data-site-notifications-loading]');
  const offcanvas = Offcanvas.getOrCreateInstance(panel);
  let pending = null;

  const isList = url => ['/notifications', '/notifications/'].includes(new URL(url, location.href).pathname);

  function updateCounters() {
    const state = panel.querySelector('[data-site-notifications-unread]');
    if (!state) {
      return;
    }

    const count = Number(state.dataset.siteNotificationsUnread);
    const shown = count.toLocaleString(document.documentElement.lang || undefined);
    document.querySelectorAll('[data-site-notifications]').forEach(bell => {
      bell.classList.toggle('site-control--dot', count > 0);
      bell.setAttribute('aria-label', bell.dataset.notificationsLabel + (count > 0 ? ': ' + shown : ''));
    });
    document.querySelectorAll('[data-site-notifications-badge]').forEach(badge => {
      badge.textContent = shown;
      badge.hidden = count === 0;
    });
  }

  async function load(url, options = {}) {
    pending?.abort();
    const request = new AbortController();
    pending = request;

    try {
      const response = await fetch(url, {
        ...options,
        headers: {'X-Requested-With': 'XMLHttpRequest'},
        credentials: 'same-origin',
        cache: 'no-store',
        signal: request.signal,
      });

      if (!response.ok || !isList(response.url)) {
        throw new Error('The notifications answered ' + response.status);
      }

      const html = await response.text();
      if (!new DOMParser().parseFromString(html, 'text/html').querySelector('[data-site-notifications-unread]')) {
        throw new Error('The notifications panel is missing.');
      }

      panel.innerHTML = html;
      updateCounters();

      return true;
    } catch (error) {
      if (error.name === 'AbortError') {
        return false;
      }
      throw error;
    } finally {
      if (pending === request) {
        pending = null;
      }
    }
  }

  async function open(url, trigger) {
    trigger.closest('details[open]')?.removeAttribute('open');
    panel.replaceChildren(loading.content.cloneNode(true));
    offcanvas.show(trigger);

    try {
      await load(url);
    } catch {
      window.location.assign(url);
    }
  }

  document.addEventListener('click', event => {
    const link = event.target.closest('a');
    if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target) {
      return;
    }

    if (link.hasAttribute('data-site-notifications-open')) {
      event.preventDefault();
      open(link.href, link);
    } else if (panel.contains(link) && isList(link.href)) {
      // A page of the list, from the navigation under it.
      event.preventDefault();
      panel.querySelector('.offcanvas-body')?.setAttribute('aria-busy', 'true');
      load(link.href).catch(() => window.location.assign(link.href));
    }
  });

  // The dialog of the site asks first (src/js/confirm.js) and holds the form back until the answer
  // is yes; the form that gets through is sent here and the panel shows the list after it.
  document.addEventListener('submit', async event => {
    const form = event.target.closest('[data-site-notifications-clear]');
    if (!form || event.defaultPrevented || !panel.contains(form)) {
      return;
    }

    event.preventDefault();
    const buttons = form.querySelectorAll('button');
    const error = form.querySelector('[data-site-notifications-error]');
    buttons.forEach(button => { button.disabled = true; });
    form.setAttribute('aria-busy', 'true');
    error.hidden = true;

    try {
      if (await load(new URL(form.getAttribute('action'), location.href).href, {method: 'POST', body: new FormData(form)})) {
        panel.querySelector('.offcanvas-title')?.setAttribute('tabindex', '-1');
        panel.querySelector('.offcanvas-title')?.focus();
      }
    } catch {
      error.hidden = false;
      buttons.forEach(button => { button.disabled = false; });
      form.removeAttribute('aria-busy');
    }
  });

  panel.addEventListener('hidden.bs.offcanvas', () => {
    pending?.abort();
    pending = null;
    panel.replaceChildren();
  });
}
