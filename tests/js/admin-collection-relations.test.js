import { describe, expect, it, vi } from 'vitest';
import { fakeServer, html, json, settle } from './support/server.js';

const known = [{code: '1', label: 'Alpha'}, {code: '2', label: 'Beta'}];

/** A relation field of an item (collections admin/components/item-field.twig). */
const markup = ({multiple, values, available = true, limit = 3}) => `
    <form id="form">
        <div data-collection-relation data-source="/admin/related" data-error="Could not load" data-options='${JSON.stringify(known)}'
             data-target="Books" data-multiple="${multiple ? '1' : '0'}" data-limit="${limit}" data-name="related"
             data-available="${available ? '1' : '0'}" data-limit-error="Too many">
            <div data-relation-picker data-relation-target="No access" data-relation-context="Search in %s" data-relation-no-records="None"
                 data-relation-more="More" data-relation-loading="Wait" data-relation-invalid="Invalid" data-relation-unavailable="Unavailable"
                 data-relation-count-label="%d" data-relation-count-limit="%d of %d" data-relation-up="Up" data-relation-down="Down"
                 data-relation-remove="Remove" data-empty="Nothing">
                <label for="q">Related</label>
                <template data-relation-icon="up"><i></i></template><template data-relation-icon="down"><i></i></template>
                <template data-relation-icon="remove"><i></i></template><template data-relation-icon="check"><i></i></template>
                <div data-relation-control>
                    <div class="input-group"><input type="search" id="q" data-relation-input><button type="button" data-relation-clear hidden>Clear</button></div>
                    <div data-relation-popup hidden>
                        <div id="q-results" data-relation-results hidden></div>
                        <div data-relation-footer hidden><span data-relation-count></span><button type="button" data-relation-done>Done</button></div>
                    </div>
                </div>
                <p id="q-status" data-relation-status></p>
                <p id="q-warning" data-relation-warning hidden></p>
                <ul data-relation-selected hidden></ul>
            </div>
            <div data-relation-values hidden>
                ${multiple ? values.map(value => `<input type="hidden" name="related[]" value="${value}">`).join('') : `<input type="hidden" name="related" value="${values[0] ?? ''}">`}
            </div>
        </div>
    </form>`;

async function load({multiple = false, values = [], available = true, limit = 3, answer = () => json({options: [{code: '3', label: 'Gamma'}]})} = {}) {
    vi.resetModules();
    const server = fakeServer(answer);
    document.body.innerHTML = markup({multiple, values, available, limit});
    await import('../../themes/default/src/admin/js/collection-relations.js');

    return server;
}

const input = () => document.getElementById('q');
const status = () => document.getElementById('q-status');
const posted = () => [...new FormData(document.getElementById('form')).entries()];
const result = index => document.querySelectorAll('[data-relation-results] button')[index];

async function open() {
    input().focus();
    await settle();
}

describe('a relation field', () => {
    it('shows the record chosen by its name', async () => {
        await load({values: ['2']});

        expect(input().value).toBe('Beta');
        expect(input().placeholder).toBe('Search in Books');
    });

    it('searches the target collection for what is typed', async () => {
        const server = await load();

        await open();

        expect(server.requests[0].url).toBe('https://site.test/admin/related?q=');
        expect(server.requests[0].headers.get('X-Requested-With')).toBe('XMLHttpRequest');
        expect([...document.querySelectorAll('[data-relation-results] span.d-block')].map(item => item.textContent)).toEqual(['Gamma']);
    });

    it('is disabled, saying why, without access to the target', async () => {
        const server = await load({available: false});

        await open();

        expect(input().disabled).toBe(true);
        expect(input().placeholder).toBe('No access');
        expect(server.requests).toHaveLength(0);
    });

    it('posts the record chosen as its one value', async () => {
        await load({values: ['1']});
        await open();

        result(0).click();
        await settle();

        expect(posted()).toEqual([['related', '3']]);
        expect(input().value).toBe('Gamma');
    });

    it('posts an empty value once cleared', async () => {
        await load({values: ['1']});

        document.querySelector('[data-relation-clear]').click();
        await settle();

        expect(posted()).toEqual([['related', '']]);
    });

    it('posts the records chosen, in their order, keeping the names of those no longer found', async () => {
        await load({multiple: true, values: ['2']});
        await open();

        result(0).click();
        await settle();

        expect(posted()).toEqual([['related[]', '2'], ['related[]', '3']]);
        expect([...document.querySelectorAll('[data-relation-selected] li > span')].map(item => item.textContent)).toEqual(['Beta', 'Gamma']);
        expect(document.querySelector('[data-relation-selected] li > span.text-danger')).toBeNull();
        expect(input().validationMessage).toBe('');
    });

    it('takes no more records than the field allows, and says so', async () => {
        await load({multiple: true, values: ['1', '2'], limit: 2});
        await open();

        result(0).click();
        await settle();

        expect(posted()).toEqual([['related[]', '1'], ['related[]', '2']]);
        expect(status().textContent).toBe('Too many');
    });

    it('says when the search failed', async () => {
        await load({answer: () => html('Error', {status: 500})});

        await open();

        expect(status().textContent).toBe('Could not load');
    });

    it('says the same of an answer it cannot read', async () => {
        await load({answer: () => json({options: [{code: 3, label: 'Gamma'}]})});

        await open();

        expect(status().textContent).toBe('Could not load');
    });

    it('keeps the last search alone', async () => {
        const answers = [];
        await load({answer: () => new Promise(resolve => answers.push(resolve))});

        await open();
        input().value = 'Ga';
        input().dispatchEvent(new KeyboardEvent('keydown', {key: 'Enter'}));
        await settle();

        expect(fetch.mock.calls[0][1].signal.aborted).toBe(true);
        answers[1](json({options: [{code: '3', label: 'Gamma'}]}));
        await settle();
        expect(status().textContent).toBe('');
        expect(document.querySelectorAll('[data-relation-results] button')).toHaveLength(1);
    });

    it('stops its search when the results close', async () => {
        await load({answer: () => new Promise(() => {})});
        await open();

        input().dispatchEvent(new KeyboardEvent('keydown', {key: 'Escape'}));

        expect(fetch.mock.calls[0][1].signal.aborted).toBe(true);
    });
});
