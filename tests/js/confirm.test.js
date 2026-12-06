import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';

// The dialog of Bootstrap opens and closes at once: what is tested is what the page asks and sends.
vi.mock('bootstrap', () => ({
    Modal: class {
        constructor(element) {
            this.element = element;
        }

        show() {
            this.element.dispatchEvent(new Event('shown.bs.modal'));
        }

        hide() {
            this.element.dispatchEvent(new Event('hidden.bs.modal'));
        }
    },
}));

const dialog = () => document.querySelector('[data-confirm-dialog]');
const accept = () => dialog().querySelector('[data-confirm-accept]');
const cancel = () => dialog().dispatchEvent(new Event('hidden.bs.modal'));

// What reaches the server: a form whose submit nobody held back.
let sent = [];
document.addEventListener('submit', event => {
    if (!event.defaultPrevented) {
        sent.push(Object.fromEntries(new FormData(event.target, event.submitter)));
    }
    event.preventDefault();
});

beforeAll(async () => {
    document.body.innerHTML = `
        <div data-confirm-dialog data-default-button="Confirm">
            <h2 data-confirm-title></h2>
            <p data-confirm-text hidden></p>
            <form id="site-confirm-fields" data-confirm-fields hidden></form>
            <button type="button" data-confirm-cancel>Cancel</button>
            <button type="button" data-confirm-accept></button>
        </div>
        <form id="delete" method="post" action="/comments/1/delete" data-confirm="Delete this comment?"
              data-confirm-text="It cannot be undone." data-confirm-button="Delete">
            <input type="hidden" name="csrf_token" value="token">
            <button type="submit" name="mode" value="soft">Delete</button>
        </form>
        <template id="period">
            <select name="period"><option value="7">A week</option><option value="30">A month</option></select>
        </template>
        <a href="/topic/1/clear" id="clear-link" data-confirm-form="clear">Clear</a>
        <form id="clear" method="post" action="/topic/1/clear" data-confirm="Clear the topic?"
              data-confirm-fields="period" data-confirm-tone="primary">
            <input type="hidden" name="csrf_token" value="token">
        </form>
    `;
    await import('../../themes/default/src/js/confirm.js');
});

beforeEach(() => {
    sent = [];
});

describe('a form that asks before it is sent', () => {
    it('shows its question in the dialog and holds the form back', () => {
        const form = document.getElementById('delete');
        form.requestSubmit(form.querySelector('button'));

        expect(dialog().querySelector('[data-confirm-title]').textContent).toBe('Delete this comment?');
        expect(dialog().querySelector('[data-confirm-text]').textContent).toBe('It cannot be undone.');
        expect(dialog().querySelector('[data-confirm-text]').hidden).toBe(false);
        expect(accept().textContent).toBe('Delete');
        expect(accept().className).toBe('btn btn-danger');
        expect(sent).toEqual([]);

        cancel();
    });

    it('is sent with the button pressed and the answer once the user goes ahead', async () => {
        const form = document.getElementById('delete');
        form.requestSubmit(form.querySelector('button'));
        accept().click();

        await vi.waitFor(() => expect(sent).toHaveLength(1));
        expect(sent[0]).toEqual({csrf_token: 'token', mode: 'soft', confirmed: '1'});
    });

    it('is not sent when the dialog is closed, and keeps no answer of an earlier question', async () => {
        const form = document.getElementById('delete');
        form.requestSubmit(form.querySelector('button'));
        cancel();
        await Promise.resolve();

        expect(sent).toEqual([]);
        expect(form.querySelector('input[name="confirmed"]')).toBeNull();
    });

    it('sends the values chosen in the dialog with the answer', async () => {
        document.getElementById('clear').requestSubmit();
        const select = dialog().querySelector('[data-confirm-fields] select');
        expect(dialog().querySelector('[data-confirm-fields]').hidden).toBe(false);
        expect(accept().className).toBe('btn btn-primary');
        select.value = '30';
        accept().click();

        await vi.waitFor(() => expect(sent).toHaveLength(1));
        expect(sent[0]).toEqual({csrf_token: 'token', period: '30', confirmed: '1'});
    });
});

describe('a link to a form that stands elsewhere', () => {
    it('opens the dialog of that form instead of its page, and gives the focus back to itself', async () => {
        const link = document.getElementById('clear-link');
        const focus = vi.spyOn(link, 'focus');
        const click = new MouseEvent('click', {bubbles: true, cancelable: true});
        link.dispatchEvent(click);

        expect(click.defaultPrevented).toBe(true);
        expect(dialog().querySelector('[data-confirm-title]').textContent).toBe('Clear the topic?');

        cancel();
        await vi.waitFor(() => expect(focus).toHaveBeenCalled());
        expect(sent).toEqual([]);
    });
});
