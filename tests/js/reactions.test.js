import { beforeAll, beforeEach, describe, expect, it } from 'vitest';
import { fakeServer, html, json, settle } from './support/server.js';

const CATALOG = [
    {code: 'like', title: 'Like', picture: '/like.png'},
    {code: 'fire', title: 'Fire', picture: '/fire.png'},
    {code: 'sad', title: 'Sad', picture: '/sad.png'},
];

/** The bar as components/reactions/bar.twig draws it: chips are [code, count, mine]. */
function bar(chips, {active = true, full = false} = {}) {
    const buttons = chips.map(([code, count, mine]) => `
        <button type="button" data-reaction="${code}" data-reaction-title="${code}" data-reaction-picture="/${code}.png"
                data-reaction-count="${count}" aria-pressed="${mine ? 'true' : 'false'}">${count}</button>`).join('');

    return `
        <div data-reactions data-reactions-url="/reactions/forum/7" data-reactions-error="Not saved"
             ${active ? 'data-reactions-active' : ''} ${full ? 'data-reactions-full' : ''}>
            ${buttons}
            ${active ? '<button type="button" data-reactions-add aria-label="Add a reaction">+</button>' : ''}
        </div>`;
}

const current = () => document.querySelector('#post [data-reactions]');
const picker = () => document.querySelector('.site-reactions-picker');
const offered = () => [...picker().querySelectorAll('[data-reaction]')].map(item => item.dataset.reaction);
const toasts = () => [...document.querySelectorAll('.site-toast__text')].map(text => text.textContent);

function show(markup) {
    document.getElementById('post').innerHTML = markup;
}

let server;

beforeAll(async () => {
    document.head.innerHTML = '<meta name="csrf-token" content="token">';
    document.body.innerHTML = `
        <div data-toasts data-icon-sprite="/icons.svg" data-close-label="Close"></div>
        <article id="post" data-reactions-host></article>
    `;
    server = fakeServer(() => json({reactions: CATALOG}));
    await import('../../themes/default/src/js/reactions.ts');
});

beforeEach(() => {
    document.dispatchEvent(new KeyboardEvent('keydown', {key: 'Escape'}));
    document.querySelector('[data-toasts]').replaceChildren();
    server.requests.length = 0;
    server.handler = request => request.url.endsWith('/reactions') ? json({reactions: CATALOG}) : html('');
});

describe('a click on a chip', () => {
    it('puts that reaction and shows the reactions the server drew anew', async () => {
        show(bar([['like', 2, false]]));
        server.handler = () => html(bar([['like', 3, true]]));
        current().querySelector('[data-reaction="like"]').click();
        await settle();

        const request = server.requests[0];
        expect(request).toMatchObject({url: 'https://site.test/reactions/forum/7', method: 'POST'});
        expect(request.body.get('reaction')).toBe('like');
        expect(request.headers.get('X-CSRF-Token')).toBe('token');
        expect(request.headers.get('X-Requested-With')).toBe('XMLHttpRequest');

        const chip = current().querySelector('[data-reaction="like"]');
        expect(chip.dataset.reactionCount).toBe('3');
        expect(chip.classList.contains('site-reactions__chip--popped')).toBe(true);
        expect(current().hasAttribute('aria-busy')).toBe(false);
    });

    it('sends nothing while the previous one is on its way', async () => {
        show(bar([['like', 2, false]]));
        let answer;
        server.handler = () => new Promise(resolve => answer = resolve);
        const chip = current().querySelector('[data-reaction="like"]');
        chip.click();
        chip.click();

        expect(server.requests).toHaveLength(1);
        answer(html(bar([['like', 3, true]])));
        await settle();
    });

    it('sends nothing for a visitor who may not react', async () => {
        show(bar([['like', 2, false]], {active: false}));
        current().querySelector('[data-reaction="like"]').click();
        await settle();

        expect(server.requests).toEqual([]);
    });

    it.each([
        ['the reason the server gave', () => json({message: 'Too many reactions'}, {status: 429}), 'Too many reactions'],
        ['its own message when the server gave none', () => html('<h1>Error</h1>', {status: 500}), 'Not saved'],
        ['its own message when the network failed', () => {
            throw new TypeError('Failed to fetch');
        }, 'Not saved'],
    ])('shows %s when the reaction was not saved', async (_case, answer, message) => {
        show(bar([['like', 2, false]]));
        server.handler = answer;
        current().querySelector('[data-reaction="like"]').click();
        await settle();

        expect(toasts()).toEqual([message]);
        expect(current().querySelector('[data-reaction="like"]').dataset.reactionCount).toBe('2');
        expect(current().hasAttribute('aria-busy')).toBe(false);
    });
});

