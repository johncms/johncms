/*
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

type Theme = 'light' | 'dark' | 'auto';

const THEMES: readonly string[] = ['light', 'dark', 'auto'];

function initThemeToggle(): void {
  const found = document.querySelector<HTMLElement>('[data-theme-toggle]');

  if (!found) {
    return;
  }

  // Named again, so that the functions below see it found.
  const toggle: HTMLElement = found;

  const body = document.body;
  const iconUse = toggle.querySelector('use');
  const prefersDark = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

  function isDark(theme: Theme): boolean {
    if (theme === 'dark') {
      return true;
    }

    return theme === 'auto' && Boolean(prefersDark?.matches);
  }

  function normalizeTheme(theme: string): Theme {
    return THEMES.includes(theme) ? theme as Theme : 'auto';
  }

  function getCurrentTheme(): Theme {
    if (body.classList.contains('dark')) {
      return 'dark';
    }

    if (body.classList.contains('light')) {
      return 'light';
    }

    return 'auto';
  }

  function updateToggleState(theme: Theme): void {
    const darkMode = isDark(theme);
    const title = (darkMode ? toggle.dataset.titleLight : toggle.dataset.titleDark) ?? '';
    const icon = darkMode ? 'sun' : 'moon';
    const iconHref = toggle.dataset.iconSprite + '#' + icon;

    toggle.setAttribute('title', title);
    toggle.setAttribute('aria-label', title);

    if (iconUse) {
      iconUse.setAttribute('xlink:href', iconHref);
      iconUse.setAttribute('href', iconHref);
    }
  }

  function applyTheme(theme: string): void {
    const normalizedTheme = normalizeTheme(theme);
    body.classList.remove('light', 'dark', 'auto');
    body.classList.add(normalizedTheme);
    updateToggleState(normalizedTheme);
  }

  function persistTheme(theme: Theme): void {
    document.cookie = 'siteTheme=' + encodeURIComponent(theme) + '; path=/; max-age=31536000; SameSite=Lax';
  }

  applyTheme(toggle.dataset.currentTheme || getCurrentTheme());

  toggle.addEventListener('click', function () {
    const currentTheme = getCurrentTheme();
    const nextTheme = isDark(currentTheme) ? 'light' : 'dark';
    applyTheme(nextTheme);
    persistTheme(nextTheme);
  });

  if (prefersDark && typeof prefersDark.addEventListener === 'function') {
    prefersDark.addEventListener('change', function () {
      if (getCurrentTheme() === 'auto') {
        updateToggleState('auto');
      }
    });
  }
}

$(function () {
  initThemeToggle();
});

$(document).ready(function () {
  flatpickr(".flatpickr", {
    dateFormat: 'd.m.Y',
  });
  flatpickr(".flatpickr_time", {
    dateFormat: 'd.m.Y H:i',
    enableTime: true,
  });
})
