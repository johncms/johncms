import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { fakeServer, html, settle } from './support/server.js';

// The side panel of Bootstrap is not what is tested: its show() is recorded.
const offcanvas = vi.hoisted(() => ({show: vi.fn()}));
vi.mock('bootstrap', () => ({Offcanvas: {getOrCreateInstance: () => offcanvas}}));

/** The contents of the panel as the controller answers them (notifications/public/panel.twig). */
const contents = (unread, {page = 1} = {}) => `
    <div class="offcanvas-header"><h2 class="offcanvas-title">Notifications</h2>
        <a href="/notifications/settings">Settings</a></div>
    <div class="offcanvas-body" data-site-notifications-unread="${unread}">
        <p>Page ${page}</p>
        <a href="/notifications/?page=2">2</a>
    </div>
    <div class="site-notifications__footer">
        <form action="/notifications/clear" method="post" data-site-notifications-clear>
            <input type="hidden" name="csrf_token" value="token">
            <button type="submit">Clear</button>
            <div role="alert" data-site-notifications-error hidden>Could not clear</div>
        </form>
    </div>`;

let server;

const panel = () => document.querySelector('[data-site-notifications-panel]');
const bell = () => document.querySelector('[data-site-notifications]');
const menuItem = () => document.querySelector('.site-popover [data-site-notifications-open]');
const flush = async () => {
    await settle();
    await settle();
};

function click(element, options = {}) {
    const event = new MouseEvent('click', {bubbles: true, cancelable: true, button: 0, ...options});
    element.dispatchEvent(event);

    return event;
}

function submit(form) {
    const event = new SubmitEvent('submit', {bubbles: true, cancelable: true});
    form.dispatchEvent(event);

    return event;
}

beforeAll(async () => {
    document.documentElement.lang = 'en';
    // The browser saw one unread the last time; the page comes with three.
    localStorage.setItem('siteNotificationsSeen', '1');
    document.body.innerHTML = `
        <a href="/notifications/" class="site-topbar__bell" data-site-notifications data-site-notifications-count="3"
           data-site-notifications-open data-notifications-label="Notifications" aria-label="Notifications: 3">
            <svg class="site-topbar__bell-icon"></svg>
            <span data-site-notifications-count-label>3</span>
        </a>
        <details class="site-popover" open>
            <summary>Account</summary>
            <a href="/notifications/" data-site-notifications-open>Notifications <span data-site-notifications-badge>3</span></a>
        </details>
        <div class="offcanvas" id="site-notifications" data-site-notifications-panel></div>
        <template data-site-notifications-loading><div class="offcanvas-body">Loading</div></template>`;
    await import('../../themes/default/src/js/notifications.js');
});

beforeEach(() => {
    vi.clearAllMocks();
    server = fakeServer(() => html(contents(2)));
});

describe('the bell', () => {
    it('rings once when more is unread than the browser saw last', () => {
        expect(bell().classList.contains('site-topbar__bell--ring')).toBe(true);
        expect(localStorage.getItem('siteNotificationsSeen')).toBe('3');

        bell().querySelector('svg').dispatchEvent(new Event('animationend'));

        expect(bell().classList.contains('site-topbar__bell--ring')).toBe(false);
    });
});

