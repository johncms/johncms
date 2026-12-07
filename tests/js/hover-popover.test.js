import { beforeEach, describe, expect, it, vi } from 'vitest';

/** A popover of the moderators' details (components/moderator-meta.twig). */
const popover = id => `
    <details class="site-popover" id="${id}" data-site-popover data-hover-popover>
        <summary>Details</summary>
        <div>Who and when</div>
    </details>`;

async function load({mouse = true} = {}) {
    vi.resetModules();
    vi.stubGlobal('matchMedia', () => ({matches: mouse}));
    document.body.innerHTML = `<section id="list">${popover('first')}</section>`;
    await import('../../themes/default/src/js/hover-popover.ts');
}

const first = () => document.getElementById('first');
const enter = element => element.dispatchEvent(new MouseEvent('mouseenter'));
const leave = element => element.dispatchEvent(new MouseEvent('mouseleave'));

function click(element) {
    const event = new MouseEvent('click', {bubbles: true, cancelable: true, button: 0});
    element.dispatchEvent(event);

    return event;
}

describe('with a mouse', () => {
    beforeEach(async () => {
        vi.useFakeTimers();
        await load();
    });

    it('opens while the mouse is over it, and closes a moment after it left', () => {
        enter(first());
        expect(first().open).toBe(true);

        leave(first());
        vi.advanceTimersByTime(199);
        expect(first().open).toBe(true);
        vi.advanceTimersByTime(1);
        expect(first().open).toBe(false);
    });

    it('stays open when the mouse comes back in time', () => {
        enter(first());
        leave(first());
        vi.advanceTimersByTime(100);

        enter(first());
        vi.advanceTimersByTime(500);

        expect(first().open).toBe(true);
    });

    it('stays open after the mouse left once it was clicked', () => {
        enter(first());

        const event = click(first().querySelector('summary'));
        expect(event.defaultPrevented).toBe(true);
        expect(first().open).toBe(true);

        leave(first());
        vi.advanceTimersByTime(500);
        expect(first().open).toBe(true);
    });

    it('is left alone by the mouse once it was opened by a click', () => {
        first().open = true;

        enter(first());
        leave(first());
        vi.advanceTimersByTime(500);

        expect(first().open).toBe(true);
    });

    it('forgets the mouse once it was closed another way', () => {
        enter(first());
        first().open = false;
        first().dispatchEvent(new Event('toggle'));
        first().open = true;

        leave(first());
        vi.advanceTimersByTime(500);

        expect(first().open).toBe(true);
    });

    it('leaves a click to the browser while the mouse did not open it', () => {
        expect(click(first().querySelector('summary')).defaultPrevented).toBe(false);
    });

    it('does the same for the popovers a live list brings', () => {
        const list = document.getElementById('list');
        list.insertAdjacentHTML('beforeend', popover('second'));

        list.dispatchEvent(new CustomEvent('live-list:update', {bubbles: true, detail: {form: null}}));
        const second = document.getElementById('second');
        enter(second);

        expect(second.open).toBe(true);
    });
});

describe('on a touch screen', () => {
    it('is an ordinary popover', async () => {
        await load({mouse: false});

        enter(first());

        expect(first().open).toBe(false);
        expect(first().dataset.hoverReady).toBeUndefined();
    });
});
