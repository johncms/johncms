import { afterAll, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { empty, fakeServer, json } from './support/server.js';

// The editor is CKEditor, which has nothing to do here: the form keeps its plain field.
vi.mock('../../themes/default/src/js/editor.js', () => ({
    clearEditor: vi.fn(async field => {
        field.value = '';
    }),
    whenEditorReady: vi.fn(async () => null),
}));

const UPDATES = 'https://site.test/mail/updates/2';

const message = (id, text, incoming = true) =>
    `<article id="mail-message-${id}" data-message-id="${id}" ${incoming ? 'data-incoming' : ''}>${text}</article>`;

const dialogs = names => '<ul>' + names.map(name =>
    `<li><a href="/mail/${name}" data-mail-item data-name="${name.toLowerCase()}">${name}</a></li>`).join('')
    + '</ul><p data-mail-filter-empty hidden>Nothing found</p>';

const fixture = `
    <div data-mail-chat data-updates="/mail/updates/2" data-csrf-token="token" data-unread="0" data-from="0"
         data-send-error="Not sent" data-change-error="Not changed">
        <div data-mail-filter hidden><input type="search"></div>
        <div data-mail-dialogs>${dialogs(['Maria', 'Alex', 'Mark'])}</div>
        <a href="/mail" data-mail-back>Back</a>
        <details data-mail-modal data-mail-clear><summary>Clear</summary></details>
        <div data-mail-scroll>
            <a href="?before=0" data-mail-older hidden>Older</a>
            <div data-mail-messages>${message(11, 'Hi')}${message(12, 'How are you?')}</div>
            <p data-mail-empty hidden>No messages</p>
            <a href="?from=0" data-mail-newer hidden>Newer</a>
        </div>
        <a href="?from=-1" data-mail-latest hidden>Latest <span data-mail-latest-count hidden></span></a>
        <form method="post" action="/mail/2/send" data-mail-composer data-edit-action="/mail/2/change">
            <input type="hidden" name="csrf_token" value="token">
            <div data-mail-editing hidden><button type="button" data-mail-edit-cancel>Cancel</button></div>
            <p data-mail-error hidden></p>
            <textarea name="text" data-editor></textarea>
            <button type="submit">Send</button>
        </form>
    </div>
`;

let server;

const sent = () => server.requests.at(-1);
const body = request => Object.fromEntries(request.body);
// The answers and what the script does with them; the timers stay where the test put them.
const flush = () => new Promise(resolve => setImmediate(resolve));
const nextPoll = async () => {
    await vi.advanceTimersByTimeAsync(5000);
    await flush();
};

function rect(top, bottom) {
    return {top, bottom, left: 0, right: 300, width: 300, height: bottom - top, x: 0, y: top};
}

beforeAll(async () => {
    vi.useFakeTimers({toFake: ['setTimeout', 'clearTimeout']});
    history.replaceState(null, '', '/mail/2');
    document.body.innerHTML = fixture;
    server = fakeServer(() => json({
        cursor: 'c1',
        dialogs: dialogs(['Maria', 'Alex', 'Mark']),
        messages: message(11, 'Hi') + message(12, 'How are you?'),
        older: 0,
        newer: 0,
        latest: 12,
    }));
    await import('../../themes/default/src/js/mail-chat.js');
    await flush();
});

afterAll(() => {
    vi.useRealTimers();
});

beforeEach(() => {
    server.handler = () => empty();
});

describe('the updates of the conversation', () => {
    it('are asked for as the page opens, from the latest message', () => {
        const first = server.requests[0];
        const url = new URL(first.url);

        expect(url.origin + url.pathname).toBe(UPDATES);
        expect(Object.fromEntries(url.searchParams)).toEqual({page: '1', unread: '0', from: '-1', limit: '30'});
        expect(first.method).toBe('POST');
        expect(first.headers.get('X-Requested-With')).toBe('XMLHttpRequest');
        expect(body(first)).toEqual({csrf_token: 'token', cursor: '', seen: '0', read_latest: '', idle: '1'});
    });

    it('are asked for again every five seconds, with the cursor of the last answer', async () => {
        const before = server.requests.length;
        await vi.advanceTimersByTimeAsync(4999);
        expect(server.requests).toHaveLength(before);

        await nextPoll();
        expect(server.requests).toHaveLength(before + 1);
        expect(body(sent()).cursor).toBe('c1');
    });

    // An idle poll keeps nobody online (ChatController::updates): the timer alone is not the reader.
    it('say the poll is idle until an incoming message comes into view, and only once for it', async () => {
        vi.spyOn(Element.prototype, 'getBoundingClientRect').mockImplementation(function () {
            if (this.matches('[data-mail-scroll]')) {
                return rect(0, 400);
            }

            return this.id === 'mail-message-12' ? rect(100, 150) : rect(0, 0);
        });

        await nextPoll();
        expect(body(sent())).toMatchObject({seen: '12', idle: ''});

        await nextPoll();
        expect(body(sent())).toMatchObject({seen: '12', idle: '1'});
    });

    it('put the new messages and conversations in place of the old ones', async () => {
        server.handler = () => json({
            cursor: 'c2',
            dialogs: dialogs(['Maria', 'Alex', 'Mark', 'Olga']),
            messages: message(11, 'Hi') + message(12, 'How are you?') + message(13, 'Fine', false),
            older: 0,
            newer: 0,
            latest: 13,
        });
        const kept = document.getElementById('mail-message-11');
        await nextPoll();

        expect([...document.querySelectorAll('[data-message-id]')].map(node => node.id))
            .toEqual(['mail-message-11', 'mail-message-12', 'mail-message-13']);
        // What did not change stays the same node: an open menu or a selection in it survive.
        expect(document.getElementById('mail-message-11')).toBe(kept);
        expect(document.querySelector('[data-mail-dialogs]').textContent).toContain('Olga');
        expect(document.querySelector('[data-mail-chat]').dataset.latest).toBe('13');

        await nextPoll();
        expect(body(sent()).cursor).toBe('c2');
    });

    it('are not asked for while the page is hidden', async () => {
        const before = server.requests.length;
        Object.defineProperty(document, 'hidden', {configurable: true, get: () => true});
        document.dispatchEvent(new Event('visibilitychange'));
        await nextPoll();
        expect(server.requests).toHaveLength(before);

        delete document.hidden;
        document.dispatchEvent(new Event('visibilitychange'));
        await flush();
        expect(server.requests).toHaveLength(before + 1);
    });
});

describe('the filter of the conversations', () => {
    it('shows the conversations whose name holds what is typed', () => {
        const filter = document.querySelector('[data-mail-filter]');
        const input = filter.querySelector('input');
        expect(filter.hidden).toBe(false);

        input.value = 'MA';
        input.dispatchEvent(new Event('input'));
        const shown = () => [...document.querySelectorAll('[data-mail-item]')]
            .filter(item => !item.parentElement.hidden)
            .map(item => item.textContent);
        expect(shown()).toEqual(['Maria', 'Mark']);

        input.value = 'nobody';
        input.dispatchEvent(new Event('input'));
        expect(shown()).toEqual([]);
        expect(document.querySelector('[data-mail-filter-empty]').hidden).toBe(false);

        input.value = '';
        input.dispatchEvent(new Event('input'));
        expect(shown()).toEqual(['Maria', 'Alex', 'Mark', 'Olga']);
    });
});

describe('sending a message', () => {
    const composer = () => document.querySelector('[data-mail-composer]');
    const field = () => composer().elements.text;

    it('goes with Ctrl+Enter, empties the field and asks at once for the conversation from the latest', async () => {
        server.handler = request => request.url.endsWith('/send') ? json({sent: true}) : empty();
        field().value = 'Hello';
        field().dispatchEvent(new KeyboardEvent('keydown', {key: 'Enter', ctrlKey: true, bubbles: true}));
        await flush();

        const [send, poll] = server.requests.slice(-2);
        expect(send).toMatchObject({url: 'https://site.test/mail/2/send', method: 'POST'});
        expect(send.headers.get('Accept')).toBe('application/json');
        expect(body(send)).toEqual({csrf_token: 'token', text: 'Hello'});
        expect(field().value).toBe('');
        expect(body(poll)).toMatchObject({cursor: '', idle: ''});
        expect(composer().querySelector('button').disabled).toBe(false);
    });

    it('keeps the text and shows the reason when the server refused it', async () => {
        server.handler = () => json({error: 'The recipient blocked you'}, {status: 422});
        field().value = 'Hello again';
        composer().requestSubmit();
        await flush();

        const error = composer().querySelector('[data-mail-error]');
        expect(error.hidden).toBe(false);
        expect(error.textContent).toBe('The recipient blocked you');
        expect(field().value).toBe('Hello again');
    });

    it('shows its own message when the network failed', async () => {
        server.handler = () => {
            throw new TypeError('Failed to fetch');
        };
        composer().requestSubmit();
        await flush();

        expect(composer().querySelector('[data-mail-error]').textContent).toBe('Not sent');
    });
});
