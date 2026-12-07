import { describe, expect, it, vi } from 'vitest';

vi.mock('bootstrap', () => ({Offcanvas: {getOrCreateInstance: () => ({show: vi.fn()})}}));

// The bell as the page draws it, with the number the browser saw on the page before: the script
// decides whether it rings as it loads, so each case is a file of its own.
describe('the bell', () => {
    it('stays quiet while as much is unread as the browser saw last', async () => {
        localStorage.setItem('siteNotificationsSeen', '3');
        document.body.innerHTML = `
            <a href="/notifications/" data-site-notifications data-site-notifications-count="3" data-site-notifications-open>
                <svg class="site-topbar__bell-icon"></svg>
            </a>
            <div data-site-notifications-panel></div>
            <template data-site-notifications-loading></template>`;

        await import('../../themes/default/src/js/notifications.js');

        expect(document.querySelector('[data-site-notifications]').classList.contains('site-topbar__bell--ring')).toBe(false);
        expect(localStorage.getItem('siteNotificationsSeen')).toBe('3');
    });
});
