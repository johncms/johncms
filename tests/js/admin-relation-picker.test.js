import { afterEach, describe, expect, it, vi } from 'vitest';
import { settle } from './support/server.js';
import { createRelationPicker } from '../../themes/default/src/admin/js/relation-picker.js';

/** The search of records (collections admin/components/relation-picker.twig). */
const markup = ({labels = false} = {}) => `
    <form id="form">
        <header class="admin-topbar"></header>
        <div data-relation-picker ${labels ? 'data-relation-singular="Record" data-relation-plural="Records"' : ''}
             data-relation-target="Choose the collection first" data-relation-context="Search in %s"
             data-relation-no-records="No records yet" data-relation-more="Refine the search" data-relation-loading="Wait"
             data-relation-invalid="Unavailable here" data-relation-unavailable="Unavailable record"
             data-relation-count-label="Selected: %d" data-relation-count-limit="Selected: %d of %d"
             data-relation-up="Up" data-relation-down="Down" data-relation-remove="Remove" data-empty="Nothing found">
            <label for="rel-query">Related</label>
            <template data-relation-icon="up"><i>up</i></template>
            <template data-relation-icon="down"><i>down</i></template>
            <template data-relation-icon="remove"><i>x</i></template>
            <template data-relation-icon="check"><i class="check"></i></template>
            <div data-relation-control>
                <div class="input-group">
                    <input type="search" id="rel-query" data-relation-input>
                    <button type="button" data-relation-clear hidden>Clear</button>
                </div>
                <div data-relation-popup hidden>
                    <div id="rel-results" role="listbox" data-relation-results hidden></div>
                    <div data-relation-footer hidden>
                        <span data-relation-count></span>
                        <button type="button" data-relation-done>Done</button>
                    </div>
                </div>
            </div>
            <p id="rel-status" data-relation-status></p>
            <p id="rel-warning" data-relation-warning hidden></p>
            <ul data-relation-selected hidden></ul>
        </div>
        <button type="button" id="elsewhere">Elsewhere</button>
    </form>`;

const records = [
    {code: '1', label: 'Alpha (#1)'},
    {code: '2', label: 'Beta'},
    {code: '3', label: 'Gamma (#3)'},
];

/**
 * A picker over a page that keeps its values in `state`; the search answers what `answer` gives
 * (the records by default), or waits while it is a function that takes the term.
 */
function create({multiple = false, values = [], options = records, target = {value: '7', label: 'Books'}, active = true, limit = 1000, labels = false, answer} = {}) {
    document.body.innerHTML = markup({labels});
    const state = {multiple, values: [...values], options, target, active, limit, accept: true};
    const search = vi.fn(async term => (answer ? answer(term) : records));
    const cancelSearch = vi.fn();
    const setValues = vi.fn(async list => {
        if (!state.accept) return false;
        state.values = list;
        return true;
    });
    const picker = createRelationPicker({
        form: document.getElementById('form'),
        lookup: document.querySelector('[data-relation-picker]'),
        isActive: () => state.active,
        isMultiple: () => state.multiple,
        getValues: () => state.values,
        setValues,
        getOptions: () => state.options,
        getLimit: () => state.limit,
        getTarget: () => state.target,
        search,
        cancelSearch,
    });
    picker.refresh();

    return {picker, state, search, setValues, cancelSearch};
}

const input = () => document.getElementById('rel-query');
const label = () => document.querySelector('label[for="rel-query"]');
const popup = () => document.querySelector('[data-relation-popup]');
const results = () => document.querySelector('[data-relation-results]');
const shown = () => [...results().children].map(button => button.querySelector('.d-block').textContent);
const status = () => document.getElementById('rel-status');
const warning = () => document.getElementById('rel-warning');
const selected = () => document.querySelector('[data-relation-selected]');
const rows = () => [...selected().children].map(row => row.querySelector('span').textContent);
const count = () => document.querySelector('[data-relation-count]').textContent;

function press(key) {
    const event = new KeyboardEvent('keydown', {key, bubbles: true, cancelable: true});
    input().dispatchEvent(event);

    return event;
}

async function open() {
    input().focus();
    await settle();
}

afterEach(() => {
    vi.useRealTimers();
});