describe('the picker', () => {
    it('offers every reaction, the member\'s own marked', async () => {
        show(bar([['fire', 1, true]]));
        current().querySelector('[data-reactions-add]').click();
        await settle();

        expect(offered()).toEqual(['like', 'fire', 'sad']);
        expect(picker().querySelector('[aria-pressed="true"]').dataset.reaction).toBe('fire');
        expect(current().querySelector('[data-reactions-add]').getAttribute('aria-expanded')).toBe('true');
    });

    it('puts the reaction chosen in it', async () => {
        show(bar([['fire', 1, false]]));
        current().querySelector('[data-reactions-add]').click();
        await settle();
        server.handler = () => html(bar([['fire', 1, false], ['sad', 1, true]]));
        picker().querySelector('[data-reaction="sad"]').click();
        await settle();

        expect(server.requests.at(-1).body.get('reaction')).toBe('sad');
        expect(picker()).toBeNull();
        expect(current().querySelector('[data-reaction="sad"]')).not.toBeNull();
    });

    it('offers only the kinds a full object already holds', async () => {
        show(bar([['like', 4, false], ['fire', 2, true]], {full: true}));
        current().querySelector('[data-reactions-add]').click();
        await settle();

        expect(offered()).toEqual(['like', 'fire']);
    });

    it('offers every kind on a full object when the member\'s own reaction is the only one of its kind', async () => {
        show(bar([['like', 4, false], ['fire', 1, true]], {full: true}));
        current().querySelector('[data-reactions-add]').click();
        await settle();

        expect(offered()).toEqual(['like', 'fire', 'sad']);
    });

    it('asks for the reactions of the site once', async () => {
        show(bar([['like', 1, false]]));
        current().querySelector('[data-reactions-add]').click();
        await settle();
        document.dispatchEvent(new KeyboardEvent('keydown', {key: 'Escape'}));
        current().querySelector('[data-reactions-add]').click();
        await settle();

        expect(picker()).not.toBeNull();
        expect(server.requests.filter(request => request.url.endsWith('/reactions'))).toEqual([]);
    });

    it('closes with Escape and gives the focus back to its button', async () => {
        show(bar([['like', 1, false]]));
        const button = current().querySelector('[data-reactions-add]');
        button.click();
        await settle();
        document.dispatchEvent(new KeyboardEvent('keydown', {key: 'Escape'}));

        expect(picker()).toBeNull();
        expect(button.hasAttribute('aria-expanded')).toBe(false);
        expect(document.activeElement).toBe(button);
    });
});

describe('a double tap on the object', () => {
    function tap(target, time) {
        target.dispatchEvent(new PointerEvent('pointerup', {bubbles: true, pointerType: 'touch', timeStamp: time}));
    }

    it('puts the quick reaction, the first of the picker', async () => {
        show('<p id="text">A post</p>' + bar([['fire', 1, false]]));
        server.handler = request => request.url.endsWith('/reactions') ? json({reactions: CATALOG}) : html(bar([['fire', 1, false], ['like', 1, true]]));
        const text = document.getElementById('text');
        tap(text);
        tap(text);
        await settle();

        const sent = server.requests.filter(request => request.method === 'POST');
        expect(sent).toHaveLength(1);
        expect(sent[0].body.get('reaction')).toBe('like');
    });

    it('is not taken from a tap on a link of the object', async () => {
        show('<a href="/elsewhere" id="link">A link</a>' + bar([['fire', 1, false]]));
        const link = document.getElementById('link');
        tap(link);
        tap(link);
        await settle();

        expect(server.requests.filter(request => request.method === 'POST')).toEqual([]);
    });
});
