import { beforeEach, describe, expect, it, vi } from 'vitest';
import { settle } from './support/server.js';

// The editors of the rows are not what is tested: the calls the rows make to them are recorded.
const editors = vi.hoisted(() => ({
    initializeAdminEditors: null,
    removeAdminEditors: null,
    labelAdminEditors: null,
    focusAdminEditor: null,
    setAdminEditorValue: null,
}));
vi.mock('../../themes/default/src/admin/js/editor.ts', () => ({
    initializeAdminEditors: (...args) => editors.initializeAdminEditors(...args),
    removeAdminEditors: (...args) => editors.removeAdminEditors(...args),
    labelAdminEditors: (...args) => editors.labelAdminEditors(...args),
    focusAdminEditor: (...args) => editors.focusAdminEditor(...args),
    setAdminEditorValue: (...args) => editors.setAdminEditorValue(...args),
}));

/** One row (collections admin/components/repeated-row.twig with repeat-actions.twig). */
const row = (id, value) => `
    <div data-repeat-row>
        <span data-repeat-number></span>
        <label for="${id}">Value <span data-repeat-number></span></label>
        <input type="text" name="tags[]" id="${id}" aria-describedby="${id}-help" value="${value}">
        <div data-file-widget></div>
        <button type="button" data-repeat-op="up">Up</button>
        <button type="button" data-repeat-op="down">Down</button>
        <button type="button" data-repeat-op="remove">Remove</button>
    </div>`;

/** The rows of a multiple value (repeated-values.twig). */
const markup = (values, limit) => `
    <form id="form">
        <fieldset data-collection-repeat data-key="tags" data-limit="${limit}" data-limit-message="Too many"
                  data-error-message="Could not change" data-changed-message="Changed">
            <legend> Tags <span>*</span></legend>
            <div data-repeat-rows>${values.map((value, index) => row(`f_tags_${index}`, value)).join('')}</div>
            <button type="button" data-repeat-op="add">Add value</button>
            <p data-repeat-status></p>
            <template data-repeat-template>${row('f_tags___INDEX__', '')}</template>
        </fieldset>
        <button type="button" id="elsewhere">Elsewhere</button>
    </form>`;

let changes;

async function load(values = ['a', 'b', 'c'], limit = 5) {
    vi.resetModules();
    document.body.innerHTML = markup(values, limit);
    changes = 0;
    document.querySelector('[data-collection-repeat]').addEventListener('collection:values-changed', () => changes++);
    await import('../../themes/default/src/admin/js/collection-repeated-values.js');
}

const root = () => document.querySelector('[data-collection-repeat]');
const rows = () => [...document.querySelectorAll('[data-repeat-rows] > [data-repeat-row]')];
const values = () => rows().map(item => item.querySelector('input').value);
const op = (index, operation) => rows()[index].querySelector(`[data-repeat-op="${operation}"]`);
const add = () => root().querySelector(':scope > [data-repeat-op="add"]');
const status = () => root().querySelector('[data-repeat-status]').textContent;

beforeEach(() => {
    editors.initializeAdminEditors = vi.fn(async () => []);
    editors.removeAdminEditors = vi.fn(async () => true);
    editors.labelAdminEditors = vi.fn();
    editors.focusAdminEditor = vi.fn(() => false);
    editors.setAdminEditorValue = vi.fn();
});