describe('a picker that is not in use', () => {
    it('leaves the field a plain one', () => {
        create({active: false, labels: true});

        expect(input().hasAttribute('role')).toBe(false);
        expect(input().hasAttribute('aria-expanded')).toBe(false);
        expect(input().placeholder).toBe('');
        expect(label().textContent).toBe('Related');
        expect(status().previousElementSibling).toBe(document.querySelector('[data-relation-control]'));
        expect(selected().hidden).toBe(true);
        expect(document.querySelector('[data-relation-clear]').hidden).toBe(true);
    });

    it('does not search', async () => {
        const {search} = create({active: false});

        await open();
        press('ArrowDown');
        await settle();

        expect(search).not.toHaveBeenCalled();
        expect(popup().hidden).toBe(true);
    });
});

describe('a picker taken out of use', () => {
    it('gives the field its label and its status back', () => {
        const {state, picker} = create({labels: true});

        state.active = false;
        picker.refresh();

        expect(label().textContent).toBe('Related');
        expect(status().previousElementSibling).toBe(document.querySelector('[data-relation-control]'));
        expect(input().hasAttribute('role')).toBe(false);
    });
});

describe('a picker in use', () => {
    it('is a combobox over its results, naming where it searches', () => {
        create();

        expect(input().getAttribute('role')).toBe('combobox');
        expect(input().getAttribute('aria-autocomplete')).toBe('list');
        expect(input().getAttribute('aria-controls')).toBe('rel-results');
        expect(input().getAttribute('aria-describedby')).toBe('rel-status rel-warning');
        expect(input().getAttribute('aria-expanded')).toBe('false');
        expect(input().placeholder).toBe('Search in Books');
        expect(input().disabled).toBe(false);
        expect(status().parentElement).toBe(popup());
    });

    it('is disabled until there is a collection to search', () => {
        create({target: {value: '', label: ''}});

        expect(input().disabled).toBe(true);
        expect(input().placeholder).toBe('Choose the collection first');
    });

    it('names one value or several, as the field holds', () => {
        const {state, picker} = create({labels: true});
        expect(label().textContent).toBe('Record');

        state.multiple = true;
        picker.refresh();

        expect(label().textContent).toBe('Records');
    });

    it('shows the name of the value chosen, without its number', () => {
        create({values: ['1']});

        expect(input().value).toBe('Alpha');
        expect(document.querySelector('[data-relation-clear]').hidden).toBe(false);
        expect(document.querySelector('.input-group').classList.contains('input-group')).toBe(true);
    });

    it('has no button to clear several values', () => {
        create({multiple: true, values: ['1']});

        expect(document.querySelector('[data-relation-clear]').hidden).toBe(true);
        expect(input().parentElement.classList.contains('input-group')).toBe(false);
    });

    it('names a value it has no record of', () => {
        const {picker} = create({values: ['9'], options: []});

        expect(input().value).toBe('Unavailable record (#9)');
        expect(picker.label('9')).toBe('Unavailable record (#9)');
    });

    it('says the value chosen is not of the collection, and the form will not take it', () => {
        create({values: ['9']});

        expect(input().validationMessage).toBe('Unavailable here');
        expect(input().classList.contains('is-invalid')).toBe(true);
        expect(input().getAttribute('aria-invalid')).toBe('true');
        expect(warning().hidden).toBe(false);
        expect(warning().textContent).toBe('Unavailable here');
    });

    it('takes the form as valid while the values are', () => {
        create({values: ['2']});

        expect(input().validationMessage).toBe('');
        expect(input().getAttribute('aria-invalid')).toBe('false');
        expect(warning().hidden).toBe(true);
    });
});

