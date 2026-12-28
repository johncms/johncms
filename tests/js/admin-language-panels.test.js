import { beforeEach, describe, expect, it, vi } from 'vitest';

const option = (code, attributes = '') => `
    <li><button type="button" data-language-option data-language-code="${code}" data-language-label="${code.toUpperCase()}" ${attributes}>
        <span data-language-note></span>
    </button></li>`;

const panel = (code, first, second, attributes = '') => `
    <div data-language-panel="${code}">
        <input name="title[${code}]" value="${first}" data-language-fallback ${attributes}>
        <textarea name="text[${code}]">${second}</textarea>
    </div>`;

// The switch of the language a form is filled in (admin/components/ui/language-switch.twig).
beforeEach(async () => {
    document.body.innerHTML = `
        <form>
            <div data-language-switch data-language-summary-text="%1$d of %2$d filled" data-language-partial-text="%1$d/%2$d" data-language-error-text="error">
                <input type="hidden" name="language" data-language-value>
                <span data-language-label></span>
                <span data-language-summary></span>
                <ul class="dropdown-menu">
                    <li data-language-group="filled" hidden></li>
                    <li data-language-group="empty" hidden></li>
                    ${option('ar')}${option('de')}${option('en')}${option('fr')}${option('ru', 'class="active" data-language-default')}
                </ul>
            </div>
            ${panel('ar', '', '')}${panel('de', '', ' ')}${panel('en', 'Cats', '')}${panel('fr', '', '', 'class="is-invalid"')}${panel('ru', 'Коты', 'Текст')}
        </form>
        <div data-language-panel="en" id="outside">Another form</div>`;
    vi.resetModules();
    await import('../../themes/default/src/admin/js/language-panels.ts');
});

const panelOf = code => document.querySelector(`form [data-language-panel="${code}"]`);
const optionOf = code => document.querySelector(`[data-language-code="${code}"]`);
const title = code => document.querySelector(`[name="title[${code}]"]`);
const switcher = () => document.querySelector('[data-language-switch]');
const list = () => Array.from(document.querySelectorAll('.dropdown-menu > li:not([hidden])'))
    .map(item => item.dataset.languageGroup ?? item.querySelector('button').dataset.languageCode);
const type = (field, text) => {
    field.value = text;
    field.dispatchEvent(new Event('input', { bubbles: true }));
};

describe('the languages of a form', () => {
    it('start with the one marked, its panel alone shown', () => {
        expect(panelOf('ru').hidden).toBe(false);
        expect(panelOf('en').hidden).toBe(true);
        expect(document.querySelector('[data-language-label]').textContent).toBe('RU');
        expect(document.querySelector('[data-language-value]').value).toBe('ru');
    });

    it('show the panel of the one chosen, and mark it', () => {
        optionOf('en').click();

        expect(panelOf('en').hidden).toBe(false);
        expect(panelOf('ru').hidden).toBe(true);
        expect(optionOf('en').getAttribute('aria-pressed')).toBe('true');
        expect(optionOf('ru').getAttribute('aria-pressed')).toBe('false');
        expect(optionOf('ru').classList.contains('active')).toBe(false);
        expect(document.querySelector('[data-language-value]').value).toBe('en');
        expect(document.getElementById('outside').hidden).toBe(false);
    });

    it('open the list at the chosen one', () => {
        const menu = document.querySelector('.dropdown-menu');
        const chosen = document.querySelector('[data-language-option].active');
        Object.defineProperty(menu, 'clientHeight', { value: 300 });
        Object.defineProperty(chosen, 'offsetHeight', { value: 30 });
        menu.getBoundingClientRect = () => ({ top: 100 });
        chosen.getBoundingClientRect = () => ({ top: 700 });

        switcher().dispatchEvent(new Event('shown.bs.dropdown'));

        expect(menu.scrollTop).toBe(465);
    });
});

describe('which languages are filled in', () => {
    it('is told by each of them and by the button', () => {
        const states = ['ru', 'en', 'de', 'fr'].map(code => optionOf(code).dataset.languageState);

        expect(states).toEqual(['filled', 'partial', 'empty', 'error']);
        expect(optionOf('en').querySelector('[data-language-note]').textContent).toBe('1/2');
        expect(optionOf('fr').querySelector('[data-language-note]').textContent).toBe('error');
        expect(document.querySelector('[data-language-summary]').textContent).toBe('2 of 5 filled');
    });

    it('groups the list, the default language first', () => {
        expect(list()).toEqual(['ru', 'filled', 'en', 'empty', 'ar', 'de', 'fr']);
    });

    it('follows the typing, and moves the languages when the list is opened next', () => {
        type(title('de'), 'Katzen');

        expect(optionOf('de').dataset.languageState).toBe('partial');
        expect(document.querySelector('[data-language-summary]').textContent).toBe('3 of 5 filled');
        expect(list()).toEqual(['ru', 'filled', 'en', 'empty', 'ar', 'de', 'fr']);

        switcher().dispatchEvent(new Event('show.bs.dropdown'));

        expect(list()).toEqual(['ru', 'filled', 'de', 'en', 'empty', 'ar', 'fr']);
    });

    it('keeps the default language first when it is empty', () => {
        type(title('ru'), '');
        type(document.querySelector('[name="text[ru]"]'), '');
        switcher().dispatchEvent(new Event('show.bs.dropdown'));

        expect(list()[0]).toBe('ru');
        expect(optionOf('ru').dataset.languageState).toBe('empty');
    });
});

describe('an empty field', () => {
    it('shows the text of the default language, else the English one', () => {
        expect(title('de').placeholder).toBe('Коты');
        expect(title('ru').placeholder).toBe('Cats');

        type(title('ru'), '');

        expect(title('de').placeholder).toBe('Cats');
    });

    it('shows nothing unless the form asks for it', () => {
        expect(document.querySelector('[name="text[de]"]').placeholder).toBe('');
    });
});
