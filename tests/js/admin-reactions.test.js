import { beforeEach, describe, expect, it, vi } from 'vitest';

/** A row of the set (admin/reaction-row.twig); empty, it is the template of a new one. */
const row = (code = '') => `
    <li data-reaction-row data-code="${code}">
        <input type="hidden" name="allowed[]" value="${code}">
        <img src="${code ? `/smilies/${code}.gif` : ''}" alt=""><code>${code}</code>
        <button type="button" data-reaction-op="up">Up</button>
        <button type="button" data-reaction-op="down">Down</button>
        <button type="button" data-reaction-op="remove">Remove</button>
    </li>`;

const offer = code => `<button type="button" data-reaction-add="${code}" data-picture="/smilies/${code}.gif">${code}</button>`;

/** The set of reactions of the settings (admin/reaction-settings.twig), of the codes given. */
async function load(codes, limit = 3) {
    vi.resetModules();
    document.body.innerHTML = `
        <div data-reaction-set data-limit="${limit}">
            <ol data-reaction-chosen>${codes.map(row).join('')}</ol>
            <p data-reaction-empty>None</p>
            <p role="status" data-reaction-status></p>
            <input type="search" data-reaction-search>
            <div>${['like', 'love', 'laugh', 'angry'].map(offer).join('')}</div>
            <template data-reaction-template>${row()}</template>
        </div>`;
    await import('../../themes/default/src/admin/js/reaction-settings.ts');
}

const chosen = () => [...document.querySelectorAll('[data-reaction-chosen] [data-reaction-row]')].map(item => item.dataset.code);
const rowOf = code => document.querySelector(`[data-reaction-chosen] [data-code="${code}"]`);
const button = (code, op) => rowOf(code).querySelector(`[data-reaction-op="${op}"]`);
const offered = code => document.querySelector(`[data-reaction-add="${code}"]`);
const search = () => document.querySelector('[data-reaction-search]');

describe('the set of reactions', () => {
    beforeEach(async () => {
        await load(['like', 'love']);
    });

    it('offers the smilies not chosen yet, and moves no row past the ends', () => {
        expect(offered('like').disabled).toBe(true);
        expect(offered('like').getAttribute('aria-pressed')).toBe('true');
        expect(offered('laugh').disabled).toBe(false);
        expect(button('like', 'up').disabled).toBe(true);
        expect(button('love', 'down').disabled).toBe(true);
        expect(document.querySelector('[data-reaction-empty]').hidden).toBe(true);
    });

    it('takes a smiley at its end, sent with the form, and says which', () => {
        offered('laugh').click();

        expect(chosen()).toEqual(['like', 'love', 'laugh']);
        const added = rowOf('laugh');
        expect(added.querySelector('input').value).toBe('laugh');
        expect(added.querySelector('img').getAttribute('src')).toBe('/smilies/laugh.gif');
        expect(added.querySelector('code').textContent).toBe('laugh');
        expect(document.querySelector('[data-reaction-status]').textContent).toBe('laugh');
        expect(button('love', 'down').disabled).toBe(false);
    });

    it('takes no more than its limit', () => {
        offered('laugh').click();

        expect(offered('angry').disabled).toBe(true);
        offered('angry').click();
        expect(chosen()).toHaveLength(3);
    });

    it('moves a row up and down, the focus kept on the button, or on the other when it can go no further', () => {
        button('love', 'up').click();
        expect(chosen()).toEqual(['love', 'like']);
        expect(document.activeElement).toBe(button('love', 'down'));

        button('love', 'down').click();
        expect(chosen()).toEqual(['like', 'love']);
        expect(document.activeElement).toBe(button('love', 'up'));
    });

    it('removes a row, the focus on the next one, or on the search after the last', () => {
        button('like', 'remove').click();
        expect(chosen()).toEqual(['love']);
        expect(document.activeElement).toBe(button('love', 'remove'));
        expect(offered('like').disabled).toBe(false);

        button('love', 'remove').click();
        expect(chosen()).toEqual([]);
        expect(document.activeElement).toBe(search());
        expect(document.querySelector('[data-reaction-empty]').hidden).toBe(false);
    });

    it('keeps the smilies whose code holds what is searched, and sends nothing on Enter', () => {
        search().value = ' LA ';
        search().dispatchEvent(new Event('input'));

        expect(['like', 'love', 'laugh', 'angry'].filter(code => !offered(code).hidden)).toEqual(['laugh']);

        const enter = new KeyboardEvent('keydown', {key: 'Enter', cancelable: true});
        search().dispatchEvent(enter);
        expect(enter.defaultPrevented).toBe(true);
    });
});

describe('an empty set', () => {
    it('says that members cannot react', async () => {
        await load([]);

        expect(document.querySelector('[data-reaction-empty]').hidden).toBe(false);
    });
});
