import { describe, expect, it, vi } from 'vitest';
import { fakeServer, html, settle } from './support/server.js';

/** The gallery of icons of the style guide of the panel, and the sprite it reads them from. */
const markup = query => `
    <div data-admin-icon-gallery data-sprite="/icons/admin.svg" data-copy-label="Copy" data-copied-label="Copied"
         data-error-message="Something failed">
        <input type="search" value="${query}">
        <div data-icon-grid></div>
        <p data-icon-status hidden></p>
    </div>`;
const sprite = '<svg xmlns="http://www.w3.org/2000/svg"><symbol id="bell"></symbol><symbol id="bell-off"></symbol><symbol id="sun"></symbol></svg>';

async function load({answer = () => html(sprite), query = '', clipboard = true} = {}) {
    vi.resetModules();
    const server = fakeServer(answer);
    const writeText = vi.fn(async () => {});
    Object.defineProperty(navigator, 'clipboard', {configurable: true, value: clipboard ? {writeText} : undefined});
    vi.spyOn(console, 'error').mockImplementation(() => {});
    document.body.innerHTML = markup(query);
    await import('../../themes/default/src/admin/js/icon-gallery.js');
    await settle();

    return {server, writeText};
}

const buttons = () => [...document.querySelectorAll('[data-icon-name]')];
const shown = () => buttons().filter(button => !button.hidden).map(button => button.dataset.iconName);
const status = () => document.querySelector('[data-icon-status]');

function search(query) {
    const input = document.querySelector('input[type="search"]');
    input.value = query;
    input.dispatchEvent(new Event('input'));
}

describe('the gallery of icons of the panel', () => {
    it('shows every icon of the sprite, drawn from it', async () => {
        const {server} = await load();

        expect(server.requests[0].url).toBe('https://site.test/icons/admin.svg');
        expect(shown()).toEqual(['bell', 'bell-off', 'sun']);
        expect(buttons()[0].querySelector('use').getAttribute('href')).toBe('/icons/admin.svg#bell');
        expect(buttons()[0].title).toBe('Copy');
    });

    it('keeps those whose name holds what is searched, from the start too', async () => {
        await load({query: 'sun'});
        expect(shown()).toEqual(['sun']);

        search(' OFF ');
        expect(shown()).toEqual(['bell-off']);
    });

    it('copies the line that includes an icon, and says so on it for a while', async () => {
        const {writeText} = await load();
        vi.useFakeTimers();
        const name = () => buttons()[2].querySelector('.admin-guide-icons__name');

        buttons()[2].click();
        await vi.advanceTimersByTimeAsync(0);

        expect(writeText).toHaveBeenCalledWith("{% include '@admin/components/ui/icon.twig' with {name: 'sun'} only %}");
        expect(name().textContent).toBe('Copied');
        await vi.advanceTimersByTimeAsync(1200);
        expect(name().textContent).toBe('sun');
        vi.useRealTimers();
    });

    it('says when the clipboard refused', async () => {
        const {writeText} = await load();
        writeText.mockRejectedValue(new DOMException('Denied', 'NotAllowedError'));

        buttons()[0].click();
        await settle();

        expect(status().textContent).toBe('Something failed');
        expect(status().hidden).toBe(false);
    });

    it('copies nothing where the browser has no clipboard', async () => {
        await load({clipboard: false});

        buttons()[0].click();
        await settle();

        expect(status().hidden).toBe(true);
    });

    it('says when the sprite could not be had', async () => {
        await load({answer: () => html('Not found', {status: 404})});

        expect(buttons()).toHaveLength(0);
        expect(status().textContent).toBe('Something failed');
        expect(status().hidden).toBe(false);
    });
});
