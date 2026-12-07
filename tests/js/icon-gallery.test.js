import { describe, expect, it, vi } from 'vitest';
import { fakeServer, html, settle } from './support/server.js';

/** The gallery of icons of the style guide, and the sprite it reads them from. */
const markup = `
    <div data-site-icon-gallery data-sprite="/icons/public.svg" data-copy-label="Copy" data-copied-label="Copied"
         data-error-message="Could not copy" data-load-error-message="Could not load">
        <input type="search">
        <div data-icon-grid></div>
        <p data-icon-status></p>
    </div>`;
const sprite = '<svg xmlns="http://www.w3.org/2000/svg"><symbol id="bell"></symbol><symbol id="bell-off"></symbol><symbol id="sun"></symbol></svg>';

async function load(answer = () => html(sprite), {query = ''} = {}) {
    vi.resetModules();
    const server = fakeServer(answer);
    const writeText = vi.fn(async () => {});
    Object.defineProperty(navigator, 'clipboard', {configurable: true, value: {writeText}});
    vi.spyOn(console, 'error').mockImplementation(() => {});
    document.body.innerHTML = markup.replace('<input type="search">', `<input type="search" value="${query}">`);
    await import('../../themes/default/src/js/icon-gallery.js');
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

describe('the gallery of icons', () => {
    it('shows every icon of the sprite, drawn from it', async () => {
        const {server} = await load();

        expect(server.requests[0].url).toBe('https://site.test/icons/public.svg');
        expect(shown()).toEqual(['bell', 'bell-off', 'sun']);
        expect(buttons()[0].querySelector('use').getAttribute('href')).toBe('/icons/public.svg#bell');
        expect(buttons()[0].title).toBe('Copy');
    });

    it('keeps those whose name holds what is searched', async () => {
        await load();

        search('  BELL ');
        expect(shown()).toEqual(['bell', 'bell-off']);

        search('off');
        expect(shown()).toEqual(['bell-off']);

        search('');
        expect(shown()).toHaveLength(3);
    });

    it('keeps from the start the search the browser kept in the field', async () => {
        await load(undefined, {query: 'sun'});

        expect(shown()).toEqual(['sun']);
    });

    it('copies the line that includes an icon in a template', async () => {
        const {writeText} = await load();

        buttons()[2].querySelector('span').click();
        await settle();

        expect(writeText).toHaveBeenCalledWith("{% include '@theme/components/icon.twig' with {name: 'sun'} only %}");
        expect(status().textContent).toBe('Copied: sun');
        expect(status().classList.contains('text-danger')).toBe(false);
    });

    it('says when the clipboard refused, and clears that once a copy works', async () => {
        const {writeText} = await load();
        writeText.mockRejectedValueOnce(new DOMException('Denied', 'NotAllowedError'));

        buttons()[0].click();
        await settle();
        expect(status().textContent).toBe('Could not copy');
        expect(status().classList.contains('text-danger')).toBe(true);

        buttons()[0].click();
        await settle();
        expect(status().classList.contains('text-danger')).toBe(false);
    });

    it('says when the sprite could not be had', async () => {
        await load(() => html('Not found', {status: 404}));

        expect(buttons()).toHaveLength(0);
        expect(status().textContent).toBe('Could not load');
        expect(status().classList.contains('text-danger')).toBe(true);
    });
});
