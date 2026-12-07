import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { fakeServer, html, settle } from './support/server.js';

// The editor is CKEditor, which has nothing to do here: the form keeps its plain field unless a
// test hands it an editor.
const editors = vi.hoisted(() => ({ready: null}));
vi.mock('../../themes/default/src/js/editor.ts', () => ({
    focusEditor: vi.fn(),
    setUpEditors: vi.fn(),
    whenEditorReady: vi.fn(async () => editors.ready),
}));

const {focusEditor, setUpEditors} = await import('../../themes/default/src/js/editor.ts');

const OPEN = 'site-forum-post--editing';

/** A post of the topic (components/message.twig): its text, and the link in its closed menu. */
const post = (id, {editable = true} = {}) => `
    <article class="site-comment site-forum-post" id="post-${id}" data-comment data-comment-id="${id}">
        <div class="site-comment__body" data-comment-body>Text of ${id}</div>
        <details data-site-popover>
            <summary>More</summary>
            ${editable ? `<a href="/forum/edit-post/${id}/" data-forum-edit>Edit</a>` : ''}
        </details>
    </article>`;

/** What the controller answers the link with: the form alone (edit-post-live.twig). */
const form = id => `
    <div class="site-forum-post__edit" data-live-list-region="forum-edit-${id}" data-forum-edit-form>
        <form method="post" action="/forum/edit-post/${id}/">
            <div data-editor><textarea name="msg">Text of ${id}</textarea></div>
            <button type="submit">Save</button>
            <button type="button" data-forum-edit-cancel>Cancel</button>
        </form>
    </div>`;

let server;

const postOf = id => document.getElementById(`post-${id}`);
const linkOf = id => postOf(id).querySelector('a[data-forum-edit]');
const formOf = id => postOf(id).querySelector('[data-forum-edit-form]');

function click(element, options = {}) {
    const event = new MouseEvent('click', {bubbles: true, cancelable: true, button: 0, ...options});
    element.dispatchEvent(event);

    return event;
}

beforeAll(async () => {
    await import('../../themes/default/src/js/forum-edit.ts');
});

beforeEach(() => {
    editors.ready = null;
    vi.clearAllMocks();
    document.body.innerHTML = `
        <div class="site-forum" data-comments data-live-list>${post(1)}${post(2)}</div>
        <div class="site-forum-archive">${post(9)}</div>`;
    server = fakeServer(request => html(form(request.url.match(/edit-post\/(\d+)/)[1])));
});

describe('the link to edit a post', () => {
    it('asks for the form and puts it in the post, under its text', async () => {
        const event = click(linkOf(1));
        expect(linkOf(1).getAttribute('aria-busy')).toBe('true');
        await settle();

        expect(event.defaultPrevented).toBe(true);
        expect(server.requests).toHaveLength(1);
        expect(server.requests[0].url).toBe('https://site.test/forum/edit-post/1/');
        expect(server.requests[0].headers.get('X-Requested-With')).toBe('XMLHttpRequest');
        expect(postOf(1).classList.contains(OPEN)).toBe(true);
        expect(postOf(1).querySelector('[data-comment-body]').nextElementSibling).toBe(formOf(1));
        expect(setUpEditors).toHaveBeenCalledWith(formOf(1));
        expect(linkOf(1).hasAttribute('aria-busy')).toBe(false);
    });

    it('puts the caret in the field when there is no editor', async () => {
        click(linkOf(1));
        await settle();
        await settle();

        expect(document.activeElement).toBe(formOf(1).querySelector('textarea'));
    });

    it('puts the caret in the editor once it is ready', async () => {
        editors.ready = {destroy: vi.fn()};

        click(linkOf(1));
        await settle();
        await settle();

        expect(focusEditor).toHaveBeenCalledWith(editors.ready);
    });

    it('asks no second time for a post being edited, and only brings it back to the caret', async () => {
        click(linkOf(1));
        await settle();
        const opened = formOf(1);
        linkOf(1).focus();

        click(linkOf(1));
        await settle();
        await settle();

        expect(server.requests).toHaveLength(1);
        expect(formOf(1)).toBe(opened);
        expect(document.activeElement).toBe(opened.querySelector('textarea'));
    });

    it('leaves a click with a modifier or another button to the browser', async () => {
        for (const options of [{ctrlKey: true}, {metaKey: true}, {shiftKey: true}, {altKey: true}, {button: 1}]) {
            expect(click(linkOf(1), options).defaultPrevented).toBe(false);
        }
        await settle();

        expect(server.requests).toHaveLength(0);
    });

    it('leaves a post outside the live list of the topic to the browser', async () => {
        expect(click(linkOf(9)).defaultPrevented).toBe(false);
        await settle();

        expect(server.requests).toHaveLength(0);
    });
});

describe('when the form cannot be had', () => {
    let assign;

    beforeEach(() => {
        assign = vi.spyOn(window.location, 'assign').mockImplementation(() => {});
    });

    it('opens the page of the form when the server refuses', async () => {
        server.handler = () => html('<h1>Forbidden</h1>', {status: 403});

        click(linkOf(2));
        await settle();

        expect(assign).toHaveBeenCalledWith('https://site.test/forum/edit-post/2/');
        expect(postOf(2).classList.contains(OPEN)).toBe(false);
        expect(linkOf(2).hasAttribute('aria-busy')).toBe(false);
    });

    it('opens the page of the form when the answer holds no form', async () => {
        server.handler = () => html('<p>Signed out</p>');

        click(linkOf(2));
        await settle();

        expect(assign).toHaveBeenCalledWith('https://site.test/forum/edit-post/2/');
        expect(formOf(2)).toBeNull();
    });
});

describe('cancelling', () => {
    it('puts the post back and gives the focus to the button of its menu', async () => {
        click(linkOf(1));
        await settle();

        click(formOf(1).querySelector('[data-forum-edit-cancel]'));
        await settle();

        expect(formOf(1)).toBeNull();
        expect(postOf(1).classList.contains(OPEN)).toBe(false);
        expect(document.activeElement).toBe(postOf(1).querySelector('summary'));
    });

    it('gives the focus to the link itself when its menu is open', async () => {
        click(linkOf(1));
        await settle();
        postOf(1).querySelector('details').open = true;

        click(formOf(1).querySelector('[data-forum-edit-cancel]'));

        expect(document.activeElement).toBe(linkOf(1));
    });

    it('takes the editor down with the form', async () => {
        const editor = {destroy: vi.fn()};
        editors.ready = editor;
        click(linkOf(1));
        await settle();

        click(formOf(1).querySelector('[data-forum-edit-cancel]'));
        await settle();

        expect(editor.destroy).toHaveBeenCalled();
    });
});
