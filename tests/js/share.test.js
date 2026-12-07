import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('../../themes/default/src/js/toast.ts', () => ({announce: vi.fn(), toast: vi.fn()}));

const {announce, toast} = await import('../../themes/default/src/js/toast.ts');

/** The button to share (components/share.twig). */
const markup = `
    <details class="site-popover" data-share data-share-url="/forum/7" data-share-title="A topic"
             data-share-copied="Link copied" data-share-error="Could not copy">
        <summary>Share</summary>
        <ul>
            <li data-share-copy-item hidden><button type="button" data-share-copy><span data-share-copy-label>Copy link</span></button></li>
            <li data-share-copy-item hidden><hr></li>
            <li><a href="https://social.test/share">Social</a></li>
        </ul>
    </details>`;

/**
 * Loads the script in a browser that has, or not, the share sheet (a phone has it, and so do some
 * browsers of a computer), a touch screen and a clipboard.
 */
async function load({sheet = false, touch = sheet, clipboard = true, share = vi.fn(async () => {})} = {}) {
    vi.resetModules();
    vi.stubGlobal('matchMedia', () => ({matches: touch}));
    Object.defineProperty(navigator, 'share', {configurable: true, value: sheet ? share : undefined});
    const writeText = vi.fn(async () => {});
    Object.defineProperty(navigator, 'clipboard', {configurable: true, value: clipboard ? {writeText} : undefined});
    document.body.innerHTML = markup;
    await import('../../themes/default/src/js/share.ts');

    return {share, writeText};
}

const details = () => document.querySelector('details[data-share]');
const label = () => document.querySelector('[data-share-copy-label]');
const copyItems = () => [...document.querySelectorAll('[data-share-copy-item]')];

function click(element) {
    const event = new MouseEvent('click', {bubbles: true, cancelable: true, button: 0});
    element.dispatchEvent(event);

    return event;
}

afterEach(() => {
    vi.useRealTimers();
});

describe('copying the link', () => {
    it('is offered where the clipboard can be written, and not elsewhere', async () => {
        await load();
        expect(copyItems().every(item => !item.hidden)).toBe(true);

        await load({clipboard: false});
        expect(copyItems().every(item => item.hidden)).toBe(true);
    });

    it('copies the full address, says so, and closes the popover after a while', async () => {
        const {writeText} = await load();
        vi.useFakeTimers();
        details().open = true;

        document.querySelector('[data-share-copy]').click();
        await vi.advanceTimersByTimeAsync(0);

        expect(writeText).toHaveBeenCalledWith('https://site.test/forum/7');
        expect(label().textContent).toBe('Link copied');
        expect(announce).toHaveBeenCalledWith('Link copied');

        await vi.advanceTimersByTimeAsync(1499);
        expect(details().open).toBe(true);
        await vi.advanceTimersByTimeAsync(1);
        expect(details().open).toBe(false);
        expect(label().textContent).toBe('Copy link');
    });

    it('waits the full while again after a second copy', async () => {
        await load();
        vi.useFakeTimers();
        details().open = true;

        document.querySelector('[data-share-copy]').click();
        await vi.advanceTimersByTimeAsync(1000);
        document.querySelector('[data-share-copy]').click();
        await vi.advanceTimersByTimeAsync(1000);

        expect(details().open).toBe(true);
    });

    it('says when the clipboard refused it, and closes the popover', async () => {
        const {writeText} = await load();
        writeText.mockRejectedValue(new DOMException('Denied', 'NotAllowedError'));
        vi.spyOn(console, 'error').mockImplementation(() => {});
        details().open = true;

        document.querySelector('[data-share-copy]').click();
        await new Promise(resolve => setTimeout(resolve, 0));

        expect(toast).toHaveBeenCalledWith('Could not copy', {type: 'error'});
        expect(details().open).toBe(false);
        expect(label().textContent).toBe('Copy link');
    });
});

describe('the share sheet of a phone', () => {
    it('opens in place of the popover, with the title and the full address', async () => {
        const {share} = await load({sheet: true});

        const event = click(details().querySelector('summary'));

        expect(event.defaultPrevented).toBe(true);
        expect(share).toHaveBeenCalledWith({title: 'A topic', url: 'https://site.test/forum/7'});
    });

    it('gives way to the popover when it fails, and not when the visitor closed it', async () => {
        const share = vi.fn(async () => {
            throw new DOMException('Closed', 'AbortError');
        });
        await load({sheet: true, share});
        click(details().querySelector('summary'));
        await new Promise(resolve => setTimeout(resolve, 0));
        expect(details().open).toBe(false);

        share.mockRejectedValue(new DOMException('Denied', 'NotAllowedError'));
        click(details().querySelector('summary'));
        await new Promise(resolve => setTimeout(resolve, 0));
        expect(details().open).toBe(true);
    });

    it('is not used on a screen with a mouse', async () => {
        const {share} = await load({sheet: true, touch: false});

        expect(click(details().querySelector('summary')).defaultPrevented).toBe(false);
        expect(share).not.toHaveBeenCalled();
    });
});
