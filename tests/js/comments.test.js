import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { BlockQuote, ClassicEditor, Essentials, Link, Paragraph } from 'ckeditor5';

// The editor module would load CKEditor for every field on its own; here the first discussion
// gets a real editor made by the test, the second none, as when it could not start.
const editors = vi.hoisted(() => new Map());
vi.mock('../../themes/default/src/js/editor.ts', () => ({
    clearEditor: vi.fn(async () => {}),
    focusEditor: vi.fn(),
    whenEditorReady: vi.fn(async field => editors.get(field) ?? null),
}));

const {clearEditor, focusEditor} = await import('../../themes/default/src/js/editor.ts');

/** A comment as components/comments/comment.twig draws it. */
const comment = (id, {author = 'Maria', date = '01.12.2026 10:00', body = `<p>Text of ${id}</p>`, answers = null} = {}) => `
    <article class="site-comment" id="comment-${id}" data-comment data-comment-id="${id}">
        <a href="/profile/1" data-comment-author> ${author} </a>
        <a href="/comment/${id}" data-message-link><time data-comment-date>${date}</time></a>
        ${answers ? `<a href="/comments/${answers}" data-comment-reply-to="${answers}">In answer</a>` : ''}
        <div data-comment-body>${body}</div>
        <a href="#comment-form" data-comment-reply>Answer</a>
        <button type="button" data-comment-quote hidden>Quote</button>
    </article>`;

/** A discussion (components/comments/discussion.twig): a live list with its form. */
const discussion = (name, comments) => `
    <section id="${name}" data-live-list data-comments>
        <div data-live-list-region="comments">${comments}</div>
        <div data-live-list-region="comment-error"></div>
        <form method="post" action="/comments/${name}" data-live-list-form data-comment-form>
            <input type="hidden" name="reply_to" value="" data-comment-reply-field>
            <div data-comment-reply-label hidden>
                <b data-comment-reply-name></b>
                <span data-comment-reply-excerpt></span>
                <button type="button" data-comment-reply-cancel>×</button>
            </div>
            <div data-editor><textarea name="text"></textarea></div>
            <input type="file" name="files">
        </form>
    </section>`;

let editor;

const section = name => document.getElementById(name);
const commentOf = id => document.getElementById(`comment-${id}`);
const label = name => section(name).querySelector('[data-comment-reply-label]');
const replyTo = name => section(name).querySelector('[data-comment-reply-field]').value;
const quoteButtons = name => [...section(name).querySelectorAll('[data-comment-quote]')];
const flush = () => new Promise(resolve => setTimeout(resolve, 0));

function click(element, options = {}) {
    const event = new MouseEvent('click', {bubbles: true, cancelable: true, button: 0, ...options});
    element.dispatchEvent(event);

    return event;
}

/** What the live list fires once it put the answer of a form in place. */
function updated(name, form = section(name).querySelector('form')) {
    section(name).querySelector('[data-live-list-region="comments"]')
        .dispatchEvent(new CustomEvent('live-list:update', {bubbles: true, detail: {form}}));
}

beforeAll(async () => {
    document.body.innerHTML = discussion('article', comment(1, {
        body: '<blockquote><p>Someone, earlier: what was said</p></blockquote><p>  My   own\n words  </p>',
    }) + comment(2, {author: 'Alex', body: '<p>' + 'word '.repeat(30) + '</p>', answers: 1}) + comment(3, {answers: 77}))
        + discussion('guestbook', comment(4, {author: 'Mark'}));

    const field = section('article').querySelector('[data-editor]');
    editor = await ClassicEditor.create(field.querySelector('textarea'), {
        licenseKey: 'GPL',
        plugins: [Essentials, Paragraph, BlockQuote, Link],
    });
    editors.set(field, editor);

    await import('../../themes/default/src/js/comments.ts');
    await flush();
});

beforeEach(() => {
    vi.clearAllMocks();
    editor.setData('');
    for (const name of ['article', 'guestbook']) {
        section(name).querySelector('[data-comment-reply-cancel]').click();
    }
    section('article').querySelector('[data-live-list-region="comment-error"]').innerHTML = '';
});

describe('answering a comment', () => {
    it('says which comment the text answers, in the words of its author alone', async () => {
        const event = click(commentOf(1).querySelector('[data-comment-reply]'));
        await flush();

        expect(event.defaultPrevented).toBe(true);
        expect(replyTo('article')).toBe('1');
        expect(label('article').hidden).toBe(false);
        expect(label('article').querySelector('[data-comment-reply-name]').textContent).toBe('Maria');
        expect(label('article').querySelector('[data-comment-reply-excerpt]').textContent).toBe('My own words');
        expect(focusEditor).toHaveBeenCalledWith(editor);
    });

    it('keeps the smilies of the comment among its words', () => {
        const body = commentOf(3).querySelector('[data-comment-body]');
        const before = body.innerHTML;
        body.innerHTML = '<p>Hi <img class="smiley" src="/a.gif" alt=""> you</p><p><img src="/photo.jpg"><img class="smiley" src="/b.gif" alt=""></p>';

        click(commentOf(3).querySelector('[data-comment-reply]'));

        expect(label('article').querySelector('[data-comment-reply-excerpt]').innerHTML)
            .toBe('Hi <img class="smiley" src="/a.gif" alt=""> you<img class="smiley" src="/b.gif" alt="">');
        expect(body.querySelectorAll('img')).toHaveLength(3);
        body.innerHTML = before;
    });

    it('cuts a long text short', () => {
        click(commentOf(2).querySelector('[data-comment-reply]'));

        const excerpt = label('article').querySelector('[data-comment-reply-excerpt]').textContent;
        expect(excerpt.endsWith('…')).toBe(true);
        expect(excerpt.length).toBeLessThanOrEqual(81);
    });

    it('answers nobody once the label is closed', () => {
        click(commentOf(1).querySelector('[data-comment-reply]'));

        section('article').querySelector('[data-comment-reply-cancel]').click();

        expect(replyTo('article')).toBe('');
        expect(label('article').hidden).toBe(true);
    });

    it('puts the caret in the field where the editor did not start', async () => {
        click(commentOf(4).querySelector('[data-comment-reply]'));
        await flush();

        expect(replyTo('guestbook')).toBe('4');
        expect(document.activeElement).toBe(section('guestbook').querySelector('textarea'));
    });
});

