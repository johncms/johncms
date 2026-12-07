// The public drawer is progressive enhancement: without this module the sidebar stays in flow.
import { required } from './dom';

const sidebar = document.getElementById('site-sidebar');
const main = document.querySelector('.site-main');
const opener = document.querySelector('[data-site-nav-open]');

if (sidebar && main instanceof HTMLElement && opener instanceof HTMLElement) {
  setUpDrawer(sidebar, main, opener);
}

function setUpDrawer(sidebar: HTMLElement, main: HTMLElement, opener: HTMLElement): void {
  const closeButton = required(sidebar, '[data-site-nav-close]', HTMLElement);
  const mobile = window.matchMedia('(max-width: 991.98px)');
  let returnFocus: HTMLElement = opener;

  function isOpen() {
    return document.body.classList.contains('site-nav-open');
  }

  function close(restoreFocus = true) {
    document.body.classList.remove('site-nav-open');
    main.inert = false;
    sidebar.inert = mobile.matches;
    sidebar.removeAttribute('role');
    sidebar.removeAttribute('aria-modal');
    opener.setAttribute('aria-expanded', 'false');
    if (restoreFocus) returnFocus.focus({preventScroll: true});
  }

  opener.addEventListener('click', event => {
    if (!mobile.matches) return;
    event.preventDefault();
    returnFocus = document.activeElement instanceof HTMLElement ? document.activeElement : opener;
    document.querySelectorAll('details[data-site-popover][open]').forEach(details => { details.open = false; });
    document.body.classList.add('site-nav-motion', 'site-nav-open');
    sidebar.inert = false;
    main.inert = true;
    sidebar.setAttribute('role', 'dialog');
    sidebar.setAttribute('aria-modal', 'true');
    opener.setAttribute('aria-expanded', 'true');
    closeButton.focus({preventScroll: true});
  });

  document.querySelectorAll('[data-site-nav-close]').forEach(button => {
    button.addEventListener('click', () => close());
  });

  document.addEventListener('keydown', event => {
    if (!isOpen()) return;
    if (event.key === 'Escape') {
      event.preventDefault();
      close();
    } else if (event.key === 'Tab') {
      const focusable = [...sidebar.querySelectorAll<HTMLElement>('a[href], button, summary, input, select, textarea, [tabindex="0"]')]
        .filter(element => !('disabled' in element && element.disabled) && element.getClientRects().length > 0);
      const first = focusable[0];
      const last = focusable.at(-1);
      if (!first || !last) return;
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus({preventScroll: true});
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus({preventScroll: true});
      }
    }
  });

  mobile.addEventListener('change', () => {
    const focused = document.activeElement;
    const wasInSidebar = focused !== null && sidebar.contains(focused);
    document.body.classList.remove('site-nav-motion');
    close(false);
    if (wasInSidebar && (mobile.matches || focused.getClientRects().length === 0)) {
      (mobile.matches ? opener : sidebar.querySelector('a[href]'))?.focus();
    }
  });
  // A page restored from the back-forward cache comes back as it was left, with the drawer open.
  window.addEventListener('pageshow', event => {
    if (!event.persisted) return;
    document.body.classList.remove('site-nav-motion');
    close(false);
  });
  document.body.classList.add('site-nav-ready');
  close(false);
  document.documentElement.classList.remove('site-nav-pending');
}

// Match the most specific section URL without changing module menu contracts.
const current = new URL(window.location.href);
const candidates = [...document.querySelectorAll('[data-site-menu] a[href]')].filter(link => {
  const url = new URL(link.href);
  const path = url.pathname.replace(/\/+$/, '');
  return url.origin === current.origin && (current.pathname.replace(/\/+$/, '') === path || (path !== '' && current.pathname.startsWith(path + '/')))
    && [...url.searchParams].every(([name, value]) => current.searchParams.get(name) === value);
});
const longest = Math.max(0, ...candidates.map(link => new URL(link.href).pathname.replace(/\/+$/, '').length));
candidates.forEach(link => {
  const path = new URL(link.href).pathname.replace(/\/+$/, '');
  if (path.length === longest) link.setAttribute('aria-current', 'location');
});
