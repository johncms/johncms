import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

// The page that finishes an update of the site: the button starts it, the script asks whether it
// still goes on and opens the page again with the result.

let status;
let post;
let reload;

function page(running = false) {
    document.body.innerHTML = `
        <div data-system-update data-status-url="/admin/update/status"${running ? ' data-running' : ''}>
            <div data-system-update-progress role="status"${running ? '' : ' hidden'}></div>
            ${running ? '' : `<div class="d-flex" data-system-update-idle>
                <form action="/admin/update/run" method="post" data-system-update-form>
                    <input type="hidden" name="command" value="system:update">
                    <button type="submit">Update</button>
                </form>
            </div>`}
        </div>`;
}

const answer = (running, options = {}) => ({ok: true, status: 200, redirected: false, json: async () => ({running}), ...options});
const tick = () => vi.advanceTimersByTimeAsync(3000);

function press() {
    document.querySelector('form').dispatchEvent(new Event('submit', {bubbles: true, cancelable: true}));
}

beforeEach(() => {
    vi.resetModules();
    vi.useFakeTimers();
    status = vi.fn(async () => answer(true));
    post = Promise.withResolvers();
    reload = vi.spyOn(window.location, 'reload').mockImplementation(() => {});
    vi.stubGlobal('fetch', vi.fn((url, init) => (init.method === 'POST' ? post.promise : status(url, init))));
});

afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
});

describe('the update page', () => {
    it('starts the update, shows the progress and opens the page again at the end', async () => {
        page();
        await import('../../themes/default/src/admin/js/system-update.ts');
        press();

        expect(fetch.mock.calls[0][0]).toContain('/admin/update/run');
        expect(fetch.mock.calls[0][1].body.get('command')).toBe('system:update');
        expect(document.querySelector('[data-system-update-progress]').hidden).toBe(false);
        expect(document.querySelector('[data-system-update-idle]').classList.contains('d-none')).toBe(true);

        await tick();
        expect(reload).not.toHaveBeenCalled();

        status.mockResolvedValue(answer(false));
        await tick();
        expect(reload).toHaveBeenCalledOnce();
    });

    it('does not take an update that has not begun yet for a finished one', async () => {
        page();
        status.mockResolvedValue(answer(false));
        await import('../../themes/default/src/admin/js/system-update.ts');
        press();

        await tick();
        expect(reload).not.toHaveBeenCalled();

        post.resolve({});
        await tick();
        expect(reload).toHaveBeenCalledOnce();
    });

    it('goes on asking when the request was cut off or the site answers with an error', async () => {
        page();
        await import('../../themes/default/src/admin/js/system-update.ts');
        press();
        post.reject(new TypeError('cut off'));

        status.mockResolvedValueOnce(answer(false, {ok: false, status: 503}));
        await tick();
        status.mockRejectedValueOnce(new TypeError('network'));
        await tick();
        await tick();
        expect(status).toHaveBeenCalledTimes(3);
        expect(reload).not.toHaveBeenCalled();
    });

    it('follows an update started elsewhere, and leaves when the visitor is signed out', async () => {
        page(true);
        await import('../../themes/default/src/admin/js/system-update.ts');

        await tick();
        expect(reload).not.toHaveBeenCalled();

        status.mockResolvedValue(answer(false, {redirected: true}));
        await tick();
        expect(reload).toHaveBeenCalledOnce();
    });
});
