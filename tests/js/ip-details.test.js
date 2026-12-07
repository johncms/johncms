import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { fakeServer, html, settle } from './support/server.js';

// The side panel of Bootstrap and the toasts are not what is tested: their calls are recorded.
const offcanvas = vi.hoisted(() => ({show: vi.fn()}));
vi.mock('bootstrap', () => ({Offcanvas: {getOrCreateInstance: () => offcanvas}}));
vi.mock('../../themes/default/src/js/toast.ts', () => ({toast: vi.fn()}));

const {toast} = await import('../../themes/default/src/js/toast.ts');

const clipboard = vi.hoisted(() => ({writeText: null}));

/** The details as the controller answers them (online/public/components/ip-details.twig). */
const details = ip => `
    <h1>The page around them</h1>
    <div class="site-ip-details__content" data-site-ip-details-content>
        <span>${ip}</span>
        <button type="button" hidden data-copy-ip="${ip}" data-copy-success="Copied" data-copy-error="Failed">Copy</button>
    </div>`;

let server;

const panel = () => document.querySelector('[data-site-ip-details-panel]');
const panelBody = () => panel().querySelector('.offcanvas-body');
const linkOf = ip => document.querySelector(`a[data-site-ip-details-open][href="/online/ip/${ip}"]`);
const pageCopy = () => document.querySelector('main [data-copy-ip]');

/**
 * Clicks the element; what the script did with the click is noted as it reaches the window, and
 * the browser is kept from following a link then, which happy-dom would load.
 */
function click(element, options = {}) {
    let prevented = false;
    window.addEventListener('click', event => {
        prevented = event.defaultPrevented;
        event.preventDefault();
    }, {once: true});
    element.dispatchEvent(new MouseEvent('click', {bubbles: true, cancelable: true, button: 0, ...options}));

    return {defaultPrevented: prevented};
}

beforeAll(async () => {
    Object.defineProperty(navigator, 'clipboard', {
        configurable: true,
        get: () => clipboard.writeText ? {writeText: clipboard.writeText} : undefined,
    });
    clipboard.writeText = vi.fn(async () => {});

    // The list of who is online (online/public/layout.twig) with the button to copy of the page of
    // an address (ip.twig) above it.
    document.body.innerHTML = `
        <main>
            <button type="button" hidden data-copy-ip="10.0.0.1" data-copy-success="Copied" data-copy-error="Failed">Copy</button>
            <a href="/online/ip/1.1.1.1" data-site-ip-details-open>1.1.1.1</a>
            <a href="/online/ip/2.2.2.2" data-site-ip-details-open>2.2.2.2</a>
            <a href="/online/ip/3.3.3.3" data-site-ip-details-open target="_blank">3.3.3.3</a>
        </main>
        <div class="offcanvas" data-site-ip-details-panel>
            <div class="offcanvas-header"><h2>IP details</h2></div>
            <div class="offcanvas-body"></div>
        </div>
        <template data-site-ip-details-loading><div>Loading</div></template>
        <template data-site-ip-details-error><p role="alert">Could not load</p><a href="#">Open the page</a></template>`;
    await import('../../themes/default/src/js/ip-details.js');
});

beforeEach(() => {
    vi.clearAllMocks();
    clipboard.writeText = vi.fn(async () => {});
    server = fakeServer(request => html(details(request.url.split('/').at(-1))));
});

