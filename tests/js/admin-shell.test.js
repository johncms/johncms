import { beforeAll, beforeEach, describe, expect, it } from 'vitest';

const root = document.documentElement.classList;

// The frame of the panel (admin/layouts/base.twig): the sidebar, folded on a wide screen and a
// drawer on a narrow one. The visitor folded it on an earlier page.
beforeAll(async () => {
    document.documentElement.className = 'admin-sidebar-folded';
    document.body.innerHTML = `
        <button type="button" data-admin-nav-open aria-expanded="false">Menu</button>
        <aside class="admin-sidebar">
            <button type="button" data-admin-nav-close>×</button>
            <a href="/admin/" data-tip="Dashboard"><span>Dashboard</span></a>
            <button type="button" data-admin-sidebar-fold><span>Fold</span></button>
        </aside>`;
    await import('../../themes/default/src/admin/js/shell.js');
});

beforeEach(() => {
    localStorage.clear();
});

const tip = () => document.querySelector('[data-tip]');

describe('the sidebar', () => {
    it('names its links in a tooltip while it is folded', () => {
        expect(tip().getAttribute('title')).toBe('Dashboard');
    });

    it('unfolds and folds again, the choice kept for the next pages', () => {
        localStorage.setItem('johncms.admin.sidebar', 'folded');

        document.querySelector('[data-admin-sidebar-fold] span').click();

        expect(root.contains('admin-sidebar-folded')).toBe(false);
        expect(tip().hasAttribute('title')).toBe(false);
        expect(localStorage.getItem('johncms.admin.sidebar')).toBeNull();

        document.querySelector('[data-admin-sidebar-fold]').click();

        expect(root.contains('admin-sidebar-folded')).toBe(true);
        expect(tip().getAttribute('title')).toBe('Dashboard');
        expect(localStorage.getItem('johncms.admin.sidebar')).toBe('folded');
    });
});

describe('the drawer on a narrow screen', () => {
    const opener = () => document.querySelector('[data-admin-nav-open]');

    it('opens by its button and closes by the button inside', () => {
        opener().click();
        expect(root.contains('admin-nav-open')).toBe(true);
        expect(opener().getAttribute('aria-expanded')).toBe('true');

        document.querySelector('[data-admin-nav-close]').click();
        expect(root.contains('admin-nav-open')).toBe(false);
        expect(opener().getAttribute('aria-expanded')).toBe('false');
    });

    it('closes on Escape, and only on it', () => {
        opener().click();

        document.dispatchEvent(new KeyboardEvent('keydown', {key: 'Enter'}));
        expect(root.contains('admin-nav-open')).toBe(true);

        document.dispatchEvent(new KeyboardEvent('keydown', {key: 'Escape'}));
        expect(root.contains('admin-nav-open')).toBe(false);
    });
});
