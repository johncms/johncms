import { beforeEach, describe, expect, it, vi } from 'vitest';

/** The scheme of the system as the script asks it: dark while `matches` is true. */
let system;
let pickers;

/** The button of the topbar (admin/components/topbar.twig), for the scheme the server drew. */
async function load({current = 'light', dark = false} = {}) {
    vi.resetModules();
    const listeners = [];
    system = {
        matches: dark,
        addEventListener: (type, listener) => listeners.push(listener),
        set(value) {
            system.matches = value;
            listeners.forEach(listener => listener({matches: value}));
        },
    };
    pickers = [];
    vi.stubGlobal('matchMedia', () => system);
    await import('../../themes/default/src/admin/js/globals.ts');
    window.flatpickr = (selector, options) => pickers.push([selector, options]);
    document.cookie = 'siteTheme=; max-age=0; path=/';
    document.body.className = '';
    document.body.innerHTML = `
        <button type="button" data-theme-toggle data-current-theme="${current}" data-icon-sprite="/icons/admin.svg"
                data-title-dark="Set Dark Theme" data-title-light="Set Light Theme"><svg><use href=""></use></svg></button>`;
    await import('../../themes/default/src/admin/js/main.ts');
    await new Promise(resolve => setTimeout(resolve, 0));
}

const toggle = () => document.querySelector('[data-theme-toggle]');
const icon = () => toggle().querySelector('use').getAttribute('href');

describe('the button of the theme', () => {
    beforeEach(async () => {
        await load();
    });

    it('starts with the scheme the server drew, offering the other', () => {
        expect(document.body.className).toBe('light');
        expect(toggle().getAttribute('aria-label')).toBe('Set Dark Theme');
        expect(toggle().title).toBe('Set Dark Theme');
        expect(icon()).toBe('/icons/admin.svg#moon');
    });

    it('switches the scheme, and keeps it in a cookie for a year', () => {
        toggle().click();

        expect(document.body.className).toBe('dark');
        expect(toggle().getAttribute('aria-label')).toBe('Set Light Theme');
        expect(icon()).toBe('/icons/admin.svg#sun');
        expect(toggle().querySelector('use').getAttribute('xlink:href')).toBe('/icons/admin.svg#sun');
        expect(document.cookie).toContain('siteTheme=dark');

        toggle().click();

        expect(document.body.className).toBe('light');
        expect(document.cookie).toContain('siteTheme=light');
    });
});

describe('the scheme of the system', () => {
    it('is followed while it is left to it', async () => {
        await load({current: 'auto', dark: true});
        expect(document.body.className).toBe('auto');
        expect(icon()).toBe('/icons/admin.svg#sun');

        system.set(false);

        expect(icon()).toBe('/icons/admin.svg#moon');
        expect(toggle().getAttribute('aria-label')).toBe('Set Dark Theme');
    });

    it('decides what the button switches to', async () => {
        await load({current: 'auto', dark: true});

        toggle().click();

        expect(document.body.className).toBe('light');
    });

    it('is not followed once one is chosen', async () => {
        await load({current: 'dark'});

        system.set(false);

        expect(icon()).toBe('/icons/admin.svg#sun');
    });

    it('leaves an unknown scheme to the system', async () => {
        await load({current: 'neon'});

        expect(document.body.className).toBe('auto');
    });
});

describe('the fields of a date', () => {
    it('get a calendar, with the time where it is asked for', async () => {
        await load();

        expect(pickers).toEqual([
            ['.flatpickr', {dateFormat: 'd.m.Y'}],
            ['.flatpickr_time', {dateFormat: 'd.m.Y H:i', enableTime: true}],
        ]);
    });
});
