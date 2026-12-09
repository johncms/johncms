import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { settle } from './support/server.js';

vi.mock('../../themes/default/src/js/toast.ts', () => ({announce: vi.fn(), toast: vi.fn()}));

const {toast} = await import('../../themes/default/src/js/toast.ts');

/** A message of a feed with its date (components/message-link.twig). */
const markup = `
    <article id="comment-5">
        <a class="site-comment__date" href="/news/comments/3/comment/5" rel="nofollow" title="Copy link"
           data-message-link data-copied="Link copied" data-copy-error="Could not copy"><time data-comment-date>Today</time></a>
        <a id="other" href="/elsewhere">Elsewhere</a>
    </article>`;

// The script listens on the document, which outlives a test: what it adds is taken away after each.
let listeners = [];

/** Loads the script in a browser that has, or not, a clipboard it may write to. */
async function load({clipboard = true, writeText = vi.fn(async () => {})} = {}) {
    vi.resetModules();
    Object.defineProperty(navigator, 'clipboard', {configurable: true, value: clipboard ? {writeText} : undefined});
    document.body.innerHTML = markup;
    const add = vi.spyOn(document, 'addEventListener');
    await import('../../themes/default/src/js/message-link.ts');
    listeners = add.mock.calls;
    add.mockRestore();

    return writeText;
}

const link = () => document.querySelector('[data-message-link]');

/** Clicks as a pointer does; the result says whether the browser would follow the link. */
function click(element, init = {}) {
    const event = new MouseEvent('click', {bubbles: true, cancelable: true, button: 0, ...init});
    element.dispatchEvent(event);

    return !event.defaultPrevented;
}

beforeEach(() => {
    vi.mocked(toast).mockClear();
    vi.spyOn(console, 'error').mockImplementation(() => {});
});

afterEach(() => {
    for (const [type, listener, options] of listeners) document.removeEventListener(type, listener, options);
    listeners = [];
});

describe('the date of a message', () => {
    it('copies its lasting link, whole, instead of following it', async () => {
        const writeText = await load();

        expect(click(link().querySelector('time'))).toBe(false);
        await settle();

        expect(writeText).toHaveBeenCalledWith('https://site.test/news/comments/3/comment/5');
        expect(toast).toHaveBeenCalledWith('Link copied');
    });

    it('is followed when a key is held or another button pressed', async () => {
        const writeText = await load();

        for (const init of [{ctrlKey: true}, {metaKey: true}, {shiftKey: true}, {altKey: true}, {button: 1}]) {
            expect(click(link(), init)).toBe(true);
        }
        expect(writeText).not.toHaveBeenCalled();
    });

    it('is followed in a browser that cannot write to the clipboard', async () => {
        await load({clipboard: false});

        expect(click(link())).toBe(true);
        expect(toast).not.toHaveBeenCalled();
    });

    it('says so when the link could not be copied', async () => {
        await load({writeText: vi.fn(async () => { throw new DOMException('Denied', 'NotAllowedError'); })});

        expect(click(link())).toBe(false);
        await settle();

        expect(toast).toHaveBeenCalledWith('Could not copy', {type: 'error'});
        expect(console.error).toHaveBeenCalled();
    });

    it('leaves other links and a click already handled alone', async () => {
        const writeText = await load();

        expect(click(document.getElementById('other'))).toBe(true);
        link().addEventListener('click', event => event.preventDefault(), {once: true});
        click(link());

        expect(writeText).not.toHaveBeenCalled();
    });

    it('copies the link of a message brought in later', async () => {
        const writeText = await load();
        document.body.insertAdjacentHTML('beforeend', '<a href="/forum/post/9/" data-message-link data-copied="Copied">Now</a>');

        expect(click(document.querySelector('[href="/forum/post/9/"]'))).toBe(false);

        expect(writeText).toHaveBeenCalledWith('https://site.test/forum/post/9/');
    });
});
