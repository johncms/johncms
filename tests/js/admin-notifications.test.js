import { beforeAll, beforeEach, describe, expect, it } from 'vitest';
import { fakeServer, html, settle } from './support/server.js';

/** The panel of the notifications as the controller answers it (notifications/admin/offcanvas.twig). */
const contents = unread => `
    <div class="offcanvas-header"><h2 class="offcanvas-title">Notifications</h2></div>
    <div class="offcanvas-body" data-notifications-unread="${unread}">Page with ${unread}</div>
    ${actions}`;

/** Clearing, shared by the panel and the page (notifications/admin/actions.twig). */
const actions = `
    <form action="/admin/notifications/clear" method="post" data-notifications-clear>
        <input type="hidden" name="csrf_token" value="token">
        <div data-notifications-actions><button type="submit" data-notifications-clear-start>Clear</button></div>
        <div data-notifications-confirm hidden>
            <p tabindex="-1" data-notifications-confirm-title>Clear all?</p>
            <div role="alert" data-notifications-clear-error hidden>Could not clear</div>
            <button type="button" data-notifications-clear-cancel>Cancel</button>
            <button type="submit" id="confirm"><span data-notifications-clear-spinner hidden></span>Clear all</button>
        </div>
    </form>`;

let server;

const panel = () => document.getElementById('admin-notifications');
const form = () => panel().querySelector('form');
const part = name => form().querySelector(`[data-notifications-${name}]`);
const bell = () => document.querySelector('[data-notifications-bell]');
const badge = () => document.querySelector('[data-notifications-badge]');

function submit(target = form()) {
    const event = new SubmitEvent('submit', {bubbles: true, cancelable: true});
    target.dispatchEvent(event);

    return event;
}

beforeAll(async () => {
    document.body.innerHTML = `
        <a href="/admin/notifications" class="admin-topbar__btn admin-topbar__btn--dot" data-notifications-bell data-notifications-label="Notifications">Bell</a>
        <span class="badge" data-notifications-badge>3</span>
        <div id="admin-notifications"></div>
        <main id="page"></main>`;
    await import('../../themes/default/src/admin/js/notifications.js');
});

beforeEach(() => {
    panel().innerHTML = contents(3);
    server = fakeServer(() => html(contents(0), {url: '/admin/notifications'}));
});

describe('the counters of the topbar', () => {
    it('follow what the panel loaded says is unread', () => {
        panel().innerHTML = contents(5);
        panel().dispatchEvent(new CustomEvent('admin:offcanvas-loaded', {bubbles: true}));

        expect(bell().getAttribute('aria-label')).toBe('Notifications: 5');
        expect(bell().classList.contains('admin-topbar__btn--dot')).toBe(true);
        expect([badge().textContent, badge().hidden]).toEqual(['5', false]);

        panel().innerHTML = contents(0);
        panel().dispatchEvent(new CustomEvent('admin:offcanvas-loaded', {bubbles: true}));

        expect(bell().getAttribute('aria-label')).toBe('Notifications');
        expect(bell().classList.contains('admin-topbar__btn--dot')).toBe(false);
        expect(badge().hidden).toBe(true);
        expect(badge().classList.contains('d-none')).toBe(true);
    });

    it('stay as they are for a panel of another kind', () => {
        panel().innerHTML = contents(4);
        panel().dispatchEvent(new CustomEvent('admin:offcanvas-loaded', {bubbles: true}));
        const messages = document.createElement('div');
        document.body.append(messages);

        messages.dispatchEvent(new CustomEvent('admin:offcanvas-loaded', {bubbles: true}));

        expect(badge().textContent).toBe('4');
        messages.remove();
    });
});

describe('clearing', () => {
    it('asks first, with the focus on the question', () => {
        expect(submit().defaultPrevented).toBe(true);

        expect(part('confirm').hidden).toBe(false);
        expect(part('actions').hidden).toBe(true);
        expect(document.activeElement).toBe(part('confirm-title'));
        expect(server.requests).toHaveLength(0);
    });

    it('goes back on Cancel, with the focus on its button', () => {
        submit();

        part('clear-cancel').click();

        expect(part('confirm').hidden).toBe(true);
        expect(part('actions').hidden).toBe(false);
        expect(document.activeElement).toBe(part('clear-start'));
    });

    it('sends the form once confirmed, and shows the panel after it', async () => {
        submit();
        const event = submit();
        expect(part('clear-spinner').hidden).toBe(false);
        expect(form().querySelector('#confirm').disabled).toBe(true);
        await settle();

        expect(event.defaultPrevented).toBe(true);
        const request = server.requests[0];
        expect([request.method, request.url, request.body.get('csrf_token')]).toEqual(['POST', 'https://site.test/admin/notifications/clear', 'token']);
        expect(panel().textContent).toContain('Page with 0');
        expect(badge().hidden).toBe(true);
        expect(document.activeElement).toBe(panel().querySelector('.offcanvas-title'));
    });

    it('sends it once, however often it is confirmed', async () => {
        server.handler = () => new Promise(() => {});
        submit();
        submit();

        expect(submit().defaultPrevented).toBe(true);
        part('clear-cancel').click();

        expect(server.requests).toHaveLength(1);
        expect(part('confirm').hidden).toBe(false);
    });

    it('says when it failed, and lets it be confirmed again', async () => {
        for (const answer of [() => html('Error', {status: 500}), () => html('<p>Other</p>', {url: '/admin/notifications'}), () => html(contents(0), {url: '/login'})]) {
            panel().innerHTML = contents(3);
            server.handler = answer;
            submit();
            submit();
            await settle();

            expect(part('clear-error').hidden).toBe(false);
            expect(part('clear-spinner').hidden).toBe(true);
            expect(form().querySelector('#confirm').disabled).toBe(false);
            expect(form().hasAttribute('aria-busy')).toBe(false);
        }
    });

    it('is left to the browser, once confirmed, on the page of the notifications', () => {
        document.getElementById('page').innerHTML = actions;
        const page = document.querySelector('#page form');
        submit(page);

        // Noted as it reaches the window, and stopped there, so that happy-dom sends nothing.
        let prevented = null;
        window.addEventListener('submit', event => {
            prevented = event.defaultPrevented;
            event.preventDefault();
        }, {once: true});
        submit(page);

        expect(prevented).toBe(false);
        expect(server.requests).toHaveLength(0);
    });
});
