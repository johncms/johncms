import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';

/** The scheme of the system as the script asks it: dark while `matches` is true. */
const system = vi.hoisted(() => {
    const listeners = [];

    return {
        matches: false,
        addEventListener: (type, listener) => listeners.push(listener),
        /** The visitor switches the scheme of the system. */
        set(dark) {
            system.matches = dark;
            listeners.forEach(listener => listener({matches: dark}));
        },
    };
});

/** A picker of the theme (components/site-preferences.twig); the topbar and the sidebar carry one each. */
const picker = place => `
    <details class="site-popover" id="${place}" data-site-popover data-site-theme-picker data-current-theme="dark" data-icon-sprite="/icons/public.svg">
        <summary><svg><use href="/icons/public.svg#moon"></use></svg></summary>
        <ul>
            <li><button type="button" data-site-theme="light">Light</button></li>
            <li><button type="button" data-site-theme="dark">Dark</button></li>
            <li><button type="button" data-site-theme="auto">System</button></li>
            <li><button type="button" data-site-theme="neon">Unknown</button></li>
        </ul>
    </details>`;

const topbar = () => document.getElementById('topbar');
const sidebar = () => document.getElementById('sidebar');
const icon = picker => picker.querySelector('summary use').getAttribute('href');
const pressed = picker => [...picker.querySelectorAll('[data-site-theme][aria-pressed="true"]')].map(button => button.dataset.siteTheme);
const colors = () => [...document.querySelectorAll('meta[name="theme-color"]')].map(meta => [meta.content, meta.getAttribute('media')]);
const choose = (picker, scheme) => picker.querySelector(`[data-site-theme="${scheme}"]`).click();

function click(element) {
    const event = new MouseEvent('click', {bubbles: true, cancelable: true, button: 0});
    element.dispatchEvent(event);

    return event;
}

function press(key, target = document.body) {
    target.dispatchEvent(new KeyboardEvent('keydown', {key, bubbles: true, cancelable: true}));
}

beforeAll(async () => {
    vi.stubGlobal('matchMedia', () => system);
    history.replaceState({from: 'test'}, '', '/forum/7?page=2#post-3');
    document.cookie = 'siteTheme=; max-age=0; path=/';
    document.head.innerHTML = '<meta name="theme-color" content="#0e1218">';
    document.body.className = 'dark';
    document.body.innerHTML = `
        <header>${picker('topbar')}
            <details class="site-popover" id="languages" data-site-popover>
                <summary>Language</summary>
                <form method="get" data-site-language-form>
                    <button type="submit" name="setlng" value="uk">Українська</button>
                </form>
                <form method="get" action="/about/?tab=team" data-site-language-form id="translated">
                    <button type="submit" name="setlng" value="uk">Українська</button>
                </form>
            </details>
        </header>
        <aside>${picker('sidebar')}</aside>
        <details class="site-popover site-post-menu" id="actions" data-site-popover data-site-popover-autoclose>
            <summary>Actions</summary>
            <a href="#" class="site-popover__item">Edit</a>
            <p>Some text</p>
        </details>
        <p id="outside">Text of the page</p>`;
    await import('../../themes/default/src/js/preferences.ts');
});

describe('the theme', () => {
    beforeEach(() => {
        system.set(false);
        document.querySelectorAll('details').forEach(details => { details.open = false; });
    });

    it('starts as the server drew it', () => {
        // The picker of the topbar is chosen first: it is the one shown on most screens.
        expect(pressed(topbar())).toEqual(['dark']);
        expect(icon(sidebar())).toBe('/icons/public.svg#moon');
        expect(colors()).toEqual([['#0e1218', null]]);
    });

    it('is chosen in either picker, both showing it, and kept in a cookie for a year', () => {
        sidebar().open = true;

        choose(sidebar(), 'light');

        expect(document.body.classList.contains('light')).toBe(true);
        expect(document.body.classList.contains('dark')).toBe(false);
        expect(pressed(topbar())).toEqual(['light']);
        expect(pressed(sidebar())).toEqual(['light']);
        expect(icon(topbar())).toBe('/icons/public.svg#sun');
        expect(colors()).toEqual([['#fafaf7', null]]);
        expect(document.cookie).toContain('siteTheme=light');
        expect(sidebar().open).toBe(false);
        expect(document.activeElement).toBe(sidebar().querySelector('summary'));
    });

    it('follows the system when it is left to it, with a colour of the browser for either scheme', () => {
        choose(topbar(), 'auto');

        expect(document.body.classList.contains('auto')).toBe(true);
        expect(icon(topbar())).toBe('/icons/public.svg#sun');
        expect(colors()).toEqual([
            ['#fafaf7', '(prefers-color-scheme: light)'],
            ['#0e1218', '(prefers-color-scheme: dark)'],
        ]);

        system.set(true);

        expect(icon(topbar())).toBe('/icons/public.svg#moon');
    });

    it('does not follow the system once one is chosen', () => {
        choose(topbar(), 'light');

        system.set(true);

        expect(icon(topbar())).toBe('/icons/public.svg#sun');
        expect(colors()).toEqual([['#fafaf7', null]]);
    });

    it('takes no scheme it does not know', () => {
        choose(topbar(), 'dark');

        choose(topbar(), 'neon');

        expect(document.body.classList.contains('neon')).toBe(false);
        expect(pressed(topbar())).toEqual(['dark']);
        expect(document.cookie).toContain('siteTheme=dark');
    });
});

describe('the languages', () => {
    /** Chooses a language, with the location replaced: jsdom does not navigate. */
    const opened = form => {
        const assign = vi.fn();
        vi.stubGlobal('location', {href: window.location.href, assign});
        try {
            form.querySelector('button').click();
        } finally {
            vi.stubGlobal('location', original);
        }

        return assign.mock.calls;
    };
    const original = window.location;

    it('are switched on the page the visitor is on, with its address kept', () => {
        expect(opened(document.querySelector('[data-site-language-form]')))
            .toEqual([['https://site.test/forum/7?page=2&setlng=uk#post-3']]);
    });

    it('are switched on the page the form names, with its query kept', () => {
        expect(opened(document.getElementById('translated')))
            .toEqual([['https://site.test/about/?tab=team&setlng=uk']]);
    });

    it('put no address with setlng into the page', () => {
        expect(document.querySelector('[href*="setlng"]')).toBeNull();
    });
});

describe('a menu that pops up', () => {
    const languages = () => document.getElementById('languages');
    const actions = () => document.getElementById('actions');

    beforeEach(() => {
        languages().open = true;
        actions().open = true;
    });

    it('closes on a click outside it', () => {
        click(document.getElementById('outside'));

        expect(languages().open).toBe(false);
        expect(actions().open).toBe(false);
    });

    it('stays open on a click inside it', () => {
        click(actions().querySelector('p'));

        expect(actions().open).toBe(true);
        expect(languages().open).toBe(false);
    });

    it('closes on Escape, giving the focus to its button', () => {
        languages().open = false;

        press('Escape');

        expect(actions().open).toBe(false);
        expect(document.activeElement).toBe(actions().querySelector('summary'));
    });

    it('stays open on another key', () => {
        press('Enter');

        expect(actions().open).toBe(true);
    });

    it('of actions closes once one is chosen, after the click has done its work', async () => {
        click(actions().querySelector('.site-popover__item'));

        expect(actions().open).toBe(true);
        await new Promise(resolve => setTimeout(resolve, 0));
        expect(actions().open).toBe(false);
    });
});
