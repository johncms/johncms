/**
 * Show the fields of the language chosen in a language switch (components/ui/language-switch.twig)
 * and hide those of the others: every [data-language-panel] of the same form.
 */
import { required } from './dom';

document.querySelectorAll('[data-language-switch]').forEach(function (switcher) {
  const form = switcher.closest('form') || document;
  const panels = form.querySelectorAll<HTMLElement>('[data-language-panel]');
  const value = switcher.querySelector('input[data-language-value]');
  const label = required(switcher, '[data-language-label]', HTMLElement);
  const checkTemplate = required(switcher, 'template[data-language-check]', HTMLTemplateElement);
  const options = switcher.querySelectorAll<HTMLElement>('[data-language-option]');

  function showLanguage(code: string | undefined): void {
    const option = Array.from(options).find(item => item.dataset.languageCode === code);

    if (!option) {
      return;
    }

    if (value && code) {
      value.value = code;
    }
    label.textContent = option.dataset.languageLabel ?? '';

    panels.forEach(function (panel) {
      panel.hidden = panel.dataset.languagePanel !== code;
    });

    options.forEach(function (item) {
      const active = item === option;
      const check = required(item, '.admin-filter__check', HTMLElement);

      item.classList.toggle('active', active);
      item.setAttribute('aria-pressed', active ? 'true' : 'false');
      check.replaceChildren();

      if (active) {
        check.append(checkTemplate.content.cloneNode(true));
      }
    });
  }

  options.forEach(function (option) {
    option.addEventListener('click', function () {
      showLanguage(option.dataset.languageCode);
    });
  });

  // The list scrolls inside itself: open it at the chosen language, without moving the page.
  switcher.addEventListener('shown.bs.dropdown', function () {
    const menu = switcher.querySelector<HTMLElement>('.dropdown-menu');
    const chosen = menu?.querySelector<HTMLElement>('[data-language-option].active');

    if (menu && chosen) {
      const offset = chosen.getBoundingClientRect().top - menu.getBoundingClientRect().top;
      menu.scrollTop += offset - (menu.clientHeight - chosen.offsetHeight) / 2;
    }
  });

  const active = Array.from(options).find(item => item.classList.contains('active'));
  if (active) {
    showLanguage(active.dataset.languageCode);
  }
});
