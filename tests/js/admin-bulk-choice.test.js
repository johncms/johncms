import { beforeEach, expect, it, vi } from 'vitest';

// The choice of the avatars and the smilies: the number in the bar and the box of the whole page.

beforeEach(async () => {
    vi.resetModules();
    document.body.innerHTML = `
        <form data-bulk-choice id="empty"></form>
        <form data-bulk-choice id="form">
            <div data-choice-all hidden><input type="checkbox" id="all"></div>
            <input type="checkbox" name="ids[]" value="1">
            <input type="checkbox" name="ids[]" value="2">
            <span data-count-label="Selected: %d"></span>
            <button type="reset"></button>
        </form>`;
    await import('../../themes/default/src/admin/js/bulk-choice');
});

const boxes = () => [...document.querySelectorAll('input[name="ids[]"]')];
const all = () => document.getElementById('all');
const text = () => document.querySelector('[data-count-label]').textContent;

it('counts the chosen pictures, those restored by the browser and the cleared ones too', async () => {
    expect(text()).toBe('Selected: 0');
    boxes()[0].click();
    expect(text()).toBe('Selected: 1');

    boxes()[1].checked = true;
    window.dispatchEvent(new Event('pageshow'));
    expect(text()).toBe('Selected: 2');

    document.querySelector('[type="reset"]').click();
    await vi.waitFor(() => expect(text()).toBe('Selected: 0'));
    expect(all().checked).toBe(false);
});

it('ticks and clears the whole page', () => {
    expect(document.querySelector('[data-choice-all]').hidden).toBe(false);

    all().click();
    expect(boxes().every(box => box.checked)).toBe(true);
    expect(text()).toBe('Selected: 2');

    boxes()[0].click();
    expect([all().checked, all().indeterminate]).toEqual([false, true]);

    all().click();
    all().click();
    expect(boxes().some(box => box.checked)).toBe(false);
});
