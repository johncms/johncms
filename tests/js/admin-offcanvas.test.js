import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { fakeServer, html, settle } from './support/server.js';

// The side panels of Bootstrap are not what is tested: each records what it was asked.
const instances = vi.hoisted(() => new Map());
vi.mock('bootstrap', () => {
    const of = element => {
        if (!instances.has(element)) instances.set(element, {show: vi.fn(), hide: vi.fn()});
        return instances.get(element);
    };

    return {Offcanvas: {getOrCreateInstance: of, getInstance: element => instances.get(element) ?? null}};
});

let server;
let assign;

const panel = id => document.getElementById(id);
const instance = id => instances.get(panel(id));

function click(element, options = {}) {
    let prevented = false;
    window.addEventListener('click', event => {
        prevented = event.defaultPrevented;
        event.preventDefault();
    }, {once: true});
    element.dispatchEvent(new MouseEvent('click', {bubbles: true, cancelable: true, button: 0, ...options}));

    return {defaultPrevented: prevented};
}

// The panel of the notifications (admin/layouts/default.twig), which follows its own pages, and
// the panel of a list of messages (contacts/admin/messages.twig).
beforeAll(async () => {
    document.body.innerHTML = `
        <a id="bell" href="/admin/notifications" data-admin-offcanvas data-admin-offcanvas-target="notifications">Bell</a>
        <a id="message" href="/admin/contacts/7" data-admin-offcanvas data-admin-offcanvas-target="messages">Message</a>
        <a id="first" href="/admin/contacts/8" data-admin-offcanvas>First panel</a>
        <a id="tab" href="/admin/contacts/7" data-admin-offcanvas target="_blank">Tab</a>
        <a id="file" href="/admin/contacts/7" data-admin-offcanvas download>File</a>
        <a id="plain" href="/admin/notifications?page=2">Plain</a>
        <div class="offcanvas" id="notifications" data-admin-offcanvas-panel data-admin-offcanvas-navigation="/admin/notifications"></div>
        <div class="offcanvas" id="messages" data-admin-offcanvas-panel></div>
        <template data-admin-offcanvas-loading-template><div>Loading</div></template>`;
    await import('../../themes/default/src/admin/js/offcanvas.js');
});

beforeEach(() => {
    instances.forEach(value => { value.show.mockClear(); value.hide.mockClear(); });
    server = fakeServer(request => html(`<p>Page ${new URL(request.url).pathname}${new URL(request.url).search}</p><a href="/admin/notifications?page=2">2</a><a href="/admin/users">Users</a>`));
    assign = vi.spyOn(window.location, 'assign').mockImplementation(() => {});
});

describe('a side panel', () => {
    it('opens with a spinner and loads its page, and tells the page so', async () => {
        const loaded = vi.fn();
        document.addEventListener('admin:offcanvas-loaded', loaded, {once: true});

        expect(click(document.getElementById('message')).defaultPrevented).toBe(true);
        expect(panel('messages').textContent.trim()).toBe('Loading');
        expect(instance('messages').show).toHaveBeenCalledWith(document.getElementById('message'));
        await settle();

        expect(server.requests.at(-1).headers.get('X-Requested-With')).toBe('XMLHttpRequest');
        expect(panel('messages').textContent).toContain('Page /admin/contacts/7');
        expect(loaded.mock.calls[0][0].target).toBe(panel('messages'));
    });

    it('closes the other panel as it opens', async () => {
        click(document.getElementById('bell'));
        await settle();

        expect(instance('messages').hide).toHaveBeenCalled();
        expect(instance('notifications').hide).not.toHaveBeenCalled();
    });

    it('is the first of the page for a link that names none', async () => {
        click(document.getElementById('first'));
        await settle();

        expect(instance('messages').show).not.toHaveBeenCalled();
        expect(panel('notifications').textContent).toContain('Page /admin/contacts/8');
    });

    it('follows the pages of its own list inside itself, and leaves other links alone', async () => {
        click(document.getElementById('bell'));
        await settle();

        expect(click(panel('notifications').querySelector('a[href="/admin/notifications?page=2"]')).defaultPrevented).toBe(true);
        await settle();
        expect(panel('notifications').textContent).toContain('Page /admin/notifications?page=2');

        expect(click(panel('notifications').querySelector('a[href="/admin/users"]')).defaultPrevented).toBe(false);
        expect(click(document.getElementById('plain')).defaultPrevented).toBe(false);
    });

    it('leaves to the browser a click with a modifier, a link to another tab or to a file', () => {
        for (const options of [{ctrlKey: true}, {metaKey: true}, {shiftKey: true}, {altKey: true}, {button: 1}]) {
            expect(click(document.getElementById('message'), options).defaultPrevented).toBe(false);
        }
        expect(click(document.getElementById('tab')).defaultPrevented).toBe(false);
        expect(click(document.getElementById('file')).defaultPrevented).toBe(false);
    });

    it('opens the page itself when the server fails', async () => {
        server.handler = () => html('Error', {status: 500});

        click(document.getElementById('message'));
        await settle();

        expect(assign).toHaveBeenCalledWith('https://site.test/admin/contacts/7');
    });

    it('goes where the server sent the request, to sign in for instance', async () => {
        server.handler = () => html('<form>Sign in</form>', {url: '/login'});

        click(document.getElementById('message'));
        await settle();

        expect(assign).toHaveBeenCalledWith('https://site.test/login');
        expect(panel('messages').textContent).not.toContain('Sign in');
    });

    it('shows the last page asked for when an earlier answer comes late', async () => {
        let late;
        server.handler = request => request.url.endsWith('/7')
            ? new Promise(resolve => { late = () => resolve(html('<p>Seven</p>')); })
            : html('<p>Eight</p>');

        click(document.getElementById('message'));
        document.getElementById('message').href = '/admin/contacts/8';
        click(document.getElementById('message'));
        await settle();
        late();
        await settle();

        expect(panel('messages').textContent).toContain('Eight');
        expect(assign).not.toHaveBeenCalled();
        document.getElementById('message').href = '/admin/contacts/7';
    });

    it('is emptied once it is closed, and its request stopped', async () => {
        server.handler = () => new Promise(() => {});
        click(document.getElementById('message'));

        panel('messages').dispatchEvent(new Event('hidden.bs.offcanvas'));

        expect(panel('messages').childElementCount).toBe(0);
        expect(fetch.mock.calls.at(-1)[1].signal.aborted).toBe(true);
    });
});
