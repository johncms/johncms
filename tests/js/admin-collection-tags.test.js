import { afterEach, describe, expect, it, vi } from 'vitest';
import { fakeServer, html, json, settle } from './support/server.js';

/** A field of tags of an item (collections admin/components/item-field.twig). */
const markup = (value, invalid = false) => `
    <form id="form">
        <label for="f_tags">Tags</label>
        <div data-collection-tags data-source="/admin/tags" data-add-label="Add tag" data-remove-label="Remove tag"
             data-placeholder="Enter a tag" data-error="No suggestions">
            <textarea name="tags" class="form-control${invalid ? ' is-invalid' : ''}" id="f_tags">${value}</textarea>
            <div class="form-text">One value per line</div>
        </div>
    </form>`;

async function load(value = '', {invalid = false, answer = () => json({tags: []})} = {}) {
    vi.resetModules();
    const server = fakeServer(answer);
    document.body.innerHTML = markup(value, invalid);
    await import('../../themes/default/src/admin/js/collection-tags.ts');

    return server;
}

const textarea = () => document.querySelector('textarea');
const input = () => document.querySelector('[data-collection-tags] input');
const chips = () => [...document.querySelectorAll('[data-collection-tags] .d-flex button')].map(button => button.textContent);
const addButton = () => document.querySelector('[data-collection-tags] .input-group button');
const status = () => document.querySelector('[data-collection-tags] [role="status"]');

function type(value) {
    input().value = value;
    input().dispatchEvent(new Event('input', {bubbles: true}));
}

afterEach(() => {
    vi.useRealTimers();
});

describe('the tags of an item', () => {
    it('are shown as chips, once each and in small letters, the field they live in hidden', async () => {
        await load('News\n  big   news \nnews\n\nSport');

        expect(chips()).toEqual(['news ×', 'big news ×', 'sport ×']);
        expect(textarea().hidden).toBe(true);
        expect(textarea().value).toBe('news\nbig news\nsport');
        expect(document.querySelector('[data-collection-tags] > .form-text').hidden).toBe(true);
    });

    it('get a field of their own, which the label of the textarea now names', async () => {
        await load('', {invalid: true});

        expect(input().id).toBe('f_tags');
        expect(textarea().id).toBe('f_tags-source');
        expect(input().placeholder).toBe('Enter a tag');
        expect(input().getAttribute('aria-label')).toBe('Enter a tag');
        expect(input().className).toBe('form-control is-invalid');
        expect(input().getAttribute('aria-invalid')).toBe('true');
        expect(input().getAttribute('list')).toBe('f_tags-source-suggestions');
        expect(document.getElementById('f_tags-source-suggestions').tagName).toBe('DATALIST');
        expect(addButton().textContent).toBe('Add tag');
    });

    it('are not marked wrong while the field is not', async () => {
        await load();

        expect(input().className).toBe('form-control');
        expect(input().hasAttribute('aria-invalid')).toBe(false);
    });

    it('take one more by the button or by Enter, the same one not twice', async () => {
        await load('news');

        type(' Big  Event ');
        addButton().click();
        type('NEWS');
        const enter = new KeyboardEvent('keydown', {key: 'Enter', bubbles: true, cancelable: true});
        input().dispatchEvent(enter);

        expect(enter.defaultPrevented).toBe(true);
        expect(chips()).toEqual(['news ×', 'big event ×']);
        expect(textarea().value).toBe('news\nbig event');
        expect(input().value).toBe('');
    });

    it('take none from another key, or from an empty field', async () => {
        await load('news');

        type('sport');
        const key = new KeyboardEvent('keydown', {key: 'a', bubbles: true, cancelable: true});
        input().dispatchEvent(key);
        type('  ');
        addButton().click();

        expect(key.defaultPrevented).toBe(false);
        expect(chips()).toEqual(['news ×']);
    });

    it('lose one by its chip, the caret back in the field', async () => {
        await load('news\nsport');

        const chip = document.querySelector('[data-collection-tags] .d-flex button');
        expect(chip.getAttribute('aria-label')).toBe('Remove tag: news');
        chip.click();

        expect(chips()).toEqual(['sport ×']);
        expect(textarea().value).toBe('sport');
        expect(document.activeElement).toBe(input());
    });

    it('keep the one typed and not added when the form is sent', async () => {
        await load('news');

        type('Sport');
        document.getElementById('form').dispatchEvent(new Event('submit', {cancelable: true}));

        expect(textarea().value).toBe('news\nsport');
    });
});

describe('the suggestions of tags', () => {
    const offered = () => [...document.querySelectorAll('datalist option')].map(option => option.value);

    it('are those of the server for what is typed, once the typing pauses', async () => {
        const server = await load('', {answer: () => json({tags: ['sport', 5, 'spring']})});
        vi.useFakeTimers();

        type('s');
        await vi.advanceTimersByTimeAsync(100);
        type('sp');
        await vi.advanceTimersByTimeAsync(200);

        expect(server.requests).toHaveLength(1);
        expect(server.requests[0].url).toBe('https://site.test/admin/tags?q=sp');
        expect(server.requests[0].headers.get('Accept')).toBe('application/json');
        expect(offered()).toEqual(['sport', 'spring']);
        expect(status().textContent).toBe('');
    });

    it('come from the last request alone', async () => {
        const server = await load('', {answer: () => new Promise(() => {})});
        vi.useFakeTimers();

        type('a');
        await vi.advanceTimersByTimeAsync(200);
        type('ab');
        await vi.advanceTimersByTimeAsync(200);

        expect(fetch.mock.calls[0][1].signal.aborted).toBe(true);
        expect(server.requests).toHaveLength(2);
        expect(status().textContent).toBe('');
    });

    it('say when the server failed, and stop saying it once it answers', async () => {
        const server = await load('', {answer: () => html('Error', {status: 500})});

        type('a');
        await new Promise(resolve => setTimeout(resolve, 250));
        await settle();
        expect(status().textContent).toBe('No suggestions');

        server.handler = () => json({tags: ['ab']});
        type('ab');
        await new Promise(resolve => setTimeout(resolve, 250));
        await settle();
        expect(status().textContent).toBe('');
    });

    it('say the same of an answer without a list', async () => {
        await load('', {answer: () => json({tags: 'sport'})});

        type('a');
        await new Promise(resolve => setTimeout(resolve, 250));
        await settle();

        expect(status().textContent).toBe('No suggestions');
    });
});
