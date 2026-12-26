import { beforeAll, describe, expect, it } from 'vitest';

// The switch of the language a form is filled in (admin/components/ui/language-switch.twig).
beforeAll(async () => {
    document.body.innerHTML = `
        <form>
            <div data-language-switch>
                <input type="hidden" name="language" data-language-value>
                <span data-language-label></span>
                <template data-language-check><svg class="check"></svg></template>
                <div class="dropdown-menu">
                <button type="button" data-language-option data-language-code="en" data-language-label="English"><span class="admin-filter__check"></span></button>
                <button type="button" class="active" data-language-option data-language-code="ru" data-language-label="Русский"><span class="admin-filter__check"></span></button>
                </div>
            </div>
            <div data-language-panel="en">English text</div>
            <div data-language-panel="ru">Русский текст</div>
        </form>
        <div data-language-panel="en" id="outside">Another form</div>`;
    await import('../../themes/default/src/admin/js/language-panels.ts');
});

const panel = code => document.querySelector(`form [data-language-panel="${code}"]`);
const option = code => document.querySelector(`[data-language-code="${code}"]`);

describe('the languages of a form', () => {
    it('start with the one marked, its panel alone shown', () => {
        expect(panel('ru').hidden).toBe(false);
        expect(panel('en').hidden).toBe(true);
        expect(document.querySelector('[data-language-label]').textContent).toBe('Русский');
        expect(document.querySelector('[data-language-value]').value).toBe('ru');
        expect(option('ru').querySelector('.check')).not.toBeNull();
    });

    it('show the panel of the one chosen, and mark it', () => {
        option('en').click();

        expect(panel('en').hidden).toBe(false);
        expect(panel('ru').hidden).toBe(true);
        expect(option('en').getAttribute('aria-pressed')).toBe('true');
        expect(option('ru').getAttribute('aria-pressed')).toBe('false');
        expect(option('ru').classList.contains('active')).toBe(false);
        expect(option('ru').querySelector('.check')).toBeNull();
        expect(option('en').querySelector('.check')).not.toBeNull();
        expect(document.querySelector('[data-language-value]').value).toBe('en');
    });

    it('open the list at the chosen one', () => {
        const menu = document.querySelector('.dropdown-menu');
        const chosen = document.querySelector('[data-language-option].active');
        Object.defineProperty(menu, 'clientHeight', { value: 300 });
        Object.defineProperty(chosen, 'offsetHeight', { value: 30 });
        menu.getBoundingClientRect = () => ({ top: 100 });
        chosen.getBoundingClientRect = () => ({ top: 700 });

        document.querySelector('[data-language-switch]').dispatchEvent(new Event('shown.bs.dropdown'));

        expect(menu.scrollTop).toBe(465);
    });

    it('leave the panels of another form alone', () => {
        option('ru').click();

        expect(document.getElementById('outside').hidden).toBe(false);
    });
});
