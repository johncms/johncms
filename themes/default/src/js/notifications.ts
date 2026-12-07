/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

import { Offcanvas } from 'bootstrap';
import { required } from './dom';

/**
 * The notifications in a panel at the side of the page, the way the admin panel shows them.
 *
 *     <a href="/notifications/" data-site-notifications-open aria-controls="site-notifications">
 *
 * The bell and the item of the account menu open the panel and load /notifications into it with
 * X-Requested-With: the controller answers with the contents of the panel alone. The pages of the
 * list and the clearing of it, asked in the dialog of the site first, stay in the panel too. The
 * events the panel shows are marked read as it loads them, so the number on the bell follows what
 * is still unread.
 *
 * The bell rings once when the number has grown since the last page the browser saw, not on every
 * page while something stays unread.
 *
 * Without the script the links lead to the page of the notifications, which holds the same list;
 * a request that fails falls back to that page as well.
 */
const panel = document.querySelector('[data-site-notifications-panel]');

if (panel) {
  setUpPanel(panel);
}

function setUpPanel(panel: HTMLElement): void {
  const loading = required(document, 'template[data-site-notifications-loading]', HTMLTemplateElement);
  const offcanvas = Offcanvas.getOrCreateInstance(panel);
  let pending: AbortController | null = null;

  const isList = (url: string) => ['/notifications', '/notifications/'].includes(new URL(url, location.href).pathname);
  const seenKey = 'siteNotificationsSeen';

  // Storage may be unavailable (private mode, blocked site data): the bell then simply never rings.
  function rememberUnread(count: number): boolean {
    let seen: string | null;
    try {
      seen = window.localStorage.getItem(seenKey);
      window.localStorage.setItem(seenKey, String(count));
    } catch {
      return false;
    }

    return count > Number(seen ?? 0);
  }

  function ring(bell: HTMLElement): void {
    const icon = bell.querySelector('.site-topbar__bell-icon');
    if (!icon) {
      return;
    }

    bell.classList.add('site-topbar__bell--ring');
    icon.addEventListener('animationend', () => bell.classList.remove('site-topbar__bell--ring'), {once: true});
  }

  function updateCounters(): void {
    const state = panel.querySelector('[data-site-notifications-unread]');
    if (!state) {
      return;
    }

    const count = Number(state.dataset.siteNotificationsUnread);
    const shown = count.toLocaleString(document.documentElement.lang || undefined);
    const short = count > 9 ? (9).toLocaleString(document.documentElement.lang || undefined) + '+' : shown;
    document.querySelectorAll('[data-site-notifications]').forEach(bell => {
      bell.classList.toggle('site-topbar__bell--unread', count > 0);
      bell.dataset.siteNotificationsCount = String(count);
      bell.setAttribute('aria-label', bell.dataset.notificationsLabel + (count > 0 ? ': ' + shown : ''));
      const label = bell.querySelector('[data-site-notifications-count-label]');
      if (label) {
        label.textContent = short;
        label.hidden = count === 0;
      }
    });
    rememberUnread(count);
    document.querySelectorAll('[data-site-notifications-badge]').forEach(badge => {
      badge.textContent = shown;
      badge.hidden = count === 0;
    });
  }

  async function load(url: string, options: RequestInit = {}): Promise<boolean> {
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
      if (error instanceof DOMException && error.name === 'AbortError') {
        return false;
      }
      throw error;
    } finally {
      if (pending === request) {
        pending = null;
      }
    }
  }

  async function open(url: string, trigger: HTMLElement): Promise<void> {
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
    const link = (event.target as Element).closest('a');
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

  // The dialog of the site asks first (src/js/confirm.ts) and holds the form back until the answer
  // is yes; the form that gets through is sent here and the panel shows the list after it.
  document.addEventListener('submit', async event => {
    const form = (event.target as Element).closest('form[data-site-notifications-clear]');
    if (!form || event.defaultPrevented || !panel.contains(form)) {
      return;
    }

    event.preventDefault();
    const buttons = form.querySelectorAll('button');
    const error = required(form, '[data-site-notifications-error]', HTMLElement);
    buttons.forEach(button => { button.disabled = true; });
    form.setAttribute('aria-busy', 'true');
    error.hidden = true;

    try {
      if (await load(new URL(form.getAttribute('action') ?? '', location.href).href, {method: 'POST', body: new FormData(form)})) {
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

  const bell = document.querySelector('[data-site-notifications]');
  if (bell && rememberUnread(Number(bell.dataset.siteNotificationsCount))) {
    ring(bell);
  }
}
