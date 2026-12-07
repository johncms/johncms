import { beforeAll, describe, expect, it, vi } from 'vitest';

// The tooltip of Bootstrap is not what is tested: what it is made for is recorded.
const made = vi.hoisted(() => []);
vi.mock('bootstrap', () => ({Tooltip: {getOrCreateInstance: element => made.push(element)}}));

beforeAll(async () => {
    document.body.innerHTML = `
        <section id="comments">
            <span id="first" data-bs-toggle="tooltip" title="Edited">*</span>
        </section>
        <span title="Plain">plain</span>`;
    await import('../../themes/default/src/js/tooltips.ts');
});

describe('a tooltip', () => {
    it('is made for what asks for one', () => {
        expect(made).toEqual([document.getElementById('first')]);
    });

    it('is made for what a live list brings, within what it updated', () => {
        const comments = document.getElementById('comments');
        comments.insertAdjacentHTML('beforeend', '<span id="second" data-bs-toggle="tooltip" title="New">*</span>');
        document.body.insertAdjacentHTML('beforeend', '<span id="outside" data-bs-toggle="tooltip" title="Out">*</span>');

        comments.dispatchEvent(new CustomEvent('live-list:update', {bubbles: true, detail: {form: null}}));

        expect(made.map(element => element.id)).toEqual(['first', 'first', 'second']);
    });
});