describe('the comment an answer recalls', () => {
    beforeEach(() => {
        history.replaceState(null, '', '/article');
    });

    it('is shown where it is when it is on the page', () => {
        const event = click(commentOf(2).querySelector('[data-comment-reply-to]'));

        expect(event.defaultPrevented).toBe(true);
        expect(location.hash).toBe('#comment-1');
    });

    it('is found by its address when it is on another page', () => {
        expect(click(commentOf(3).querySelector('[data-comment-reply-to]')).defaultPrevented).toBe(false);
    });

    it('opens as the browser does on a click with a modifier', () => {
        for (const options of [{ctrlKey: true}, {metaKey: true}, {shiftKey: true}, {altKey: true}]) {
            expect(click(commentOf(2).querySelector('[data-comment-reply-to]'), options).defaultPrevented).toBe(false);
        }
    });
});

describe('quoting', () => {
    it('is offered once the editor is ready, and in the comments the live list brings', () => {
        expect(quoteButtons('article').every(button => !button.hidden)).toBe(true);

        section('article').querySelector('[data-live-list-region="comments"]').insertAdjacentHTML('beforeend', comment(5));
        updated('article', null);

        expect(commentOf(5).querySelector('[data-comment-quote]').hidden).toBe(false);
    });

    it('is not offered without an editor', () => {
        expect(quoteButtons('guestbook').every(button => button.hidden)).toBe(true);
    });

    it('puts the author, a link to the comment, and the text in a quote, and answers the comment', () => {
        const event = click(commentOf(2).querySelector('[data-comment-quote]'));

        expect(event.defaultPrevented).toBe(true);
        expect(editor.getData()).toBe('<blockquote><p><a href="/comment/2">Alex</a>:</p><p>' + 'word '.repeat(30).trim() + '</p></blockquote><p>&nbsp;</p>');
        expect(replyTo('article')).toBe('2');
        expect(focusEditor).toHaveBeenCalledWith(editor);
    });

    it('keeps the paragraphs and leaves out the quotes the comment holds', () => {
        const body = commentOf(3).querySelector('[data-comment-body]');
        body.innerHTML = '<blockquote><p>Not mine</p></blockquote><p>One\n line</p><p>Two<br>Three</p>';

        click(commentOf(3).querySelector('[data-comment-quote]'));

        expect(editor.getData()).toBe('<blockquote><p><a href="/comment/3">Maria</a>:</p><p>One line</p><p>Two</p><p>Three</p></blockquote><p>&nbsp;</p>');
    });

    it('leads to the comment quoted where it is when it is on the page', () => {
        history.replaceState(null, '', '/article');
        const body = commentOf(3).querySelector('[data-comment-body]');
        body.innerHTML = '<blockquote><p><a href="/comment/1">Maria</a>: <a id="far" href="/comment/99">Mark</a></p></blockquote>';

        expect(click(body.querySelector('a'), {ctrlKey: true}).defaultPrevented).toBe(false);
        expect(click(body.querySelector('#far')).defaultPrevented).toBe(false);
        expect(click(body.querySelector('a')).defaultPrevented).toBe(true);
        expect(location.hash).toBe('#comment-1');
    });

    it('takes what the comment says as text, never as markup', () => {
        commentOf(1).querySelector('[data-comment-body]').textContent = '<img src=x onerror=alert(1)>';

        click(commentOf(1).querySelector('[data-comment-quote]'));

        expect(editor.getData()).toContain('&lt;img src=x onerror=alert(1)&gt;');
        expect(editor.getData()).not.toContain('<img');
    });
});

describe('a comment sent', () => {
    it('empties the form and answers nobody once the live list took it', () => {
        click(commentOf(1).querySelector('[data-comment-reply]'));
        const form = section('article').querySelector('form');
        const files = form.querySelector('input[type="file"]');
        Object.defineProperty(files, 'value', {value: 'photo.jpg', writable: true, configurable: true});

        updated('article');

        expect(clearEditor).toHaveBeenCalledWith(form.querySelector('[data-editor]'));
        expect(files.value).toBe('');
        expect(replyTo('article')).toBe('');
        expect(label('article').hidden).toBe(true);
    });

    it('keeps the text and the answer when the server sent it back with an error', () => {
        click(commentOf(1).querySelector('[data-comment-reply]'));
        section('article').querySelector('[data-live-list-region="comment-error"]').innerHTML = '<div class="alert">Too short</div>';

        updated('article');

        expect(clearEditor).not.toHaveBeenCalled();
        expect(replyTo('article')).toBe('1');
    });

    it('is no concern of another form of the discussion, a deletion for instance', () => {
        click(commentOf(1).querySelector('[data-comment-reply]'));
        const deletion = document.createElement('form');

        updated('article', deletion);

        expect(clearEditor).not.toHaveBeenCalled();
        expect(replyTo('article')).toBe('1');
    });
});
