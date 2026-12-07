import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('../../themes/default/src/js/editor.ts', () => ({clearEditor: vi.fn(async () => {})}));

const {clearEditor} = await import('../../themes/default/src/js/editor.ts');

/** The guestbook (guestbook/public/index.twig): the feed the live list renews and the form. */
const page = ({added = false} = {}) => `
    <div id="guestbook-feed" data-live-list-region="guestbook-feed"${added ? ' data-guestbook-added' : ''}></div>
    <form data-live-list-form data-guestbook-form action="/guestbook/?page=1" method="post">
        <div class="h-captcha"></div>
        <div class="smart-captcha"></div>
        <div data-editor><textarea name="msg"></textarea></div>
        <button type="button" data-comment-reply-cancel>×</button>
    </form>
    <form id="delete" data-live-list-form></form>`;

const guestbook = () => document.getElementById('guestbook');
const compose = () => guestbook().querySelector('form[data-guestbook-form]');
let cancelled;

/** What the live list fires once it put the answer to a form in place. */
function updated(form = compose()) {
    guestbook().querySelector('#guestbook-feed').dispatchEvent(new CustomEvent('live-list:update', {bubbles: true, detail: {form}}));
}

beforeAll(async () => {
    document.body.innerHTML = '<div id="guestbook" data-live-list></div>';
    await import('../../themes/default/src/js/guestbook.js');
});

beforeEach(() => {
    vi.clearAllMocks();
    window.hcaptcha = {reset: vi.fn()};
    window.smartCaptcha = {reset: vi.fn()};
    history.replaceState(null, '', '/guestbook/?page=3');
    guestbook().innerHTML = page({added: true});
    cancelled = vi.fn();
    compose().querySelector('[data-comment-reply-cancel]').addEventListener('click', cancelled);
});

describe('an entry written', () => {
    it('empties the form, answers nobody and renews the captchas', () => {
        updated();

        expect(clearEditor).toHaveBeenCalledWith(compose().querySelector('[data-editor]'));
        expect(cancelled).toHaveBeenCalled();
        expect(window.hcaptcha.reset).toHaveBeenCalled();
        expect(window.smartCaptcha.reset).toHaveBeenCalled();
    });

    it('sends the next one from the page the list is on now', () => {
        updated();

        expect(compose().getAttribute('action')).toBe('/guestbook/?page=3');
    });
});

describe('an entry the server sent back', () => {
    it('keeps the text, but renews the captchas, the answers they gave being used', () => {
        guestbook().querySelector('#guestbook-feed').removeAttribute('data-guestbook-added');

        updated();

        expect(clearEditor).not.toHaveBeenCalled();
        expect(cancelled).not.toHaveBeenCalled();
        expect(window.hcaptcha.reset).toHaveBeenCalled();
    });
});

describe('another form of the guestbook', () => {
    it('is no concern of the form of an entry, beyond the page it sends from', () => {
        updated(guestbook().querySelector('#delete'));

        expect(clearEditor).not.toHaveBeenCalled();
        expect(window.hcaptcha.reset).not.toHaveBeenCalled();
        expect(compose().getAttribute('action')).toBe('/guestbook/?page=3');
    });
});

describe('a captcha', () => {
    it('is left alone when its script is not on the page', () => {
        delete window.hcaptcha;
        compose().querySelector('.smart-captcha').remove();

        updated();

        expect(window.smartCaptcha.reset).not.toHaveBeenCalled();
        expect(clearEditor).toHaveBeenCalled();
    });
});
