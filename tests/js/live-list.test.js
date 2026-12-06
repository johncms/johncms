import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { fakeServer, html, settle } from './support/server.js';

const PAGE = 'https://site.test/news/article.html';

const fixture = `
    <h1><span data-live-list-region="count">2 comments</span></h1>
    <section id="comments" data-live-list>
        <div data-live-list-region="comments">
            <article id="comment-1">First</article>
            <a href="/news/article.html?page=2#comments" id="next">2</a>
            <a href="#comment-1" id="anchor">Link to a comment</a>
            <a href="/news/other.html?page=2" id="elsewhere">Other article</a>
        </div>
        <form method="post" action="/news/article.html/comments" data-live-list-form>
            <input type="hidden" name="csrf_token" value="token">
            <textarea name="text">Hello</textarea>
            <button type="submit" name="send" value="1">Send</button>
        </form>
    </section>
`;

const secondPage = `
    <title>Article — page 2</title>
    <span data-live-list-region="count">3 comments</span>
    <div data-live-list-region="comments">
        <article id="comment-3">Third</article>
        <a href="/news/article.html#comments" id="first">1</a>
    </div>
`;

const afterComment = `
    <span data-live-list-region="count">3 comments</span>
    <div data-live-list-region="comments">
        <article id="comment-1">First</article>
        <article id="comment-3" data-live-list-target>Just added</article>
    </div>
`;

let server;
let updates;
// A click the list let through would load another page: what the test needs to know is that it did.
let followed;

function click(element, options = {}) {
    const event = new MouseEvent('click', {bubbles: true, cancelable: true, button: 0, ...options});
    element.dispatchEvent(event);

    return event;
}

beforeAll(async () => {
    history.replaceState(null, '', PAGE);
    document.body.innerHTML = fixture;
    document.addEventListener('live-list:update', event => updates.push(event));
    document.addEventListener('click', event => {
        if (!event.defaultPrevented) {
            followed.push(event.target);
        }
        event.preventDefault();
    });
    Element.prototype.scrollIntoView = vi.fn();
    server = fakeServer(() => html(''));
    await import('../../themes/default/src/js/live-list.js');
});

beforeEach(() => {
    updates = [];
    followed = [];
    server.requests.length = 0;
    vi.mocked(Element.prototype.scrollIntoView).mockClear();
});

describe('a link to another page of the list', () => {
    it('brings that page in place of the regions, without loading the whole page', async () => {
        server.handler = () => html(secondPage, {url: PAGE + '?page=2'});
        const event = click(document.getElementById('next'));
        await settle();

        expect(event.defaultPrevented).toBe(true);
        expect(server.requests).toHaveLength(1);
        expect(server.requests[0]).toMatchObject({url: PAGE + '?page=2#comments', method: 'GET'});
        expect(server.requests[0].headers.get('X-Requested-With')).toBe('XMLHttpRequest');

        // The regions are replaced wherever they are: the number of comments is outside the list.
        expect(document.getElementById('comment-3')).not.toBeNull();
        expect(document.getElementById('comment-1')).toBeNull();
        expect(document.querySelector('[data-live-list-region="count"]').textContent).toBe('3 comments');

        expect(document.title).toBe('Article — page 2');
        expect(location.href).toBe(PAGE + '?page=2#comments');
        expect(updates).toHaveLength(1);
        expect(updates[0].detail.form).toBeNull();
        expect(document.getElementById('comments').hasAttribute('aria-busy')).toBe(false);
    });

    it('comes back with the back button', async () => {
        server.handler = () => html(fixture.replace('First', 'First again'), {url: PAGE});
        history.replaceState(null, '', PAGE);
        window.dispatchEvent(new PopStateEvent('popstate'));
        await settle();

        expect(server.requests).toHaveLength(1);
        expect(server.requests[0].url).toBe(PAGE);
        expect(document.getElementById('comment-1').textContent).toBe('First again');
    });
});

describe('a link the list leaves to the browser', () => {
    it.each([
        ['an anchor of the same page', 'anchor', {}],
        ['a page of another address', 'elsewhere', {}],
        ['a link opened in a new tab', 'next', {ctrlKey: true}],
        ['a link opened with the middle button', 'next', {button: 1}],
    ])('%s', async (_case, id, options) => {
        const link = document.getElementById(id);
        click(link, options);
        await settle();

        expect(followed).toEqual([link]);
        expect(server.requests).toEqual([]);
    });
});

describe('a form of the list', () => {
    it('is posted with its fields and the button pressed, and brings the new comment into view', async () => {
        server.handler = () => html(afterComment, {url: PAGE});
        const form = document.querySelector('[data-live-list-form]');
        form.requestSubmit(form.querySelector('button'));

        expect(form.querySelector('button').disabled).toBe(true);
        await settle();

        const request = server.requests[0];
        expect(request).toMatchObject({url: 'https://site.test/news/article.html/comments', method: 'POST'});
        expect(Object.fromEntries(request.body)).toEqual({csrf_token: 'token', text: 'Hello', send: '1'});

        const added = document.getElementById('comment-3');
        expect(added.textContent).toBe('Just added');
        expect(vi.mocked(Element.prototype.scrollIntoView).mock.contexts).toEqual([added]);
        expect(location.hash).toBe('#comment-3');
        expect(updates[0].detail.form).toBe(form);
        expect(form.querySelector('button').disabled).toBe(false);
    });

    it('is sent once: a second submit while the first is on its way does nothing', async () => {
        let answer;
        server.handler = () => new Promise(resolve => answer = resolve);
        const form = document.querySelector('[data-live-list-form]');
        form.requestSubmit();
        form.requestSubmit();
        await settle();

        expect(server.requests).toHaveLength(1);
        answer(html(afterComment, {url: PAGE}));
        await settle();
    });

    it('is left alone when another handler has cancelled it: a confirmation, for instance', async () => {
        const form = document.querySelector('[data-live-list-form]');
        const cancel = event => event.preventDefault();
        form.addEventListener('submit', cancel);
        form.requestSubmit();
        form.removeEventListener('submit', cancel);
        await settle();

        expect(server.requests).toEqual([]);
    });
});
