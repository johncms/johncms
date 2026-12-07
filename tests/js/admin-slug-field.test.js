import { afterEach, describe, expect, it, vi } from 'vitest';
import { fakeServer, html, json, settle } from './support/server.js';

/** A form with a name and its code (admin/components/ui/slug-field.twig). */
const markup = ({name = '', code = '', linked = true} = {}) => `
    <form id="form">
        <input type="hidden" name="csrf_token" value="token">
        <div data-slug-name><input type="text" name="name" value="${name}"></div>
        <div data-slug-code>
            <div data-slug-field data-source="name" data-url="/admin/slug" data-error="Could not generate">
                <input type="checkbox" name="slug_linked" value="1"${linked ? ' checked' : ''} data-slug-linked hidden>
                <button type="button" data-slug-toggle data-slug-control hidden data-linked-title="Disconnect" data-manual-title="Link">
                    <span data-slug-linked-icon></span><span data-slug-manual-icon hidden></span>
                </button>
                <input type="text" name="code" id="code" value="${code}" data-slug-input>
                <button type="button" data-slug-refresh data-slug-control hidden>Generate</button>
                <span data-slug-spinner hidden></span>
                <div data-slug-status hidden></div>
            </div>
        </div>
        <button type="submit" name="save" value="1">Save</button>
    </form>`;

/** The writer of the server, as the test makes it: the code of a name is the name in lower case. */
const slugOf = request => json({slug: request.body.get('name').toLowerCase().replace(/\s+/g, '-')});

async function load(options = {}, answer = slugOf) {
    vi.resetModules();
    const server = fakeServer(answer);
    document.body.innerHTML = markup(options);
    await import('../../themes/default/src/admin/js/slug-field.ts');

    return server;
}

const field = () => document.querySelector('[data-slug-field]');
const name = () => document.querySelector('input[name="name"]');
const code = () => document.getElementById('code');
const status = () => document.querySelector('[data-slug-status]');
const toggle = () => document.querySelector('[data-slug-toggle]');
const form = () => document.getElementById('form');

function type(value) {
    name().value = value;
    name().dispatchEvent(new Event('input', {bubbles: true}));
}

/** Sends the form; a submit let through is noted at the window and kept from loading a page. */
let listening = new AbortController();

function sent() {
    const submits = [];
    window.addEventListener('submit', event => {
        if (!event.defaultPrevented) submits.push(event.submitter?.name ?? null);
        event.preventDefault();
    }, {signal: listening.signal});

    return submits;
}

afterEach(() => {
    vi.useRealTimers();
    listening.abort();
    listening = new AbortController();
});

