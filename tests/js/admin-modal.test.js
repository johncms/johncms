import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { fakeServer, html, settle } from './support/server.js';

// The dialog of Bootstrap is not what is tested: what it is asked is recorded.
const modal = vi.hoisted(() => ({show: vi.fn()}));
vi.mock('bootstrap', () => ({Modal: {getOrCreateInstance: () => modal}}));

let server;
let assign;

const dialog = () => document.querySelector('#admin-modal .modal-dialog');

function click(element, options = {}) {
    const event = new MouseEvent('click', {bubbles: true, cancelable: true, button: 0, ...options});
    element.dispatchEvent(event);

    return event;
}

/** Sends the form as the browser does on a click of its button, which happy-dom carries out. */
function press(button) {
    button.click();
}

// The dialog of the layout (admin/layouts/default.twig), and what opens it: a link, a button
// that names its address, a form and a button of a form.
beforeAll(async () => {
    document.body.innerHTML = `
        <a id="link" href="/admin/users/7/delete" data-admin-modal>Delete</a>
        <button type="button" id="button" data-admin-modal="/admin/users/8/ban">Ban</button>
        <form id="form" action="/admin/users/9/edit" method="post" data-admin-modal>
            <input name="name" value="Maria"><button type="submit" name="save" value="1" id="save">Save</button>
        </form>
        <form id="list" action="/admin/users" method="post">
            <input type="checkbox" name="ids[]" value="1" checked>
            <button type="submit" id="plain">Plain</button>
            <button type="submit" name="action" value="delete" formaction="/admin/users/delete" data-admin-modal id="bulk">Delete chosen</button>
        </form>
        <div class="modal" id="admin-modal"><div class="modal-dialog"></div>
            <template data-admin-modal-loading><div>Loading</div></template></div>`;
    await import('../../themes/default/src/admin/js/modal.js');
});

beforeEach(() => {
    vi.clearAllMocks();
    server = fakeServer(request => html(`<div class="modal-content">Dialog of ${new URL(request.url).pathname}<input name="reason" autofocus></div>`));
    assign = vi.spyOn(window.location, 'assign').mockImplementation(() => {});
});

describe('a link to a dialog', () => {
    it('opens it with a spinner, then its contents, the caret in the field that asks for it', async () => {
        expect(click(document.getElementById('link')).defaultPrevented).toBe(true);
        expect(dialog().textContent.trim()).toBe('Loading');
        expect(modal.show).toHaveBeenCalledWith(document.getElementById('link'));
        await settle();

        expect(server.requests[0].url).toBe('https://site.test/admin/users/7/delete');
        expect(server.requests[0].headers.get('X-Requested-With')).toBe('XMLHttpRequest');
        expect(dialog().textContent).toContain('Dialog of /admin/users/7/delete');
        expect(document.activeElement).toBe(dialog().querySelector('[autofocus]'));
    });

    it('may be a button that names the address', async () => {
        click(document.getElementById('button'));
        await settle();

        expect(dialog().textContent).toContain('Dialog of /admin/users/8/ban');
    });

    it('opens the page itself when the server fails', async () => {
        server.handler = () => html('Error', {status: 500});

        click(document.getElementById('link'));
        await settle();

        expect(assign).toHaveBeenCalledWith('/admin/users/7/delete');
    });

    it('leaves a click with a modifier to the browser', () => {
        const link = document.getElementById('link');
        // Kept from following the link, which happy-dom would load.
        link.addEventListener('click', event => event.preventDefault(), {once: true});

        click(link, {ctrlKey: true});

        expect(modal.show).not.toHaveBeenCalled();
        expect(server.requests).toHaveLength(0);
    });

    it('shows the last dialog asked for when an earlier answer comes late', async () => {
        let late;
        server.handler = request => request.url.endsWith('/delete')
            ? new Promise(resolve => { late = () => resolve(html('<p>Late</p>')); })
            : html('<p>Ban</p>');

        click(document.getElementById('link'));
        click(document.getElementById('button'));
        await settle();
        late();
        await settle();

        expect(dialog().textContent).toContain('Ban');
        expect(assign).not.toHaveBeenCalled();
    });

    it('is emptied once closed, and its request stopped', () => {
        server.handler = () => new Promise(() => {});
        click(document.getElementById('link'));

        document.getElementById('admin-modal').dispatchEvent(new Event('hidden.bs.modal'));

        expect(dialog().childElementCount).toBe(0);
        expect(fetch.mock.calls.at(-1)[1].signal.aborted).toBe(true);
    });
});

describe('a form sent to a dialog', () => {
    it('is posted, the button pressed with it, and answered in the dialog', async () => {
        const form = document.getElementById('form');
        press(document.getElementById('save'));
        await settle();

        const request = server.requests[0];
        expect([request.method, request.url]).toEqual(['POST', 'https://site.test/admin/users/9/edit']);
        expect([request.body.get('name'), request.body.get('save')]).toEqual(['Maria', '1']);
        expect(dialog().textContent).toContain('Dialog of /admin/users/9/edit');
        // The dialog answers the form once; sent again, it goes as a page.
        expect(form.hasAttribute('data-admin-modal')).toBe(false);
    });

    it('may be one button of a form, sent to its own address', async () => {
        press(document.getElementById('bulk'));
        await settle();

        const request = server.requests[0];
        expect(request.url).toBe('https://site.test/admin/users/delete');
        expect([request.body.get('action'), request.body.getAll('ids[]')]).toEqual(['delete', ['1']]);
        expect(modal.show).toHaveBeenCalledWith(document.getElementById('bulk'));
    });

    it('is sent as a page, with the button pressed, when the server fails', async () => {
        server.handler = () => html('Error', {status: 500});
        const sent = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => {});

        press(document.getElementById('bulk'));
        await settle();

        const form = document.getElementById('list');
        expect(sent).toHaveBeenCalled();
        expect(sent.mock.contexts[0]).toBe(form);
        expect(form.querySelector('input[type="hidden"][name="action"]').value).toBe('delete');
    });

    it('is left alone when nothing asks for a dialog', () => {
        let prevented = null;
        window.addEventListener('submit', event => {
            prevented = event.defaultPrevented;
            event.preventDefault();
        }, {once: true});

        press(document.getElementById('plain'));

        expect(prevented).toBe(false);
        expect(server.requests).toHaveLength(0);
    });
});
