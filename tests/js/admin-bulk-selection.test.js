import { afterEach, describe, expect, it, vi } from 'vitest';

/** A row of the list of items (collections admin/components/items-table.twig). */
const row = id => `<tr><td><input type="checkbox" name="ids[]" value="${id}" form="collection-bulk-form"></td><td>Item ${id}</td></tr>`;

/** The page of the items: the form of the bulk actions, the table, and the bar under it (items.twig). */
const markup = (ids, limit = 100) => `
    <div data-live-list id="list">
        <div data-live-list-region>
            <form method="post" action="/admin/bulk" id="collection-bulk-form" class="d-flex" data-bulk-form>
                <select name="bulk_action"><option value="publish">Publish</option><option value="move">Move</option><option value="delete">Delete</option></select>
                <select name="target_section"><option value="0">None</option><option value="4">Four</option></select>
            </form>
            <table>
                <thead><tr><th><input type="checkbox" data-bulk-all hidden><span data-bulk-all-label>Select records</span></th></tr></thead>
                <tbody>${ids.map(row).join('')}</tbody>
            </table>
        </div>
        <div data-bulk-bar data-limit="${limit}" data-count-label="Selected: %d" data-hidden-label="%d not shown" data-limit-label="At most %d." hidden>
            <span data-bulk-count></span>
            <button type="button" data-bulk-action="publish">Publish</button>
            <button type="button" class="dropdown-toggle">Move to</button>
            <button type="button" data-bulk-action="move" data-bulk-target="4">Four</button>
            <button type="button" data-bulk-action="delete">Delete</button>
            <button type="button" data-bulk-clear>Clear</button>
            <span data-bulk-limit hidden></span>
        </div>
    </div>`;

async function load(ids = [1, 2, 3], limit = 100) {
    vi.resetModules();
    document.body.innerHTML = markup(ids, limit);
    await import('../../themes/default/src/admin/js/bulk-selection.ts');
}

const bar = () => document.querySelector('[data-bulk-bar]');
const all = () => document.querySelector('[data-bulk-all]');
const box = id => document.querySelector(`input[name="ids[]"][value="${id}"]`);
const count = () => document.querySelector('[data-bulk-count]').textContent;
const form = () => document.querySelector('[data-bulk-form]');

function tick(input, checked = !input.checked) {
    input.checked = checked;
    input.dispatchEvent(new Event('change', {bubbles: true}));
}

/** The page the live list draws next: other rows in its place. */
function redraw(ids) {
    document.querySelector('tbody').innerHTML = ids.map(row).join('');
    document.getElementById('list').dispatchEvent(new CustomEvent('live-list:update', {bubbles: true, detail: {form: null}}));
}

let listening = new AbortController();

/** What the form sends, noted at the window and kept from loading a page. */
function sent() {
    const submits = [];
    window.addEventListener('submit', event => {
        submits.push([...new FormData(event.target).entries()]);
        event.preventDefault();
    }, {signal: listening.signal});

    return submits;
}

afterEach(() => {
    listening.abort();
    listening = new AbortController();
});

describe('the selection of the items', () => {
    it('starts empty, the box of the page shown and the form above hidden', async () => {
        await load();

        expect(bar().hidden).toBe(true);
        expect(all().hidden).toBe(false);
        expect(all().checked).toBe(false);
        expect(document.querySelector('[data-bulk-all-label]').hidden).toBe(true);
        expect(form().classList.contains('d-none')).toBe(true);
    });

    it('shows the bar with the count once a record is chosen, the row marked', async () => {
        await load();

        tick(box(2));

        expect(bar().hidden).toBe(false);
        expect(count()).toBe('Selected: 1');
        expect(box(2).closest('tr').classList.contains('table-active')).toBe(true);
        expect(box(1).closest('tr').classList.contains('table-active')).toBe(false);
        expect(all().indeterminate).toBe(true);
        expect(all().checked).toBe(false);
    });

    it('takes the whole page by the box in the head, and lets it go', async () => {
        await load();

        tick(all(), true);

        expect([1, 2, 3].map(id => box(id).checked)).toEqual([true, true, true]);
        expect(all().checked).toBe(true);
        expect(all().indeterminate).toBe(false);
        expect(count()).toBe('Selected: 3');

        tick(all(), false);

        expect(bar().hidden).toBe(true);
        expect(box(1).checked).toBe(false);
    });

    it('lets a record go', async () => {
        await load();
        tick(box(1));

        tick(box(1));

        expect(bar().hidden).toBe(true);
    });

    it('survives another page of the list, counting the records not shown', async () => {
        await load();
        tick(box(1));
        tick(box(2));

        redraw([2, 4]);

        expect(box(2).checked).toBe(true);
        expect(box(4).checked).toBe(false);
        expect(count()).toBe('Selected: 2 (1 not shown)');

        redraw([1, 2, 3]);

        expect(box(1).checked).toBe(true);
        expect(count()).toBe('Selected: 2');
    });

    it('hides the box of the page when the page has no records', async () => {
        await load();

        redraw([]);

        expect(all().hidden).toBe(true);
        expect(all().checked).toBe(false);
    });

    it('is not touched by another field of the list', async () => {
        await load();
        document.querySelector('[data-bulk-form] select').dispatchEvent(new Event('change', {bubbles: true}));

        expect(bar().hidden).toBe(true);
    });

    it('offers nothing to be done over its limit, and says so', async () => {
        await load([1, 2, 3], 2);
        const limit = document.querySelector('[data-bulk-limit]');

        tick(all(), true);

        expect(limit.hidden).toBe(false);
        expect(limit.textContent).toBe('At most 2.');
        expect([...bar().querySelectorAll('[data-bulk-action], .dropdown-toggle')].every(button => button.disabled)).toBe(true);

        tick(box(3));

        expect(limit.hidden).toBe(true);
        expect(bar().querySelector('[data-bulk-action]').disabled).toBe(false);
    });

    it('is cleared by its button', async () => {
        await load();
        tick(all(), true);

        bar().querySelector('[data-bulk-clear]').click();

        expect(bar().hidden).toBe(true);
        expect(box(1).checked).toBe(false);
    });
});