describe('the search', () => {
    it('opens on focus with what the server found, the known records first while it searches', async () => {
        let answer;
        const {search} = create({answer: () => new Promise(resolve => { answer = resolve; })});

        input().focus();

        expect(search).toHaveBeenCalledWith('');
        expect(popup().hidden).toBe(false);
        expect(input().getAttribute('aria-expanded')).toBe('true');
        expect(shown()).toEqual(['Alpha', 'Beta', 'Gamma']);
        expect(status().textContent).toBe('Wait');

        answer([{code: '4', label: 'Delta'}]);
        await settle();

        expect(shown()).toEqual(['Delta']);
        expect(status().textContent).toBe('');
        expect(results().querySelector('small').textContent).toBe('#4');
        expect(results().firstElementChild.getAttribute('role')).toBe('option');
    });

    it('keeps the record marked while it searched', async () => {
        let answer;
        create({answer: () => new Promise(resolve => { answer = resolve; })});

        input().focus();
        press('ArrowDown');
        press('ArrowDown');
        answer([...records].reverse());
        await settle();

        expect(shown()).toEqual(['Gamma', 'Beta', 'Alpha']);
        expect(results().children[1].classList.contains('active')).toBe(true);
        expect(input().getAttribute('aria-activedescendant')).toBe(results().children[1].id);
    });

    it('selects the name in the field of one value, to be typed over', async () => {
        create({values: ['1']});
        const select = vi.spyOn(input(), 'select');

        await open();

        expect(select).toHaveBeenCalled();
    });

    it('closes the results as soon as one types', async () => {
        create();
        await open();

        input().value = 'G';
        input().dispatchEvent(new Event('input'));

        expect(popup().hidden).toBe(true);
    });

    it('shows nothing while it searches when no record is known', async () => {
        create({options: [], answer: () => new Promise(() => {})});

        input().focus();

        expect(popup().hidden).toBe(false);
        expect(results().hidden).toBe(true);
    });

    it('searches what is typed once the typing pauses, keeping the records that hold it', async () => {
        const {search} = create();
        vi.useFakeTimers();

        input().value = 'am';
        input().dispatchEvent(new Event('input'));
        await vi.advanceTimersByTimeAsync(200);
        expect(search).not.toHaveBeenCalled();
        await vi.advanceTimersByTimeAsync(50);

        expect(search).toHaveBeenCalledWith('am');
        expect(shown()).toEqual(['Gamma']);
    });

    it('says when nothing is found, when the collection is empty, and when there may be more', async () => {
        const {search} = create({options: [], answer: () => []});
        await open();
        expect(status().textContent).toBe('No records yet');
        expect(results().hidden).toBe(true);

        input().value = 'zz';
        press('Enter');
        await settle();
        expect(status().textContent).toBe('Nothing found');

        search.mockImplementation(async () => Array.from({length: 30}, (_, index) => ({code: String(index + 1), label: `R${index + 1}`})));
        input().value = '';
        press('Enter');
        await settle();
        expect(status().textContent).toBe('Refine the search');
    });

    it('closes the results when the search failed', async () => {
        create({options: [], answer: () => null});

        await open();

        expect(popup().hidden).toBe(false);
        expect(results().hidden).toBe(true);
    });

    it('keeps the answer of the last search alone', async () => {
        const answers = [];
        create({answer: () => new Promise(resolve => answers.push(resolve))});

        input().focus();
        input().value = 'Be';
        press('Enter');
        answers[1]([{code: '2', label: 'Beta'}]);
        await settle();
        answers[0]([{code: '1', label: 'Alpha'}]);
        await settle();

        expect(shown()).toEqual(['Beta']);
    });

    it('searches everything while the field shows the value chosen', async () => {
        const {search} = create({values: ['2']});

        await open();

        expect(search).toHaveBeenCalledWith('');
    });

    it('opens on a click into the field too, once', async () => {
        const {search} = create();
        input().focus();
        await settle();
        press('Escape');

        input().click();
        await settle();

        expect(search).toHaveBeenCalledTimes(2);
        expect(popup().hidden).toBe(false);

        input().click();
        await settle();
        expect(search).toHaveBeenCalledTimes(2);
    });

    it('starts over for another collection', async () => {
        const {state, picker} = create();
        await open();

        state.target = {value: '8', label: 'Films'};
        picker.refresh();

        expect(popup().hidden).toBe(true);
        expect(status().textContent).toBe('');
        expect(input().placeholder).toBe('Search in Films');
    });
});

describe('the keyboard', () => {
    it('walks the results round, Enter choosing the one marked', async () => {
        const {setValues} = create();
        await open();

        press('ArrowDown');
        press('ArrowDown');
        expect(results().children[1].classList.contains('active')).toBe(true);
        expect(input().getAttribute('aria-activedescendant')).toBe(results().children[1].id);

        press('ArrowUp');
        press('ArrowUp');
        expect(results().children[2].classList.contains('active')).toBe(true);

        expect(press('Enter').defaultPrevented).toBe(true);
        await settle();
        expect(setValues).toHaveBeenCalledWith(['3']);
    });

    it('opens the results with an arrow, at the end for the one up', async () => {
        create();

        expect(press('ArrowUp').defaultPrevented).toBe(true);
        await settle();
        input().focus();
        await settle();
        press('Escape');
        press('ArrowUp');
        await settle();

        expect(popup().hidden).toBe(false);
    });

    it('closes the results on Escape, the name of the value back in the field', async () => {
        create({values: ['1']});
        await open();
        press('ArrowDown');
        input().value = 'Some';

        expect(press('Escape').defaultPrevented).toBe(true);

        expect(popup().hidden).toBe(true);
        expect(input().getAttribute('aria-expanded')).toBe('false');
        expect(input().hasAttribute('aria-activedescendant')).toBe(false);
        expect(input().value).toBe('Alpha');
    });

    it('searches on Enter with nothing marked', async () => {
        const {search} = create();
        await open();

        input().value = 'Ga';
        press('Enter');
        await settle();

        expect(search).toHaveBeenLastCalledWith('Ga');
    });

    it('leaves other keys alone', async () => {
        create();
        await open();

        expect(press('a').defaultPrevented).toBe(false);
    });
});

