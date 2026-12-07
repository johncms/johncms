import { beforeAll, describe, expect, it } from 'vitest';

const CLAMPED = 'site-profile__about--clamped';

/** "About myself" of a profile (profile/public/view.twig), its text so high once cut. */
const about = (id, height) => `
    <div class="site-profile__about" id="${id}" data-profile-about data-expand-label="Expand" data-collapse-label="Collapse">
        <div class="site-profile__about-body" data-height="${height}">Text</div>
    </div>`;

beforeAll(async () => {
    // happy-dom lays nothing out: the cut text is 100 px high, the whole one as the test says.
    Object.defineProperty(HTMLElement.prototype, 'clientHeight', {configurable: true, get: () => 100});
    Object.defineProperty(HTMLElement.prototype, 'scrollHeight', {configurable: true, get() {
        return Number(this.dataset.height ?? 0);
    }});
    document.body.innerHTML = about('long', 400) + about('short', 148);
    await import('../../themes/default/src/js/profile-about.js');
});

describe('a long text about oneself', () => {
    const long = () => document.getElementById('long');
    const toggle = () => long().querySelector('button');

    it('is cut, with a button to open it', () => {
        expect(long().classList.contains(CLAMPED)).toBe(true);
        expect(toggle().textContent).toBe('Expand');
        expect(toggle().getAttribute('aria-expanded')).toBe('false');
    });

    it('opens and closes by the button', () => {
        toggle().click();

        expect(long().classList.contains(CLAMPED)).toBe(false);
        expect(toggle().textContent).toBe('Collapse');
        expect(toggle().getAttribute('aria-expanded')).toBe('true');

        toggle().click();

        expect(long().classList.contains(CLAMPED)).toBe(true);
        expect(toggle().textContent).toBe('Expand');
    });
});

describe('a text that a cut would barely shorten', () => {
    it('stays whole, without a button', () => {
        const short = document.getElementById('short');

        expect(short.classList.contains(CLAMPED)).toBe(false);
        expect(short.querySelector('button')).toBeNull();
    });
});