describe('the details of an address', () => {
    it('open in the panel, a spinner first, the page around them left out', async () => {
        const event = click(linkOf('1.1.1.1'));

        expect(event.defaultPrevented).toBe(true);
        expect(offcanvas.show).toHaveBeenCalledWith(linkOf('1.1.1.1'));
        expect(panelBody().textContent.trim()).toBe('Loading');
        expect(panelBody().getAttribute('aria-busy')).toBe('true');

        await settle();

        expect(server.requests[0].url).toBe('https://site.test/online/ip/1.1.1.1');
        expect(server.requests[0].headers.get('X-Requested-With')).toBe('XMLHttpRequest');
        expect(panelBody().querySelector('[data-site-ip-details-content]').textContent).toContain('1.1.1.1');
        expect(panelBody().textContent).not.toContain('The page around them');
        expect(panelBody().hasAttribute('aria-busy')).toBe(false);
    });

    it('show those of the last link clicked when an earlier answer comes late', async () => {
        let late;
        server.handler = request => request.url.endsWith('1.1.1.1')
            ? new Promise(resolve => { late = () => resolve(html(details('1.1.1.1'))); })
            : html(details('2.2.2.2'));

        click(linkOf('1.1.1.1'));
        click(linkOf('2.2.2.2'));
        await settle();
        late();
        await settle();

        expect(panelBody().textContent).toContain('2.2.2.2');
        expect(panelBody().textContent).not.toContain('1.1.1.1');
        expect(panelBody().hasAttribute('aria-busy')).toBe(false);
        expect(fetch.mock.calls[0][1].signal.aborted).toBe(true);
    });

    it('say they could not be loaded, with a link to their page, when the server fails', async () => {
        // Whatever the page of the error holds.
        server.handler = () => html(details('2.2.2.2'), {status: 500});

        click(linkOf('2.2.2.2'));
        await settle();

        expect(panelBody().querySelector('[role="alert"]').textContent).toBe('Could not load');
        expect(panelBody().querySelector('a').getAttribute('href')).toBe('https://site.test/online/ip/2.2.2.2');
        expect(panelBody().hasAttribute('aria-busy')).toBe(false);
    });

    it('say the same when the answer holds no details', async () => {
        server.handler = () => html('<p>Signed out</p>');

        click(linkOf('2.2.2.2'));
        await settle();

        expect(panelBody().querySelector('[role="alert"]')).not.toBeNull();
    });

    it('are left to the browser on a click with a modifier, another button, or a link to another tab', async () => {
        for (const options of [{ctrlKey: true}, {metaKey: true}, {shiftKey: true}, {altKey: true}, {button: 1}]) {
            expect(click(linkOf('1.1.1.1'), options).defaultPrevented).toBe(false);
        }
        expect(click(linkOf('3.3.3.3')).defaultPrevented).toBe(false);
        await settle();

        expect(server.requests).toHaveLength(0);
        expect(offcanvas.show).not.toHaveBeenCalled();
    });
});

describe('the panel closed', () => {
    it('stops the request on its way', async () => {
        server.handler = () => new Promise(() => {});
        click(linkOf('1.1.1.1'));

        panel().dispatchEvent(new Event('hide.bs.offcanvas'));
        await settle();

        expect(fetch.mock.calls[0][1].signal.aborted).toBe(true);
    });

    it('is emptied and gives the focus back to the link that opened it', async () => {
        click(linkOf('2.2.2.2'));
        await settle();

        panel().dispatchEvent(new Event('hidden.bs.offcanvas'));

        expect(panelBody().childElementCount).toBe(0);
        expect(panelBody().hasAttribute('aria-busy')).toBe(false);
        expect(document.activeElement).toBe(linkOf('2.2.2.2'));
    });
});

describe('copying an address', () => {
    it('is offered on the page and in the details loaded', async () => {
        expect(pageCopy().hidden).toBe(false);

        click(linkOf('1.1.1.1'));
        await settle();

        expect(panelBody().querySelector('[data-copy-ip]').hidden).toBe(false);
    });

    it('puts the address on the clipboard and says so', async () => {
        click(linkOf('1.1.1.1'));
        await settle();

        panelBody().querySelector('[data-copy-ip]').click();
        await settle();

        expect(clipboard.writeText).toHaveBeenCalledWith('1.1.1.1');
        expect(toast).toHaveBeenCalledWith('Copied');
    });

    it('says when the clipboard refused it', async () => {
        clipboard.writeText = vi.fn(async () => {
            throw new DOMException('Denied', 'NotAllowedError');
        });

        pageCopy().click();
        await settle();

        expect(toast).toHaveBeenCalledWith('Failed', {type: 'error'});
    });

    it('is not offered where the browser has no clipboard', async () => {
        clipboard.writeText = null;

        click(linkOf('2.2.2.2'));
        await settle();

        expect(panelBody().querySelector('[data-copy-ip]').hidden).toBe(true);
    });
});
