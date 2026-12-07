import { beforeAll, describe, expect, it, vi } from 'vitest';

// What the layout loads before the script: Prism, flatpickr and jQuery as globals.
const highlighted = vi.hoisted(() => []);
const pickers = vi.hoisted(() => []);

const button = () => document.querySelector('.to-top');

/** Scrolls the page to the given height, as the visitor does. */
function scrollTo(top) {
    Object.defineProperty(window, 'scrollY', {configurable: true, value: top});
    window.dispatchEvent(new Event('scroll'));
}

beforeAll(async () => {
    await import('../../themes/default/src/js/globals.ts');
    window.Prism = {highlightAllUnder: element => highlighted.push(element)};
    window.flatpickr = (selector, options) => pickers.push([selector, options]);
    Object.defineProperty(document.documentElement, 'scrollHeight', {configurable: true, value: 3000});
    Object.defineProperty(document.body, 'scrollHeight', {configurable: true, value: 2900});
    // The button of the layout (layouts/default.twig) and two texts with code (mail/chat-messages.twig).
    document.body.innerHTML = `
        <div class="post-body" id="first"><pre><code>a</code></pre></div>
        <div class="post-body" id="second"></div>
        <div class="to-top to-top_hidden"></div>`;
    await import('../../themes/default/src/js/main.ts');
    await new Promise(resolve => setTimeout(resolve, 0));
});

describe('the texts of the posts', () => {
    it('have their code highlighted, each on its own', () => {
        expect(window.Prism.manual).toBe(true);
        expect(highlighted.map(element => element.id)).toEqual(['first', 'second']);
    });
});

describe('the fields of a date', () => {
    it('get a calendar, with the time where it is asked for', () => {
        expect(pickers).toEqual([
            ['.flatpickr', {dateFormat: 'd.m.Y'}],
            ['.flatpickr_time', {dateFormat: 'd.m.Y H:i', enableTime: true}],
        ]);
    });
});

describe('the button of the page', () => {
    it('leads down at the top of a long page, and up once the page is scrolled', () => {
        scrollTo(0);
        expect([...button().classList]).toEqual(['to-top', 'to-bottom']);

        scrollTo(50);
        expect([...button().classList]).toEqual(['to-top', 'to-header']);

        scrollTo(10);
        expect([...button().classList]).toEqual(['to-top', 'to-bottom']);
    });

    it('scrolls the page down, or up, smoothly', () => {
        vi.spyOn(window, 'scrollTo').mockImplementation(() => {});
        scrollTo(0);
        button().click();
        expect(window.scrollTo).toHaveBeenLastCalledWith({top: 2900, behavior: 'smooth'});

        scrollTo(500);
        button().click();
        expect(window.scrollTo).toHaveBeenLastCalledWith({top: 0, behavior: 'smooth'});
    });

    it('stays hidden on a page too short to scroll', () => {
        Object.defineProperty(document.documentElement, 'scrollHeight', {configurable: true, value: 100});
        button().className = 'to-top to-top_hidden';

        scrollTo(0);

        expect([...button().classList]).toEqual(['to-top', 'to-top_hidden']);
    });
});
