/**
 * The fields of a form written per language (components/ui/language-switch.twig): show those of
 * the language chosen and hide the others — every [data-language-panel] of the same form — and
 * tell in the list which languages are filled in. What is filled in is read off the fields
 * themselves, so a form has nothing to pass.
 */
import { required } from './dom';

type Field = HTMLInputElement | HTMLTextAreaElement;

interface Language {
  code: string;
  option: HTMLElement;
  item: HTMLElement;
  fields: Field[];
}

const isFilled = (field: Field): boolean => field.value.trim() !== '';

/** Puts the numbers into a translated text: %1$d, %2$d. */
const fill = (text: string, first: number, second: number): string =>
  text.replace('%1$d', String(first)).replace('%2$d', String(second));

document.querySelectorAll<HTMLElement>('[data-language-switch]').forEach(function (switcher) {
  const form = switcher.closest('form') || document;
  const panels = form.querySelectorAll<HTMLElement>('[data-language-panel]');
  const value = switcher.querySelector('input[data-language-value]');
  const label = required(switcher, '[data-language-label]', HTMLElement);
  const summary = required(switcher, '[data-language-summary]', HTMLElement);
  const filledHeader = required(switcher, '[data-language-group="filled"]', HTMLElement);
  const emptyHeader = required(switcher, '[data-language-group="empty"]', HTMLElement);
  const languages: Language[] = Array.from(switcher.querySelectorAll<HTMLElement>('[data-language-option]')).map(option => {
    const code = option.dataset.languageCode ?? '';

    return {
      code,
      option,
      item: option.closest('li') ?? option,
      fields: Array.from(panels)
        .filter(panel => panel.dataset.languagePanel === code)
        .flatMap(panel => Array.from(panel.querySelectorAll<Field>('input:not([type="hidden"]), textarea'))),
    };
  });
  const byDefault = languages.find(language => 'languageDefault' in language.option.dataset);

  function showLanguage(code: string): void {
    const chosen = languages.find(language => language.code === code);

    if (!chosen) {
      return;
    }

    if (value instanceof HTMLInputElement) {
      value.value = code;
    }
    label.textContent = chosen.option.dataset.languageLabel ?? '';

    panels.forEach(function (panel) {
      panel.hidden = panel.dataset.languagePanel !== code;
    });

    languages.forEach(function (language) {
      const active = language === chosen;

      language.option.classList.toggle('active', active);
      language.option.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
  }

  function markLanguages(): void {
    languages.forEach(function ({ option, fields }) {
      const filled = fields.filter(isFilled).length;
      const failed = fields.some(field => field.classList.contains('is-invalid'));
      const partial = filled > 0 && filled < fields.length;
      const note = required(option, '[data-language-note]', HTMLElement);

      option.dataset.languageState = failed ? 'error' : partial ? 'partial' : filled > 0 ? 'filled' : 'empty';
      note.textContent = failed
        ? switcher.dataset.languageErrorText ?? ''
        : partial ? fill(switcher.dataset.languagePartialText ?? '', filled, fields.length) : '';
    });

    const started = languages.filter(language => language.fields.some(isFilled)).length;
    summary.textContent = fill(switcher.dataset.languageSummaryText ?? '', started, languages.length);
  }

  /** The default language, those with a text, those without. Not while the list is open: its rows would jump. */
  function groupLanguages(): void {
    const others = languages.filter(language => language !== byDefault);
    const filled = others.filter(language => language.fields.some(isFilled));
    const empty = others.filter(language => !filled.includes(language));

    filledHeader.hidden = filled.length === 0;
    emptyHeader.hidden = empty.length === 0;
    filledHeader.parentElement?.append(
      ...(byDefault ? [byDefault.item] : []),
      filledHeader,
      ...filled.map(language => language.item),
      emptyHeader,
      ...empty.map(language => language.item),
    );
  }

  /** An empty field shows, as its placeholder, the text the visitors see instead of it. */
  function showFallbacks(): void {
    const english = languages.find(language => language.code === 'en');

    languages.forEach(function (language) {
      language.fields.forEach(function (field, position) {
        if (!('languageFallback' in field.dataset)) {
          return;
        }

        const source = [byDefault, english]
          .map(other => other === language ? undefined : other?.fields[position])
          .find(other => other !== undefined && isFilled(other));
        field.placeholder = source?.value.trim() ?? '';
      });
    });
  }

  languages.forEach(function (language) {
    language.option.addEventListener('click', () => showLanguage(language.code));
    language.fields.forEach(field => field.addEventListener('input', function () {
      markLanguages();
      showFallbacks();
    }));
  });

  switcher.addEventListener('show.bs.dropdown', groupLanguages);

  // The list scrolls inside itself: open it at the chosen language, without moving the page.
  switcher.addEventListener('shown.bs.dropdown', function () {
    const menu = switcher.querySelector<HTMLElement>('.dropdown-menu');
    const chosen = menu?.querySelector<HTMLElement>('[data-language-option].active');

    if (menu && chosen) {
      const offset = chosen.getBoundingClientRect().top - menu.getBoundingClientRect().top;
      menu.scrollTop += offset - (menu.clientHeight - chosen.offsetHeight) / 2;
    }
  });

  const active = languages.find(language => language.option.classList.contains('active'));
  if (active) {
    showLanguage(active.code);
  }
  markLanguages();
  groupLanguages();
  showFallbacks();
});