describe('one value', () => {
    it('is chosen by a click, the results closed and the caret kept', async () => {
        const {setValues, state} = create();
        await open();

        results().children[1].click();
        await settle();

        expect(setValues).toHaveBeenCalledWith(['2']);
        expect(state.values).toEqual(['2']);
        expect(popup().hidden).toBe(true);
        expect(input().value).toBe('Beta');
        expect(document.activeElement).toBe(input());
        expect(results().hasAttribute('aria-multiselectable')).toBe(true);
        expect(results().getAttribute('aria-multiselectable')).toBe('false');
        expect(results().querySelector('[data-relation-check]').hidden).toBe(true);
    });

    it('stays as it was when the page refused it', async () => {
        const {state} = create({values: ['1']});
        state.accept = false;
        await open();

        results().children[1].click();
        await settle();

        expect(state.values).toEqual(['1']);
        expect(popup().hidden).toBe(false);
    });

    it('is cleared by its button', async () => {
        const {state} = create({values: ['1']});

        document.querySelector('[data-relation-clear]').click();
        await settle();

        expect(state.values).toEqual([]);
        expect(input().value).toBe('');
        expect(document.querySelector('[data-relation-clear]').hidden).toBe(true);
        expect(document.activeElement).toBe(input());
    });
});

describe('several values', () => {
    it('are ticked and unticked in the results, which stay open, counted against the limit', async () => {
        const {state} = create({multiple: true, values: ['2'], limit: 5});
        await open();
        expect(document.querySelector('[data-relation-footer]').hidden).toBe(false);
        expect(count()).toBe('Selected: 1 of 5');
        expect(results().children[1].getAttribute('aria-selected')).toBe('true');
        expect(results().children[1].querySelector('.check')).not.toBeNull();
        expect(results().children[1].querySelector('[data-relation-check]').hidden).toBe(false);
        expect(results().children[0].querySelector('.check')).toBeNull();

        results().children[0].focus();
        results().children[0].click();
        await settle();
        expect(state.values).toEqual(['2', '1']);
        expect(document.activeElement).toBe(input());
        expect(popup().hidden).toBe(false);
        expect(count()).toBe('Selected: 2 of 5');

        results().children[1].click();
        await settle();
        expect(state.values).toEqual(['1']);
    });

    it('are counted without a limit when the field has none', async () => {
        create({multiple: true, values: ['2']});
        await open();

        expect(count()).toBe('Selected: 1');
    });

    it('are listed by name, the unknown one marked, each with its buttons', () => {
        create({multiple: true, values: ['1', '9', '2']});

        expect(selected().hidden).toBe(false);
        expect(rows()).toEqual(['Alpha', 'Unavailable record (#9)', 'Beta']);
        expect(selected().children[1].querySelector('span').classList.contains('text-danger')).toBe(true);
        const buttons = [...selected().children[0].querySelectorAll('button')];
        expect(buttons.map(button => button.getAttribute('aria-label'))).toEqual(['Up', 'Down', 'Remove']);
        expect(buttons.map(button => button.disabled)).toEqual([true, false, false]);
        expect(selected().children[2].querySelectorAll('button')[1].disabled).toBe(true);
        expect(input().value).toBe('');
    });

    it('have no buttons to move one value alone', () => {
        create({multiple: true, values: ['1']});

        expect([...selected().querySelectorAll('button')].map(button => button.title)).toEqual(['Remove']);
    });

    it('are moved and removed in the list, the caret following', async () => {
        const {state} = create({multiple: true, values: ['1', '2', '3']});

        selected().children[2].querySelector('button').click();
        await settle();
        expect(state.values).toEqual(['1', '3', '2']);
        expect(rows()).toEqual(['Alpha', 'Gamma', 'Beta']);
        expect(document.activeElement).toBe(selected().children[2].querySelector('button:not(:disabled)'));

        selected().children[0].querySelectorAll('button')[1].click();
        await settle();
        expect(state.values).toEqual(['3', '1', '2']);

        selected().children[2].querySelectorAll('button')[2].click();
        await settle();
        expect(state.values).toEqual(['3', '1']);
        expect(document.activeElement).toBe(selected().children[1].querySelector('button:not(:disabled)'));

        selected().children[0].querySelectorAll('button')[2].click();
        await settle();
        selected().children[0].querySelector('button').click();
        await settle();
        expect(state.values).toEqual([]);
        expect(selected().hidden).toBe(true);
        expect(document.activeElement).toBe(input());
    });

    it('are closed by the button Done', async () => {
        create({multiple: true});
        await open();

        document.querySelector('[data-relation-done]').click();

        expect(popup().hidden).toBe(true);
        expect(document.activeElement).toBe(input());
    });

    it('are not changed twice at once', async () => {
        let release;
        const {setValues, state} = create({multiple: true});
        setValues.mockImplementation(list => new Promise(resolve => { release = () => { state.values = list; resolve(true); }; }));
        await open();

        results().children[0].click();
        results().children[1].click();
        release();
        await settle();

        expect(setValues).toHaveBeenCalledTimes(1);
    });

    it('start the field over when the field turns to one value', async () => {
        const {state, picker} = create({multiple: true, values: ['1', '2']});

        state.multiple = false;
        picker.refresh();

        expect(selected().hidden).toBe(true);
        expect(input().value).toBe('Alpha');
    });

    it('show the first value in the field turned to one value while it is being used', async () => {
        const {state, picker} = create({multiple: true, values: ['2', '1']});
        await open();

        state.multiple = false;
        picker.refresh();

        expect(input().value).toBe('Beta');
    });
});

