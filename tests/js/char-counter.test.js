import { beforeAll, expect, it } from 'vitest';

const counter = id => document.querySelector(`[data-char-counter="${id}"]`);

beforeAll(async () => {
    document.body.innerHTML = `
        <input id="status" maxlength="50" value="Hello"><div data-char-counter="status">Max. 50</div>
        <input id="free" value="Hello"><div data-char-counter="free">No limit</div>
        <div data-char-counter="missing">Max. 10</div>`;
    await import('../../themes/default/src/js/char-counter.ts');
});

it('says how much of the limit is taken, and follows the typing', () => {
    expect(counter('status').textContent).toBe('5 / 50');

    const field = document.getElementById('status');
    field.value = 'Hello, world';
    field.dispatchEvent(new Event('input'));

    expect(counter('status').textContent).toBe('12 / 50');
});

it('leaves the text alone where there is no field or no limit', () => {
    expect(counter('free').textContent).toBe('No limit');
    expect(counter('missing').textContent).toBe('Max. 10');
});