describe('the rows of a multiple value', () => {
    it('are numbered, their buttons naming what they do to which row', async () => {
        await load();

        expect(rows().map(item => item.querySelector('[data-repeat-number]').textContent)).toEqual(['1', '2', '3']);
        expect([...rows()[1].querySelectorAll('[data-repeat-op]')].map(button => button.value)).toEqual(['tags:up:1', 'tags:down:1', 'tags:remove:1']);
        expect(op(0, 'up').disabled).toBe(true);
        expect(op(0, 'down').disabled).toBe(false);
        expect(op(2, 'down').disabled).toBe(true);
        expect(rows().map(item => item.querySelector('[data-file-widget]').dataset.index)).toEqual(['0', '1', '2']);
        expect(editors.labelAdminEditors).toHaveBeenCalledWith(rows()[1], 'Tags * 2');
        expect(add().disabled).toBe(false);
        expect(changes).toBe(1);
    });

    it('take no more at their limit', async () => {
        await load(['a', 'b'], 2);

        expect(add().disabled).toBe(true);
    });

    it('get a new one, empty, with ids of its own, the caret in it', async () => {
        await load();

        add().click();
        await settle();

        expect(values()).toEqual(['a', 'b', 'c', '']);
        const input = rows()[3].querySelector('input');
        expect(input.id).toBe('f_tags_new1');
        expect(input.getAttribute('aria-describedby')).toBe('f_tags_new1-help');
        expect(rows()[3].querySelector('label').htmlFor).toBe('f_tags_new1');
        expect(document.activeElement).toBe(input);
        expect(editors.initializeAdminEditors).toHaveBeenCalledWith(rows()[3]);
        expect(op(2, 'down').disabled).toBe(false);
        expect(status()).toBe('Changed');
        expect(changes).toBe(2);

        add().click();
        await settle();
        expect(rows()[4].querySelector('input').id).toBe('f_tags_new2');
        expect(add().disabled).toBe(true);
    });

    it('give the caret to the editor of a new row once it is ready, unless it went elsewhere', async () => {
        await load();
        let ready;
        editors.initializeAdminEditors = vi.fn(() => new Promise(resolve => { ready = resolve; }));

        add().click();
        await settle();
        ready([]);
        await settle();
        expect(editors.focusAdminEditor).toHaveBeenCalledWith(rows()[3]);

        editors.focusAdminEditor.mockClear();
        add().click();
        await settle();
        document.getElementById('elsewhere').focus();
        ready([]);
        await settle();
        expect(editors.focusAdminEditor).not.toHaveBeenCalled();
    });

    it('say when the limit was reached meanwhile', async () => {
        await load(['a', 'b'], 5);
        root().dataset.limit = '2';

        add().click();
        await settle();

        expect(rows()).toHaveLength(2);
        expect(status()).toBe('Too many');
    });

    it('lose one, the caret given to the row that took its place', async () => {
        await load();

        op(1, 'remove').click();
        await settle();

        expect(editors.removeAdminEditors).toHaveBeenCalled();
        expect(values()).toEqual(['a', 'c']);
        expect(document.activeElement).toBe(rows()[1].querySelector('input'));
        expect(op(1, 'remove').value).toBe('tags:remove:1');
        expect(status()).toBe('Changed');
    });

    it('give the caret to the row before when the last goes, and to the button when none is left', async () => {
        await load(['a', 'b']);

        op(1, 'remove').click();
        await settle();
        expect(document.activeElement).toBe(rows()[0].querySelector('input'));

        op(0, 'remove').click();
        await settle();
        expect(document.activeElement).toBe(add());
    });

    it('give the caret to the editor of the row when it has one', async () => {
        await load();
        editors.focusAdminEditor = vi.fn(() => true);

        op(0, 'remove').click();
        await settle();

        expect(editors.focusAdminEditor).toHaveBeenCalledWith(rows()[0]);
        expect(document.activeElement).not.toBe(rows()[0].querySelector('input'));
    });

    it('keep a row whose editor will not go', async () => {
        await load();
        editors.removeAdminEditors = vi.fn(async () => false);

        op(1, 'remove').click();
        await settle();

        expect(values()).toEqual(['a', 'b', 'c']);
        expect(status()).toBe('');
    });

    it('keep a row whose file uploads, saying so', async () => {
        await load();
        root().insertAdjacentHTML('afterbegin', '');
        const field = document.createElement('div');
        field.setAttribute('data-file-field', '');
        field.dataset.uploading = 'Still uploading';
        root().before(field);
        field.append(root());
        rows()[1].querySelector('[data-file-widget]').setAttribute('aria-busy', 'true');

        op(1, 'remove').click();
        await settle();

        expect(values()).toEqual(['a', 'b', 'c']);
        expect(status()).toBe('Still uploading');
        expect(editors.removeAdminEditors).not.toHaveBeenCalled();
    });

    it('move up and down, the caret kept on the button', async () => {
        await load();

        op(2, 'up').click();
        await settle();
        expect(values()).toEqual(['a', 'c', 'b']);
        expect(document.activeElement).toBe(op(1, 'up'));
        expect(op(1, 'up').value).toBe('tags:up:1');

        op(0, 'down').click();
        await settle();
        expect(values()).toEqual(['c', 'a', 'b']);
        expect(document.activeElement).toBe(op(1, 'down'));
    });

    it('do nothing on a disabled button', async () => {
        await load();
        const event = new MouseEvent('click', {bubbles: true, cancelable: true});
        Object.defineProperty(event, 'target', {value: op(0, 'up')});

        root().dispatchEvent(event);
        await settle();

        expect(event.defaultPrevented).toBe(true);
        expect(values()).toEqual(['a', 'b', 'c']);
        expect(status()).toBe('');
    });

    it('change one thing at a time', async () => {
        await load();
        let release;
        editors.removeAdminEditors = vi.fn(() => new Promise(resolve => { release = resolve; }));

        op(0, 'remove').click();
        op(2, 'up').click();
        release(true);
        await settle();

        expect(values()).toEqual(['b', 'c']);
    });

    it('say when a change failed', async () => {
        await load();
        const error = vi.spyOn(console, 'error').mockImplementation(() => {});
        editors.removeAdminEditors = vi.fn(async () => { throw new Error('Broken'); });

        op(0, 'remove').click();
        await settle();

        expect(status()).toBe('Could not change');
        expect(error).toHaveBeenCalled();

        op(0, 'down').click();
        await settle();
        expect(values()).toEqual(['b', 'a', 'c']);
    });

    it('are numbered again when the page asks', async () => {
        await load();
        rows()[0].before(rows()[2]);

        root().dispatchEvent(new Event('collection:refresh'));

        expect(op(0, 'up').disabled).toBe(true);
        expect(op(0, 'remove').value).toBe('tags:remove:0');
    });

    it('leave alone the buttons of rows nested in them', async () => {
        await load();
        rows()[0].insertAdjacentHTML('beforeend', '<div data-collection-repeat><button type="button" data-repeat-op="add" id="inner">Add</button></div>');
        const event = new MouseEvent('click', {bubbles: true, cancelable: true});

        document.getElementById('inner').dispatchEvent(event);
        await settle();

        expect(event.defaultPrevented).toBe(false);
        expect(rows()).toHaveLength(3);
    });
});