describe('the results', () => {
    it('close on a click or the focus elsewhere', async () => {
        const {cancelSearch} = create();
        await open();

        document.getElementById('elsewhere').dispatchEvent(new Event('pointerdown', {bubbles: true}));

        expect(popup().hidden).toBe(true);
        expect(cancelSearch).toHaveBeenCalled();

        await open();
        document.getElementById('elsewhere').focus();
        expect(popup().hidden).toBe(true);
    });

    it('stay open on a click inside them', async () => {
        create();
        await open();

        results().firstElementChild.dispatchEvent(new Event('pointerdown', {bubbles: true}));

        expect(popup().hidden).toBe(false);
    });

    it('open upwards when there is no room below', async () => {
        create();
        document.querySelector('[data-relation-control]').getBoundingClientRect = () => ({top: 600, bottom: 640});
        Object.defineProperty(window, 'innerHeight', {configurable: true, value: 768});

        await open();

        expect(popup().classList.contains('is-above')).toBe(true);
        expect(popup().style.getPropertyValue('--relation-popup-height')).toBe('320px');
    });

    it('open downwards, as high as there is room, otherwise', async () => {
        create();
        document.querySelector('[data-relation-control]').getBoundingClientRect = () => ({top: 100, bottom: 140});
        Object.defineProperty(window, 'innerHeight', {configurable: true, value: 300});

        await open();

        expect(popup().classList.contains('is-above')).toBe(false);
        expect(popup().style.getPropertyValue('--relation-popup-height')).toBe('152px');
    });

    it('open downwards while there is room enough below, whatever is above', async () => {
        create();
        document.querySelector('[data-relation-control]').getBoundingClientRect = () => ({top: 600, bottom: 640});
        Object.defineProperty(window, 'innerHeight', {configurable: true, value: 1000});

        await open();

        expect(popup().classList.contains('is-above')).toBe(false);
    });

    it('count the room above from under the top bar that covers it', async () => {
        create();
        document.querySelector('.admin-topbar').getBoundingClientRect = () => ({top: 0, bottom: 60});
        document.querySelector('[data-relation-control]').getBoundingClientRect = () => ({top: 200, bottom: 240});
        Object.defineProperty(window, 'innerHeight', {configurable: true, value: 400});

        await open();

        expect(popup().classList.contains('is-above')).toBe(false);
        expect(popup().style.getPropertyValue('--relation-popup-height')).toBe('152px');
    });

    it('close with a reset of the form, the field drawn as the values are', async () => {
        const {state} = create({values: ['1']});
        await open();
        state.values = ['3'];

        document.getElementById('form').reset();
        await settle();

        expect(popup().hidden).toBe(true);
        expect(input().value).toBe('Gamma');
    });
});