describe('the panel', () => {
    it('opens with a spinner and loads the notifications into it', async () => {
        const event = click(bell());

        expect(event.defaultPrevented).toBe(true);
        expect(offcanvas.show).toHaveBeenCalledWith(bell());
        expect(panel().textContent.trim()).toBe('Loading');

        await flush();

        expect(server.requests[0].url).toBe('https://site.test/notifications/');
        expect(server.requests[0].headers.get('X-Requested-With')).toBe('XMLHttpRequest');
        expect(panel().querySelector('[data-site-notifications-unread]').textContent).toContain('Page 1');
    });

    it('puts the number still unread on the bell and in the menu', async () => {
        click(bell());
        await flush();

        expect(bell().getAttribute('aria-label')).toBe('Notifications: 2');
        expect(bell().dataset.siteNotificationsCount).toBe('2');
        expect(bell().querySelector('[data-site-notifications-count-label]').textContent).toBe('2');
        expect(document.querySelector('[data-site-notifications-badge]').textContent).toBe('2');
        expect(localStorage.getItem('siteNotificationsSeen')).toBe('2');
    });

    it('shows a number above nine as "9+" on the bell, in full in the menu', async () => {
        server.handler = () => html(contents(12));
        click(bell());
        await flush();
        expect(bell().querySelector('[data-site-notifications-count-label]').textContent).toBe('9+');

        server.handler = () => html(contents(1234));
        click(bell());
        await flush();

        expect(bell().querySelector('[data-site-notifications-count-label]').textContent).toBe('9+');
        expect(document.querySelector('[data-site-notifications-badge]').textContent).toBe('1,234');
        expect(bell().getAttribute('aria-label')).toBe('Notifications: 1,234');
    });

    it('hides the numbers when nothing is unread', async () => {
        server.handler = () => html(contents(0));

        click(bell());
        await flush();

        expect(bell().classList.contains('site-topbar__bell--unread')).toBe(false);
        expect(bell().getAttribute('aria-label')).toBe('Notifications');
        expect(bell().querySelector('[data-site-notifications-count-label]').hidden).toBe(true);
        expect(document.querySelector('[data-site-notifications-badge]').hidden).toBe(true);
    });

    it('closes the account menu it was opened from', async () => {
        click(menuItem());
        await flush();

        expect(document.querySelector('details.site-popover').open).toBe(false);
        expect(offcanvas.show).toHaveBeenCalledWith(menuItem());
    });

    it('follows the pages of the list inside itself', async () => {
        click(bell());
        await flush();
        server.handler = () => html(contents(2, {page: 2}));

        const event = click(panel().querySelector('a[href="/notifications/?page=2"]'));
        expect(panel().querySelector('.offcanvas-body').getAttribute('aria-busy')).toBe('true');
        await flush();

        expect(event.defaultPrevented).toBe(true);
        expect(server.requests.at(-1).url).toBe('https://site.test/notifications/?page=2');
        expect(panel().textContent).toContain('Page 2');
    });

    it('leaves the other links of the panel to the browser', async () => {
        click(bell());
        await flush();

        expect(click(panel().querySelector('a[href="/notifications/settings"]')).defaultPrevented).toBe(false);
    });

    it('leaves a click with a modifier to the browser', () => {
        for (const options of [{ctrlKey: true}, {metaKey: true}, {shiftKey: true}, {altKey: true}, {button: 1}]) {
            expect(click(bell(), options).defaultPrevented).toBe(false);
        }
        expect(offcanvas.show).not.toHaveBeenCalled();
    });

    it('is emptied once it is closed', async () => {
        click(bell());
        await flush();

        panel().dispatchEvent(new Event('hidden.bs.offcanvas'));

        expect(panel().childElementCount).toBe(0);
    });
});

describe('when the notifications cannot be had', () => {
    let assign;

    beforeEach(() => {
        assign = vi.spyOn(window.location, 'assign').mockImplementation(() => {});
    });

    it('opens their page when the server fails', async () => {
        server.handler = () => html('<h1>Error</h1>', {status: 500});

        click(bell());
        await flush();

        expect(assign).toHaveBeenCalledWith('https://site.test/notifications/');
    });

    it('opens their page when the answer is not the panel', async () => {
        server.handler = () => html('<p>Something else</p>');

        click(bell());
        await flush();

        expect(assign).toHaveBeenCalledWith('https://site.test/notifications/');
    });

    it('opens their page when the server sent the request elsewhere, to sign in for instance', async () => {
        server.handler = () => html(contents(1), {url: '/login'});

        click(bell());
        await flush();

        expect(assign).toHaveBeenCalledWith('https://site.test/notifications/');
    });
});

describe('clearing', () => {
    const form = () => panel().querySelector('form[data-site-notifications-clear]');

    beforeEach(async () => {
        click(bell());
        await flush();
    });

    it('sends the form and shows the list after it, with the focus on the title', async () => {
        server.handler = () => html(contents(0, {page: 9}), {url: '/notifications/'});

        const event = submit(form());
        expect(form().querySelector('button').disabled).toBe(true);
        await flush();

        expect(event.defaultPrevented).toBe(true);
        const request = server.requests.at(-1);
        expect([request.method, request.url, request.body.get('csrf_token')]).toEqual(['POST', 'https://site.test/notifications/clear', 'token']);
        expect(panel().textContent).toContain('Page 9');
        expect(document.activeElement).toBe(panel().querySelector('.offcanvas-title'));
    });

    it('says so, and lets the form be sent again, when it failed', async () => {
        server.handler = () => html('<h1>Error</h1>', {status: 500});

        submit(form());
        await flush();

        expect(form().querySelector('[data-site-notifications-error]').hidden).toBe(false);
        expect(form().querySelector('button').disabled).toBe(false);
        expect(form().hasAttribute('aria-busy')).toBe(false);
    });

    it('waits while the dialog of the site holds the form back', async () => {
        const requests = server.requests.length;
        const event = new SubmitEvent('submit', {bubbles: true, cancelable: true});
        event.preventDefault();

        form().dispatchEvent(event);
        await flush();

        expect(server.requests).toHaveLength(requests);
    });
});