describe('an action on the selection', () => {
    it('sends the records chosen, those of other pages too, to be confirmed in a dialog', async () => {
        await load();
        const submits = sent();
        tick(box(1));
        redraw([2, 3]);
        tick(box(3));

        bar().querySelector('[data-bulk-action="delete"]').click();

        expect(submits).toHaveLength(1);
        expect(submits[0].filter(([name]) => name !== 'ids[]')).toEqual([['bulk_action', 'delete'], ['target_section', '0']]);
        expect(submits[0].filter(([name]) => name === 'ids[]').map(([, id]) => id).sort()).toEqual(['1', '3']);
        expect(form().hasAttribute('data-admin-modal')).toBe(true);
    });

    it('names the section to move to, and carries no record twice when sent again', async () => {
        await load();
        const submits = sent();
        tick(box(1));
        redraw([2]);

        bar().querySelector('[data-bulk-action="move"]').click();
        bar().querySelector('[data-bulk-action="move"]').click();

        expect(submits[1]).toEqual([['bulk_action', 'move'], ['target_section', '4'], ['ids[]', '1']]);
    });

    it('is not sent while it is disabled', async () => {
        await load([1, 2, 3], 1);
        const submits = sent();
        tick(all(), true);

        bar().querySelector('[data-bulk-action="publish"]').click();

        expect(submits).toEqual([]);
    });
});

describe('a list without the bar', () => {
    it('is left alone', async () => {
        vi.resetModules();
        document.body.innerHTML = '<div data-live-list><input type="checkbox" name="ids[]" value="1" form="collection-bulk-form"></div>';

        await import('../../themes/default/src/admin/js/bulk-selection.ts');
        tick(box(1));

        expect(box(1).closest('tr')).toBeNull();
    });
});

describe('a list whose form has another name', () => {
    it('takes the boxes that belong to that form', async () => {
        vi.resetModules();
        document.body.innerHTML = markup([1, 2]).replaceAll('collection-bulk-form', 'downloads-bulk-form');
        await import('../../themes/default/src/admin/js/bulk-selection.ts');

        tick(all(), true);

        expect(count()).toBe('Selected: 2');
        expect(box(1).checked).toBe(true);
        expect(box(2).closest('tr').classList.contains('table-active')).toBe(true);
    });
});

describe('a click on a row', () => {
    const cell = id => box(id).closest('tr').querySelectorAll('td')[1];

    it('ticks its box and unticks it on the next click', async () => {
        await load();

        cell(2).click();
        expect(box(2).checked).toBe(true);
        expect(count()).toBe('Selected: 1');
        expect(bar().hidden).toBe(false);

        cell(2).click();
        expect(box(2).checked).toBe(false);
        expect(bar().hidden).toBe(true);
    });

    it('leaves a link, a button and the box itself to themselves', async () => {
        await load();
        cell(1).innerHTML = '<a href="#open">Item 1</a> <button type="button">Menu</button>';

        cell(1).querySelector('a').click();
        cell(1).querySelector('button').click();
        expect(box(1).checked).toBe(false);

        box(1).click();
        expect(box(1).checked).toBe(true);
        expect(count()).toBe('Selected: 1');
    });

    it('is not a choice while text is picked out of the row', async () => {
        await load();
        const range = document.createRange();
        range.selectNodeContents(cell(3));
        window.getSelection().addRange(range);

        cell(3).click();
        window.getSelection().removeAllRanges();

        expect(box(3).checked).toBe(false);
    });
});
