// Public preferences use the same server contracts as before: siteTheme and ?setlng=.
// The topbar and the sidebar each carry a picker; only one of them is visible at a width.
import { required } from './dom';

const SCHEMES = ['light', 'dark', 'auto'] as const;
type Scheme = typeof SCHEMES[number];

const isScheme = (value: string | undefined): value is Scheme => SCHEMES.includes(value as Scheme);

const pickers = [...document.querySelectorAll('details[data-site-theme-picker]')];
if (pickers.length) {
  const system = window.matchMedia('(prefers-color-scheme: dark)');
  const initial = pickers[0].dataset.currentTheme;
  let selected: Scheme = isScheme(initial) ? initial : 'auto';

  function update() {
    document.body.classList.remove(...SCHEMES);
    document.body.classList.add(selected);
    const dark = selected === 'dark' || (selected === 'auto' && system.matches);
    pickers.forEach(picker => {
      const use = required(picker, 'summary use', SVGUseElement);
      use.setAttribute('href', picker.dataset.iconSprite + '#' + (dark ? 'moon' : 'sun'));
      picker.querySelectorAll('[data-site-theme]').forEach(button => {
        button.setAttribute('aria-pressed', String(button.dataset.siteTheme === selected));
      });
    });
    const colors: Array<[string, string | null]> = selected === 'auto'
      ? [['#fafaf7', '(prefers-color-scheme: light)'], ['#0e1218', '(prefers-color-scheme: dark)']]
      : [[dark ? '#0e1218' : '#fafaf7', null]];
    const metas = [...document.querySelectorAll('meta[name="theme-color"]')];
    colors.forEach(([color, media], index) => {
      const meta = metas[index] || document.createElement('meta');
      meta.name = 'theme-color';
      meta.content = color;
      if (media) meta.setAttribute('media', media);
      else meta.removeAttribute('media');
      if (!meta.isConnected) document.head.append(meta);
    });
    metas.slice(colors.length).forEach(meta => meta.remove());
  }

  pickers.forEach(picker => picker.addEventListener('click', event => {
    const button = (event.target as Element).closest('[data-site-theme]');
    const scheme = button?.dataset.siteTheme;
    if (!isScheme(scheme)) return;
    selected = scheme;
    document.cookie = 'siteTheme=' + selected + '; path=/; max-age=31536000; SameSite=Lax';
    update();
    picker.open = false;
    picker.querySelector('summary')?.focus();
  }));
  system.addEventListener('change', update);
  update();
}

// Sending the form of the languages replaces the query of its address; here the address keeps it
// (the page of a list, its filters) and its anchor. The address is never written into the page:
// a search engine runs the script and would crawl it.
document.querySelectorAll('form[data-site-language-form]').forEach(form => {
  form.addEventListener('submit', event => {
    const button = event.submitter;
    if (!(button instanceof HTMLButtonElement)) return;
    event.preventDefault();
    const url = new URL(form.getAttribute('action') ?? window.location.href, window.location.href);
    url.searchParams.set('setlng', button.value);
    window.location.assign(url.toString());
  });
});

// Native disclosures also close on Escape and when clicking outside them.
document.addEventListener('click', event => {
  document.querySelectorAll('details[data-site-popover][open]').forEach(details => {
    if (!details.contains((event.target as Node))) details.open = false;
  });

  // A menu of actions closes once one is chosen. On the next turn: the click still submits its
  // form, and whatever the action opens (a confirmation, an inline form) finds the menu gone.
  const chosen = (event.target as Element).closest('[data-site-popover-autoclose][open] .site-popover__item');
  if (chosen) {
    const menu = chosen.closest('details[data-site-popover]');
    setTimeout(() => {
      if (menu) menu.open = false;
    });
  }
});
document.addEventListener('keydown', event => {
  if (event.key !== 'Escape') return;
  document.querySelectorAll('details[data-site-popover][open]').forEach(details => {
    details.open = false;
    details.querySelector('summary')?.focus();
  });
});
