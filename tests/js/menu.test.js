import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';

/** The width of the screen as the script asks it: narrow while `matches` is true. */
function fakeScreen(narrow) {
    const listeners = [];
    const query = {
        matches: narrow,
        addEventListener: (type, listener) => listeners.push(listener),
        /** The screen turns, or the window is resized past the width of the drawer. */
        set(value) {
            query.matches = value;
            listeners.forEach(listener => listener({matches: value}));
        },
    };
    vi.stubGlobal('matchMedia', () => query);

    return query;
}

/** The layout of the site (layouts/default.twig): the bar with the button, the sidebar, the page. */
const layout = (menu = '') => `
    <header>
        <a href="#site-sidebar" data-site-nav-open aria-expanded="false">Menu</a>
        <details data-site-popover open><summary>Account</summary></details>
    </header>
    <aside id="site-sidebar" tabindex="-1">
        <button type="button" data-site-nav-close>×</button>
        <nav>${menu}<a href="/last">Last</a></nav>
        <a href="/hidden-on-a-phone" id="hidden">Hidden</a>
    </aside>
    <button type="button" class="site-scrim" data-site-nav-close tabindex="-1"></button>
    <div class="site-main"><a href="/content">Content</a></div>`;

async function load({path = '/', narrow = true, menu = ''} = {}) {
    vi.resetModules();
    history.replaceState(null, '', path);
    document.documentElement.className = 'site-nav-pending';
    document.body.className = '';
    document.body.innerHTML = layout(menu);
    const screen = fakeScreen(narrow);
    await import('../../themes/default/src/js/menu.ts');

    return screen;
}

const body = () => document.body.classList;
const opener = () => document.querySelector('[data-site-nav-open]');
const sidebar = () => document.getElementById('site-sidebar');
const main = () => document.querySelector('.site-main');

function click(element) {
    const event = new MouseEvent('click', {bubbles: true, cancelable: true, button: 0});
    element.dispatchEvent(event);

    return event;
}

function press(key, options = {}) {
    const event = new KeyboardEvent('keydown', {key, bubbles: true, cancelable: true, ...options});
    document.activeElement.dispatchEvent(event);

    return event;
}

describe('the drawer on a narrow screen', () => {
    // Loaded once: a script loaded again leaves the listeners of the one before on the document,
    // and they would close the drawer first.
    beforeAll(async () => {
        await load();
    });

    beforeEach(() => {
        if (body().contains('site-nav-open')) {
            click(sidebar().querySelector('[data-site-nav-close]'));
        }
        document.querySelector('details[data-site-popover]').open = true;
    });

    it('is ready, closed and out of reach of the keyboard', () => {
        expect(body().contains('site-nav-ready')).toBe(true);
        expect(document.documentElement.classList.contains('site-nav-pending')).toBe(false);
        expect(sidebar().inert).toBe(true);
        expect(main().inert).toBe(false);
    });

    it('opens as a dialog over the page, with the focus on its close button', () => {
        opener().focus();

        const event = click(opener());

        expect(event.defaultPrevented).toBe(true);
        expect(body().contains('site-nav-open')).toBe(true);
        expect(body().contains('site-nav-motion')).toBe(true);
        expect(sidebar().inert).toBe(false);
        expect(main().inert).toBe(true);
        expect(sidebar().getAttribute('role')).toBe('dialog');
        expect(sidebar().getAttribute('aria-modal')).toBe('true');
        expect(opener().getAttribute('aria-expanded')).toBe('true');
        expect(document.activeElement).toBe(sidebar().querySelector('[data-site-nav-close]'));
    });

    it('closes the open menus of the bar', () => {
        click(opener());

        expect(document.querySelector('details[data-site-popover]').open).toBe(false);
    });

    it('closes by its button, by the scrim and by Escape, and gives the focus back', () => {
        for (const close of [
            () => click(sidebar().querySelector('[data-site-nav-close]')),
            () => click(document.querySelector('.site-scrim')),
            () => expect(press('Escape').defaultPrevented).toBe(true),
        ]) {
            opener().focus();
            click(opener());

            close();

            expect(body().contains('site-nav-open')).toBe(false);
            expect(sidebar().inert).toBe(true);
            expect(main().inert).toBe(false);
            expect(sidebar().hasAttribute('role')).toBe(false);
            expect(sidebar().hasAttribute('aria-modal')).toBe(false);
            expect(opener().getAttribute('aria-expanded')).toBe('false');
            expect(document.activeElement).toBe(opener());
        }
    });

    it('keeps Tab within itself, past what is not shown', () => {
        Object.defineProperty(document.getElementById('hidden'), 'getClientRects', {value: () => []});
        click(opener());
        const first = sidebar().querySelector('[data-site-nav-close]');
        const last = sidebar().querySelector('a[href="/last"]');

        expect(press('Tab', {shiftKey: true}).defaultPrevented).toBe(true);
        expect(document.activeElement).toBe(last);

        expect(press('Tab').defaultPrevented).toBe(true);
        expect(document.activeElement).toBe(first);

        expect(press('Tab').defaultPrevented).toBe(false);
        last.focus();
        expect(press('Tab', {shiftKey: true}).defaultPrevented).toBe(false);
    });

    it('gives the focus back to what had it before it opened', () => {
        const content = main().querySelector('a');
        content.focus();

        click(opener());
        press('Escape');

        expect(document.activeElement).toBe(content);
    });

    it('leaves the keys alone while it is closed', () => {
        expect(press('Escape').defaultPrevented).toBe(false);
    });

    it('comes back closed from the back-forward cache', () => {
        click(opener());

        window.dispatchEvent(Object.assign(new Event('pageshow'), {persisted: true}));

        expect(body().contains('site-nav-open')).toBe(false);
        expect(body().contains('site-nav-motion')).toBe(false);
    });

    it('stays open on a page shown anew', () => {
        click(opener());

        window.dispatchEvent(Object.assign(new Event('pageshow'), {persisted: false}));

        expect(body().contains('site-nav-open')).toBe(true);
    });
});