describe('a code linked to the name', () => {
    it('shows its controls, and is read only', async () => {
        await load();

        expect([...document.querySelectorAll('[data-slug-control]')].every(control => !control.hidden)).toBe(true);
        expect(code().readOnly).toBe(true);
        expect(toggle().getAttribute('aria-pressed')).toBe('true');
        expect(toggle().title).toBe('Disconnect');
        expect(toggle().getAttribute('aria-label')).toBe('Disconnect');
        expect(document.querySelector('[data-slug-manual-icon]').hidden).toBe(true);
        expect(document.querySelector('[data-slug-name]').classList.contains('admin-slug-name-column')).toBe(true);
        expect(document.querySelector('[data-slug-code]').classList.contains('admin-slug-code-column')).toBe(true);
    });

    it('follows what is typed into the name, once the typing pauses', async () => {
        const server = await load();
        vi.useFakeTimers();
        const changes = [];
        code().addEventListener('input', () => changes.push(code().value));

        type('Hello');
        type('Hello World');
        await vi.advanceTimersByTimeAsync(100);
        expect(server.requests).toHaveLength(0);
        expect(field().getAttribute('aria-busy')).toBeNull();

        await vi.advanceTimersByTimeAsync(100);

        expect(server.requests).toHaveLength(1);
        expect(server.requests[0].url).toBe('https://site.test/admin/slug');
        expect(server.requests[0].method).toBe('POST');
        expect(server.requests[0].body.get('csrf_token')).toBe('token');
        expect(server.requests[0].headers.get('X-Requested-With')).toBe('XMLHttpRequest');
        expect(code().value).toBe('hello-world');
        expect(changes).toEqual(['hello-world']);
        expect(status().hidden).toBe(true);
        expect(field().hasAttribute('aria-busy')).toBe(false);
        expect(document.querySelector('[data-slug-spinner]').hidden).toBe(true);
    });

    it('is busy while the server writes it', async () => {
        let answer;
        await load({}, () => new Promise(resolve => { answer = resolve; }));
        vi.useFakeTimers();

        type('Slow');
        await vi.advanceTimersByTimeAsync(200);

        expect(field().getAttribute('aria-busy')).toBe('true');
        expect(code().getAttribute('aria-busy')).toBe('true');
        expect(document.querySelector('[data-slug-spinner]').hidden).toBe(false);
        expect(document.querySelector('[data-slug-refresh]').hidden).toBe(true);
        answer(json({slug: 'slow'}));
        await vi.advanceTimersByTimeAsync(0);
        expect(code().getAttribute('aria-busy')).toBe('false');
    });

    it('waits for a word being composed', async () => {
        const server = await load();
        vi.useFakeTimers();

        name().dispatchEvent(new Event('compositionstart'));
        type('Ни');
        await vi.advanceTimersByTimeAsync(500);
        expect(server.requests).toHaveLength(0);

        name().dispatchEvent(new Event('compositionend'));
        await vi.advanceTimersByTimeAsync(200);

        expect(code().value).toBe('ни');
    });

    it('is emptied with the name, the server not asked', async () => {
        const server = await load({name: 'Old', code: 'old'});
        vi.useFakeTimers();

        type('  ');
        await vi.advanceTimersByTimeAsync(200);

        expect(server.requests).toHaveLength(0);
        expect(code().value).toBe('');
    });

    it('takes no answer given for a name since changed', async () => {
        const answers = [];
        await load({}, request => new Promise(resolve => answers.push(() => resolve(slugOf(request)))));
        vi.useFakeTimers();

        type('First');
        await vi.advanceTimersByTimeAsync(200);
        type('Second');
        await vi.advanceTimersByTimeAsync(200);
        answers[0]();
        await vi.advanceTimersByTimeAsync(0);
        expect(code().value).toBe('');

        answers[1]();
        await vi.advanceTimersByTimeAsync(0);
        expect(code().value).toBe('second');
    });

    it('takes no code for a name a script changed meanwhile', async () => {
        let answer;
        await load({}, () => new Promise(resolve => { answer = resolve; }));
        vi.useFakeTimers();

        type('First');
        await vi.advanceTimersByTimeAsync(200);
        name().value = 'Second';
        answer(json({slug: 'first'}));
        await vi.advanceTimersByTimeAsync(0);

        expect(code().value).toBe('');
    });

    it('says when the server could not write it', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        await load({}, () => html('Error', {status: 500}));
        vi.useFakeTimers();

        type('Broken');
        await vi.advanceTimersByTimeAsync(200);

        expect(status().textContent).toBe('Could not generate');
        expect(status().hidden).toBe(false);
        expect(status().classList.contains('text-danger')).toBe(true);
        expect(field().hasAttribute('aria-busy')).toBe(false);
    });

    it('says the same of an answer without a code', async () => {
        await load({}, () => json({slug: 5}));
        vi.useFakeTimers();

        type('Strange');
        await vi.advanceTimersByTimeAsync(200);

        expect(status().textContent).toBe('Could not generate');
        expect(code().value).toBe('');
    });

    it('is written when a new form opens with a name and no code', async () => {
        const server = await load({name: 'Given'});
        await settle();

        expect(server.requests).toHaveLength(1);
        expect(code().value).toBe('given');
    });

    it('is kept as it is when a form opens with one', async () => {
        const server = await load({name: 'Given', code: 'kept'});
        await settle();

        expect(server.requests).toHaveLength(0);
        expect(code().value).toBe('kept');
    });

    it('holds the form back until the code of the name typed is written, then sends it', async () => {
        const server = await load({name: 'Old', code: 'old'});
        const submits = sent();
        name().value = 'Changed';

        document.querySelector('button[name="save"]').click();
        await settle();

        expect(server.requests).toHaveLength(1);
        expect(code().value).toBe('changed');
        expect(submits).toEqual(['save']);
    });

    it('lets the form go at once when the code is up to date', async () => {
        const server = await load({name: 'Old', code: 'old'});
        const submits = sent();

        form().requestSubmit();
        await settle();

        expect(server.requests).toHaveLength(0);
        expect(submits).toEqual([null]);
    });

    it('keeps the form back when the code could not be written', async () => {
        await load({name: 'Old', code: 'old'}, () => html('Error', {status: 500}));
        const submits = sent();
        name().value = 'Changed';

        form().requestSubmit();
        await settle();

        expect(submits).toEqual([]);
        expect(status().textContent).toBe('Could not generate');
    });
});

describe('a code apart from the name', () => {
    it('is typed by hand, the name followed no more', async () => {
        const server = await load({name: 'Name', code: 'name'});
        vi.useFakeTimers();

        toggle().click();

        expect(document.querySelector('[data-slug-linked]').checked).toBe(false);
        expect(code().readOnly).toBe(false);
        expect(toggle().getAttribute('aria-pressed')).toBe('false');
        expect(toggle().title).toBe('Link');
        expect(document.querySelector('[data-slug-manual-icon]').hidden).toBe(false);
        expect(document.querySelector('[data-slug-linked-icon]').hidden).toBe(true);
        expect(document.activeElement).toBe(code());

        type('Another');
        await vi.advanceTimersByTimeAsync(500);
        expect(server.requests).toHaveLength(0);
    });

    it('is written from the name once on request', async () => {
        await load({name: 'Name', code: 'own', linked: false});

        document.querySelector('[data-slug-refresh]').click();
        await settle();

        expect(code().value).toBe('name');
        expect(document.querySelector('[data-slug-linked]').checked).toBe(false);
    });

    it('stops a code on its way once one is typed', async () => {
        let answer;
        await load({name: 'Name', code: 'own', linked: false}, () => new Promise(resolve => { answer = resolve; }));

        document.querySelector('[data-slug-refresh]').click();
        await settle();
        code().value = 'typed';
        code().dispatchEvent(new Event('input', {bubbles: true}));
        answer(json({slug: 'name'}));
        await settle();

        expect(code().value).toBe('typed');
        expect(field().hasAttribute('aria-busy')).toBe(false);
    });

    it('lets the form go without asking the server', async () => {
        const server = await load({name: 'Name', code: 'own', linked: false});
        const submits = sent();
        name().value = 'Changed';

        form().requestSubmit();
        await settle();

        expect(server.requests).toHaveLength(0);
        expect(submits).toEqual([null]);
    });

    it('is linked again, written from the name at once', async () => {
        await load({name: 'Name', code: 'own', linked: false});

        toggle().click();
        await settle();

        expect(code().readOnly).toBe(true);
        expect(code().value).toBe('name');
    });
});

describe('a form reset', () => {
    it('shows the link as the form has it again', async () => {
        await load({name: 'Name', code: 'name'});
        toggle().click();

        form().reset();
        await settle();

        expect(code().readOnly).toBe(true);
        expect(toggle().getAttribute('aria-pressed')).toBe('true');
    });
});
