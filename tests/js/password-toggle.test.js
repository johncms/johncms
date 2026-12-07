import { beforeAll, describe, expect, it } from 'vitest';

const button = () => document.querySelector('[data-password-toggle][aria-controls="password"]');
const field = () => document.getElementById('password');

beforeAll(async () => {
    // A field of a form of sign-in (auth/public/components/password-input.twig), and a button
    // that names no field on the page.
    document.body.innerHTML = `
        <input type="password" id="password" value="secret">
        <button type="button" data-password-toggle hidden aria-controls="password" aria-pressed="false"
                aria-label="Show password" title="Show password" data-label-show="Show password" data-label-hide="Hide password"></button>
        <button type="button" id="lost" data-password-toggle hidden aria-controls="missing"></button>`;
    await import('../../themes/default/src/js/password-toggle.js');
});

describe('the button of a password field', () => {
    it('is shown where it has a field to work on, and not elsewhere', () => {
        expect(button().hidden).toBe(false);
        expect(document.getElementById('lost').hidden).toBe(true);
    });

    it('shows what was typed, and hides it again', () => {
        button().click();

        expect(field().type).toBe('text');
        expect(button().getAttribute('aria-pressed')).toBe('true');
        expect(button().getAttribute('aria-label')).toBe('Hide password');
        expect(button().title).toBe('Hide password');

        button().click();

        expect(field().type).toBe('password');
        expect(button().getAttribute('aria-pressed')).toBe('false');
        expect(button().getAttribute('aria-label')).toBe('Show password');
    });
});