describe('the sidebar on a wide screen', () => {
    it('stays in the page, and its button is left to the browser', async () => {
        await load({narrow: false});

        expect(sidebar().inert).toBe(false);
        expect(click(opener()).defaultPrevented).toBe(false);
        expect(body().contains('site-nav-open')).toBe(false);
    });

    it('becomes a drawer, closed, when the screen gets narrow, the focus moving to its button', async () => {
        const screen = await load({narrow: false});
        sidebar().querySelector('a[href="/last"]').focus();

        screen.set(true);

        expect(sidebar().inert).toBe(true);
        expect(document.activeElement).toBe(opener());
    });

    it('takes the focus back into the page when the screen gets wide with the drawer open', async () => {
        const screen = await load();
        click(opener());
        Object.defineProperty(sidebar().querySelector('[data-site-nav-close]'), 'getClientRects', {value: () => []});

        screen.set(false);

        expect(body().contains('site-nav-open')).toBe(false);
        expect(sidebar().inert).toBe(false);
        expect(main().inert).toBe(false);
        expect(document.activeElement).toBe(sidebar().querySelector('a[href]'));
    });
});

describe('the current section of the menu', () => {
    const menu = `
        <ul data-site-menu="main">
            <li><a href="/">Home</a></li>
            <li><a href="/forum/">Forum</a></li>
            <li><a href="/forum/new">New in the forum</a></li>
            <li><a href="/library?type=articles">Articles</a></li>
            <li><a href="/library?type=books">Books</a></li>
            <li><a href="https://elsewhere.test/forum/">Elsewhere</a></li>
        </ul>`;
    const current = () => [...document.querySelectorAll('[aria-current="location"]')].map(link => link.textContent);

    it('is the link of the longest path the address lies under', async () => {
        await load({path: '/forum/new/page-2', menu});

        expect(current()).toEqual(['New in the forum']);
    });

    it('is the section itself, its slash aside', async () => {
        await load({path: '/forum', menu});

        expect(current()).toEqual(['Forum']);
    });

    it('takes no path that only begins as the address does', async () => {
        await load({path: '/forums', menu});

        expect(current()).toEqual([]);
    });

    it('is the home page on itself alone', async () => {
        await load({path: '/', menu});

        expect(current()).toEqual(['Home']);
    });

    it('asks of a link the parameters it has', async () => {
        await load({path: '/library?type=books&page=3', menu});

        expect(current()).toEqual(['Books']);
    });

    it('is found on a page without the drawer as well', async () => {
        vi.resetModules();
        history.replaceState(null, '', '/forum/7');
        document.body.innerHTML = menu;
        await import('../../themes/default/src/js/menu.ts');

        expect(current()).toEqual(['Forum']);
    });
});
