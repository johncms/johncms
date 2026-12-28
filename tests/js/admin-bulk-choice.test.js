import { beforeAll, expect, it, vi } from 'vitest';

// The number of the chosen pictures in the bar of the avatars and the smilies.

beforeAll(async () => {
    document.body.innerHTML = `
        <form data-bulk-choice id="empty"></form>
        <form data-bulk-choice id="form">
            <input type="checkbox" name="ids[]" value="1">
            <input type="checkbox" name="ids[]" value="2">
            <span data-count-label="Selected: %d"></span>
            <button type="reset"></button>
        </form>`;
    await import('../../themes/default/src/admin/js/bulk-choice');
});

it('counts the chosen pictures, those restored by the browser and the cleared ones too', async () => {
    const [first, second] = document.querySelectorAll('input');
    const text = () => document.querySelector('[data-count-label]').textContent;

    expect(text()).toBe('Selected: 0');
    first.click();
    expect(text()).toBe('Selected: 1');

    second.checked = true;
    window.dispatchEvent(new Event('pageshow'));
    expect(text()).toBe('Selected: 2');

    document.querySelector('[type="reset"]').click();
    await vi.waitFor(() => expect(text()).toBe('Selected: 0'));
});
