import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fakeServer, json, settle } from './support/server.js';

// The editors are not what is tested: the calls made to them are recorded, and a value set goes to
// the textarea, as the editor would put it there.
const editors = vi.hoisted(() => ({calls: [], removable: true}));
vi.mock('../../themes/default/src/admin/js/editor.ts', () => ({
    initializeAdminEditors: async root => { editors.calls.push(['initialize', root]); return []; },
    removeAdminEditors: async root => { editors.calls.push(['remove', root]); return editors.removable; },
    setAdminEditorValue: (root, value) => {
        editors.calls.push(['set', root, value]);
        root.querySelector('textarea').value = value;
    },
    labelAdminEditors: () => {},
    focusAdminEditor: () => false,
}));

// The picker has tests of its own: what the form gives it is kept, to be called as the picker would.
const picker = vi.hoisted(() => ({options: null, refreshes: 0}));
vi.mock('../../themes/default/src/admin/js/relation-picker.ts', () => ({
    createRelationPicker: options => {
        picker.options = options;

        return {refresh: () => { picker.refreshes++; }, label: code => `Record ${code}`};
    },
}));

/** Text as Twig writes it into the markup. */
const escape = value => value.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;');

const types = ['string', 'text', 'html', 'integer', 'double', 'boolean', 'date', 'datetime', 'select', 'relation', 'file'];

/** One row of the default values (repeated-row.twig, type text, with repeat-actions.twig). */
const row = (index, value) => `
    <div data-repeat-row>
        <span data-repeat-number>${index}</span>
        <label for="field-default_${index}">Value <span data-repeat-number></span></label>
        <textarea name="default_values[]" id="field-default_${index}">${escape(value)}</textarea>
        <button type="button" data-repeat-op="up">Up</button>
        <button type="button" data-repeat-op="down">Down</button>
        <button type="button" data-repeat-op="remove">Remove</button>
    </div>`;

/** One option of a select field (option-row.twig). */
const optionRow = (index, {code, label, active = true}) => `
    <div data-repeat-row>
        <input name="option_label[]" id="option-${index}-label" value="${label}">
        <input name="option_code[]" id="option-${index}-code" value="${code}">
        <select name="option_active[]" id="option-${index}-active">
            <option value="1"${active ? ' selected' : ''}>Yes</option>
            <option value="0"${active ? '' : ' selected'}>No</option>
        </select>
        <button type="button" data-repeat-op="remove">Remove</button>
    </div>`;

/** The form of a field (collections admin/field-form.twig and the components it includes). */
const markup = ({
    type, multiple, required, value, values, useDefault, dateMode, onDelete, maxValues, target, options, lookupOptions,
    fieldErrors, summary, minLength, maxLength, minValue, maxValue, role, sizeUnit, maxFileBytes, mimeTypes,
}) => `
    ${summary ? '<div tabindex="-1" data-field-error-summary>Errors</div>' : ''}
    <form id="form" data-collection-field-settings data-field-errors='${JSON.stringify(fieldErrors)}'>
        <input type="hidden" name="default_type" value="${type}">
        <input type="text" name="name" id="name" value="Field" aria-describedby="name-help">
        <select name="type" id="type">${types.map(item => `<option value="${item}"${item === type ? ' selected' : ''}>${item}</option>`).join('')}</select>
        <div data-field-required><input type="checkbox" name="required" value="1" id="required"${required ? ' checked' : ''}></div>
        <div data-field-multiple-switch><input type="checkbox" name="multiple" value="1" id="multiple"${multiple ? ' checked' : ''}></div>

        <fieldset data-field-types="file">
            <input type="number" name="max_file_bytes" id="max-file-bytes" value="${maxFileBytes}">
            <select name="file_size_unit">${['1', '1024', '1048576'].map(unit => `<option value="${unit}"${unit === sizeUnit ? ' selected' : ''}>${unit}</option>`).join('')}</select>
            <div data-file-type-group>
                <input type="checkbox" id="group-1" data-file-type-toggle hidden>
                ${['image/png', 'image/jpeg'].map((mime, index) => `<input type="checkbox" name="allowed_mime_types[]" id="mime-${index}" value="${mime}"${mimeTypes.includes(mime) ? ' checked' : ''}>`).join('')}
            </div>
        </fieldset>
        <fieldset data-field-types="relation">
            <select name="target_collection_id" id="relation-target">
                <option value="">Choose</option>
                <option value="7"${target === '7' ? ' selected' : ''}>Books</option>
                <option value="8"${target === '8' ? ' selected' : ''}>Authors</option>
            </select>
            <select id="relation-on-delete" name="relation_on_delete">
                <option value="restrict"${onDelete === 'restrict' ? ' selected' : ''}>Prevent</option>
                <option value="clear"${onDelete === 'clear' ? ' selected' : ''}>Clear</option>
            </select>
            <div data-required-relation-help>Required prevents</div>
            <div data-relation-delete-help="restrict">Restrict help</div>
            <div data-relation-delete-help="clear">Clear help</div>
        </fieldset>
        <fieldset data-field-types="select">
            <fieldset data-collection-repeat data-key="options" data-limit="500" data-limit-message="Too many options">
                <div data-repeat-rows>${options.map((option, index) => optionRow(index, option)).join('')}</div>
                <button type="button" data-repeat-op="add">Add option</button>
                <p data-repeat-status></p>
                <template data-repeat-template>${optionRow('__INDEX__', {code: '', label: ''})}</template>
            </fieldset>
        </fieldset>
        <fieldset data-field-types="string text html">
            <input type="number" id="min-length" name="min_length" value="${minLength}">
            <input type="number" id="max-length" name="max_length" value="${maxLength}">
        </fieldset>
        <fieldset data-field-types="integer double">
            <input type="number" step="any" id="min-value" name="min_value" value="${minValue}">
            <input type="number" step="any" id="max-value" name="max_value" value="${maxValue}">
        </fieldset>
        <fieldset data-field-multiple>
            <input type="number" id="max-values" name="max_values" value="${maxValues}">
        </fieldset>
        <div data-default-settings data-limit-error="Too many defaults" data-yes="Yes" data-no="No" data-empty="No value" data-invalid="Choose an option">
            <div data-default-toggle><input type="checkbox" name="use_default" id="use-default" value="1"${useDefault ? ' checked' : ''}></div>
            <fieldset data-date-default-settings>
                <select id="date-default-mode" name="date_default_mode">
                    <option value="none"${dateMode === 'none' ? ' selected' : ''}>No value</option>
                    <option value="current" data-current-date-label="Today" data-current-datetime-label="Now"${dateMode === 'current' ? ' selected' : ''}>Today</option>
                    <option value="fixed"${dateMode === 'fixed' ? ' selected' : ''}>Specified</option>
                </select>
                <div data-date-current-help>Filled on opening</div>
            </fieldset>
            <fieldset data-default-lookup data-url="/admin/fields/choices" data-options='${JSON.stringify(lookupOptions)}' data-error="Could not load choices">
                <div data-relation-picker><p data-relation-status></p></div>
            </fieldset>
            <fieldset data-default-choice hidden disabled>
                <label for="default-choice">Keep</label>
                <select id="default-choice"></select>
                <button type="button" data-default-choose>Use</button>
                <button type="button" data-default-cancel>Cancel</button>
            </fieldset>
            <fieldset data-default-single>
                <label for="field-default">Default value</label>
                <textarea id="field-default" name="default_value"${fieldErrors.default_value ? ' aria-invalid="true" aria-describedby="error-default_value" class="is-invalid"' : ''}>${escape(value)}</textarea>
            </fieldset>
            <fieldset data-default-multiple>
                <fieldset data-collection-repeat data-key="default" data-limit="1000" data-limit-message="Too many values">
                    <legend>Default values</legend>
                    <div data-repeat-rows>${values.map((item, index) => row(index, item)).join('')}</div>
                    <button type="button" data-repeat-op="add">Add value</button>
                    <p data-repeat-status></p>
                    <template data-repeat-template>${row('__INDEX__', '')}</template>
                </fieldset>
            </fieldset>
            <span data-default-raw-help data-default-help-types="boolean">Use 1 or 0</span>
            <span data-default-raw-help data-default-help-types="date">YYYY-MM-DD</span>
        </div>
        <div data-field-role>
            <select name="role" id="field-role">
                <option value="">Ordinary</option>
                <option value="title" data-types="string text"${role === 'title' ? ' selected' : ''}>Title</option>
                <option value="gallery" data-types="file" data-multiple${role === 'gallery' ? ' selected' : ''}>Gallery</option>
            </select>
        </div>
    </form>
    <template data-default-editor-template>
        <div data-admin-editor>
            <label for="default-editor-template">Default value</label>
            <textarea id="default-editor-template" aria-label="Editor default"></textarea>
        </div>
    </template>`;

async function load(settings = {}) {
    vi.resetModules();
    editors.calls = [];
    editors.removable = true;
    picker.options = null;
    picker.refreshes = 0;
    document.body.innerHTML = markup({
        type: 'string', multiple: false, required: false, value: '', values: [], useDefault: false, dateMode: 'none',
        onDelete: 'restrict', maxValues: '', target: '', options: [], lookupOptions: [], fieldErrors: {}, summary: false,
        minLength: '', maxLength: '', minValue: '', maxValue: '', role: '', sizeUnit: '1', maxFileBytes: '', mimeTypes: [],
        ...settings,
    });
    await import('../../themes/default/src/admin/js/collection-repeated-values.ts');
    await import('../../themes/default/src/admin/js/collection-field-settings.js');
    await settle();
}

const form = () => document.getElementById('form');
const field = name => form().elements.namedItem(name);
const query = selector => document.querySelector(selector);
const single = () => document.getElementById('field-default');
const control = () => single().previousElementSibling?.matches('[data-default-control]') ? single().previousElementSibling : null;
const rows = () => [...document.querySelectorAll('[data-default-multiple] [data-repeat-row] textarea')];
const shown = selector => !query(selector).hidden;

function change(element, value) {
    if (typeof value === 'boolean') element.checked = value;
    else if (value !== undefined) element.value = value;
    element.dispatchEvent(new Event('change', {bubbles: true}));
}

function type(element, value) {
    element.value = value;
    element.dispatchEvent(new Event('input', {bubbles: true}));
}

async function switchType(value) {
    change(field('type'), value);
    await settle();
}

beforeEach(() => {
    vi.spyOn(console, 'error').mockImplementation(() => {});
});

describe('the errors of the fields', () => {
    it('marks the field named by an error, and the row named by its index', async () => {
        await load({
            type: 'select',
            options: [{code: 'a', label: 'A'}, {code: 'b', label: 'B'}],
            fieldErrors: {name: 'Required', 'option_code.1': 'Bad code'},
        });

        expect(field('name').getAttribute('aria-invalid')).toBe('true');
        expect(field('name').getAttribute('aria-describedby')).toBe('name-help error-name');
        expect(field('name').classList.contains('is-invalid')).toBe(true);
        expect(document.getElementById('option-0-code').hasAttribute('aria-invalid')).toBe(false);
        expect(document.getElementById('option-1-code').getAttribute('aria-describedby')).toBe('error-option_code-1');
        expect(document.getElementById('option-1-code').classList.contains('is-invalid')).toBe(true);
    });

    it('leaves the hidden copies of the fields alone', async () => {
        await load({fieldErrors: {default_type: 'Wrong type'}});

        expect(field('default_type').hasAttribute('aria-invalid')).toBe(false);
        expect(field('default_type').classList.contains('is-invalid')).toBe(false);
    });

    it('moves the focus to the summary of the errors', async () => {
        await load({summary: true});

        expect(document.activeElement).toBe(query('[data-field-error-summary]'));
    });
});

describe('the default value of a string', () => {
    it('is typed in a single line input bound to its label, and kept in the textarea', async () => {
        await load({value: 'Hello', useDefault: true, minLength: '2', maxLength: '20'});

        expect(control().tagName).toBe('INPUT');
        expect(control().type).toBe('text');
        expect(control().value).toBe('Hello');
        expect(control().id).toBe('field-default-control');
        expect(control().getAttribute('minlength')).toBe('2');
        expect(control().getAttribute('maxlength')).toBe('20');
        expect(single().hidden).toBe(true);
        expect(query('label[for="field-default-control"]')).not.toBeNull();

        type(control(), 'World');

        expect(single().value).toBe('World');
    });

    it('gives the label back to the textarea for a type typed in it', async () => {
        await load({value: 'a', useDefault: true});

        await switchType('text');

        expect(control()).toBeNull();
        expect(query('label[for="field-default"]')).not.toBeNull();
        expect(query('label[for="field-default-control"]')).toBeNull();
    });

    it('stays a textarea when it has several lines', async () => {
        await load({value: 'one\ntwo', useDefault: true});

        expect(control()).toBeNull();
        expect(single().hidden).toBe(false);
    });

    it('carries the invalid state of the textarea to the input, and drops it once typed', async () => {
        await load({value: 'x', useDefault: true, fieldErrors: {default_value: 'Too short'}});

        expect(control().getAttribute('aria-invalid')).toBe('true');
        expect(control().getAttribute('aria-describedby')).toContain('error-default_value');
        expect(control().classList.contains('is-invalid')).toBe(true);

        type(control(), 'xyz');

        expect(control().hasAttribute('aria-invalid')).toBe(false);
    });

    it('limits the length of a string to 255', async () => {
        await load();
        expect(field('max_length').max).toBe('255');

        await switchType('text');
        expect(field('max_length').max).toBe('1000000');
    });

    it('takes new length limits', async () => {
        await load({value: 'a', useDefault: true});

        change(field('min_length'), '3');

        expect(document.querySelectorAll('[data-default-control]')).toHaveLength(1);
        expect(control().getAttribute('minlength')).toBe('3');
        expect(control().hasAttribute('maxlength')).toBe(false);
    });
});

describe('the default value of a number', () => {
    it('is a whole number for an integer, within the bounds of the field', async () => {
        await load({type: 'integer', value: '5', useDefault: true, minValue: '1', maxValue: '10'});

        expect(control().type).toBe('number');
        expect(control().step).toBe('1');
        expect(control().getAttribute('min')).toBe('1');
        expect(control().getAttribute('max')).toBe('10');
        expect(field('min_value').step).toBe('1');
        expect(field('max_value').step).toBe('1');
    });

    it('is any number for a double', async () => {
        await load({type: 'double', value: '1.5', useDefault: true});

        expect(control().step).toBe('any');
        expect(control().hasAttribute('min')).toBe(false);
        expect(field('min_value').step).toBe('any');
    });

    it('stays editable as typed when the input refuses it', async () => {
        await load({type: 'integer', value: 'abc', useDefault: true});

        expect(control()).toBeNull();
        expect(single().hidden).toBe(false);
    });
});

describe('the default value of a date', () => {
    it('drops the midnight of a date', async () => {
        await load({type: 'date', value: '2026-01-02 00:00:00', dateMode: 'fixed'});

        expect(control().type).toBe('date');
        expect(control().value).toBe('2026-01-02');
    });

    it('shows a date with its time to the second', async () => {
        await load({type: 'datetime', value: '2026-01-02 10:20:30', dateMode: 'fixed'});

        expect(control().type).toBe('datetime-local');
        expect(control().step).toBe('1');
        expect(control().value).toBe('2026-01-02T10:20:30');
    });

    it('chooses its default by a mode instead of the switch', async () => {
        await load({type: 'date', dateMode: 'none', useDefault: true});

        expect(shown('[data-date-default-settings]')).toBe(true);
        expect(query('[data-date-default-settings]').disabled).toBe(false);
        expect(shown('[data-default-toggle]')).toBe(false);
        expect(field('use_default').checked).toBe(false);
        expect(shown('[data-default-single]')).toBe(false);
        expect(query('[data-default-single]').disabled).toBe(true);
        expect(shown('[data-date-current-help]')).toBe(false);

        change(field('date_default_mode'), 'current');

        expect(field('use_default').checked).toBe(true);
        expect(shown('[data-date-current-help]')).toBe(true);
        expect(shown('[data-default-single]')).toBe(false);

        change(field('date_default_mode'), 'fixed');

        expect(shown('[data-default-single]')).toBe(true);
        expect(shown('[data-date-current-help]')).toBe(false);
    });

    it('names the current moment by the type', async () => {
        await load({type: 'date'});
        const current = query('#date-default-mode [value="current"]');
        expect(current.textContent).toBe('Today');

        await switchType('datetime');
        expect(current.textContent).toBe('Now');
    });

    it('has no date settings for other types', async () => {
        await load({dateMode: 'current'});

        expect(shown('[data-date-current-help]')).toBe(false);

        expect(shown('[data-date-default-settings]')).toBe(false);
        expect(query('[data-date-default-settings]').disabled).toBe(true);
        expect(shown('[data-default-toggle]')).toBe(true);
    });
});

describe('the default value of a boolean', () => {
    it('is chosen from yes and no', async () => {
        await load({type: 'boolean', value: '1', useDefault: true});

        expect(control().tagName).toBe('SELECT');
        expect([...control().options].map(option => [option.value, option.textContent])).toEqual([['', 'No value'], ['1', 'Yes'], ['0', 'No']]);
        expect(control().value).toBe('1');
        expect(shown('[data-default-raw-help="" ][data-default-help-types="boolean"]')).toBe(false);
    });

    it('stays as typed, with a hint, when it is neither', async () => {
        await load({type: 'boolean', value: 'maybe', useDefault: true});

        expect(control()).toBeNull();
        expect(shown('[data-default-help-types="boolean"]')).toBe(true);
        expect(shown('[data-default-help-types="date"]')).toBe(false);
    });

    it('has no hint while its default is not used', async () => {
        await load({type: 'boolean', value: 'maybe', useDefault: false});

        expect(shown('[data-default-help-types="boolean"]')).toBe(false);
    });

    it('is never required, and may be multiple only when it is already', async () => {
        await load({type: 'boolean', required: true});

        expect(field('required').checked).toBe(false);
        expect(shown('[data-field-required]')).toBe(false);
        expect(shown('[data-field-multiple-switch]')).toBe(false);

        document.body.innerHTML = '';
        await load({type: 'boolean', multiple: true});
        expect(shown('[data-field-multiple-switch]')).toBe(true);
    });
});

describe('the default value of a select', () => {
    const options = [{code: 'red', label: 'Red'}, {code: 'blue', label: ''}, {code: 'old', label: 'Old', active: false}, {code: '', label: 'Draft'}];

    it('is chosen from the available options with a code', async () => {
        await load({type: 'select', value: 'red', useDefault: true, options});

        expect([...control().options].map(option => [option.value, option.textContent])).toEqual([['', 'No value'], ['red', 'Red'], ['blue', 'blue']]);
        expect(control().value).toBe('red');
    });

    it('keeps an unavailable value, marked as such, until another is chosen', async () => {
        await load({type: 'select', value: 'old', useDefault: true, options});

        const unavailable = [...control().options].at(-1);
        expect(unavailable.value).toBe('old');
        expect(unavailable.disabled).toBe(true);
        expect(control().validationMessage).toBe('Choose an option');
        expect(control().getAttribute('aria-invalid')).toBe('true');

        change(control(), 'red');
        type(control(), 'red');

        expect(single().value).toBe('red');
        expect(control().validationMessage).toBe('');
        expect(control().hasAttribute('aria-invalid')).toBe(false);
    });

    it('follows the options as they are edited', async () => {
        await load({type: 'select', value: '', useDefault: true, options});

        type(document.getElementById('option-0-label'), 'Crimson');
        expect([...control().options].map(option => option.textContent)).toContain('Crimson');

        change(document.getElementById('option-2-active'), '1');
        expect([...control().options].map(option => option.value)).toContain('old');

        query('[data-key="options"] > [data-repeat-op="add"]').click();
        await settle();
        document.querySelectorAll('[name="option_code[]"]')[4].value = 'green';
        query('[data-key="options"]').dispatchEvent(new CustomEvent('collection:values-changed', {bubbles: true}));
        expect([...control().options].map(option => option.value)).toContain('green');
    });
});

describe('a relation', () => {
    it('chooses its default with the picker, and keeps the textarea hidden', async () => {
        await load({type: 'relation', target: '7', value: '3', lookupOptions: [{code: '3', label: 'Gamma'}]});

        expect(single().hidden).toBe(true);
        expect(control()).toBeNull();
        expect(field('use_default').checked).toBe(true);
        expect(shown('[data-default-toggle]')).toBe(false);
        expect(shown('[data-default-lookup]')).toBe(true);
        expect(query('[data-default-lookup]').disabled).toBe(false);
        expect(shown('[data-default-single]')).toBe(false);
        expect(shown('[data-default-multiple]')).toBe(false);
        expect(picker.options.isActive()).toBe(true);
        expect(picker.options.isMultiple()).toBe(false);
        expect(picker.options.getTarget()).toEqual({value: '7', label: 'Books'});
        expect(picker.options.getOptions()).toEqual([{code: '3', label: 'Gamma'}]);
        expect(picker.options.getValues()).toEqual(['3']);
        expect(picker.options.getLimit()).toBe(1000);
        expect(picker.refreshes).toBeGreaterThan(0);
    });

    it('uses no default without a value', async () => {
        await load({type: 'relation', useDefault: true, multiple: true, values: [' ']});

        expect(field('use_default').checked).toBe(false);
        expect(picker.options.isMultiple()).toBe(true);
        expect(picker.options.getValues()).toEqual([]);
    });

    it('hides the lookup for other types', async () => {
        await load();

        expect(shown('[data-default-lookup]')).toBe(false);
        expect(picker.options.isActive()).toBe(false);
    });

    it('prevents deletion of what it links to when it is required', async () => {
        await load({type: 'relation', onDelete: 'clear'});

        expect(shown('[data-required-relation-help]')).toBe(false);
        expect(shown('[data-relation-delete-help="clear"]')).toBe(true);
        expect(shown('[data-relation-delete-help="restrict"]')).toBe(false);

        change(field('required'), true);

        expect(field('relation_on_delete').value).toBe('restrict');
        expect(query('#relation-on-delete [value="clear"]').disabled).toBe(true);
        expect(shown('[data-required-relation-help]')).toBe(true);
        expect(shown('[data-relation-delete-help="restrict"]')).toBe(false);

        change(field('required'), false);

        expect(query('#relation-on-delete [value="clear"]').disabled).toBe(false);
        expect(shown('[data-relation-delete-help="restrict"]')).toBe(true);

        change(field('relation_on_delete'), 'clear');

        expect(shown('[data-relation-delete-help="clear"]')).toBe(true);
        expect(shown('[data-relation-delete-help="restrict"]')).toBe(false);
    });

    it('lets a required field of another type clear links', async () => {
        await load({type: 'string', required: true});

        expect(query('#relation-on-delete [value="clear"]').disabled).toBe(false);
        expect(shown('[data-required-relation-help]')).toBe(false);
    });
});

describe('the search for a relation default', () => {
    it('sends the form with the term and keeps the records found', async () => {
        const server = fakeServer(() => json({options: [{code: '4', label: 'Delta'}]}));
        await load({type: 'relation', target: '7'});

        const lookup = query('[data-default-lookup]');
        const found = picker.options.search('del');
        expect(lookup.getAttribute('aria-busy')).toBe('true');

        expect(await found).toEqual([{code: '4', label: 'Delta'}]);
        expect(server.requests[0].url).toBe('https://site.test/admin/fields/choices');
        expect(server.requests[0].method).toBe('POST');
        expect(server.requests[0].headers.get('Accept')).toBe('application/json');
        expect(server.requests[0].headers.get('X-Requested-With')).toBe('XMLHttpRequest');
        expect(server.requests[0].body.get('default_query')).toBe('del');
        expect(server.requests[0].body.get('target_collection_id')).toBe('7');
        expect(picker.options.getOptions()).toEqual([{code: '4', label: 'Delta'}]);
        expect(lookup.hasAttribute('aria-busy')).toBe(false);
    });

    it('says what the server answered when it refused', async () => {
        fakeServer(() => json({error: 'No access'}, {status: 403}));
        await load({type: 'relation', target: '7'});

        expect(await picker.options.search('x')).toBeNull();
        expect(query('[data-relation-status]').textContent).toBe('No access');
    });

    it('says the search failed when the answer makes no sense, or never came', async () => {
        fakeServer(() => json({options: [{code: 4}]}));
        await load({type: 'relation', target: '7'});

        expect(await picker.options.search('x')).toBeNull();
        expect(query('[data-relation-status]').textContent).toBe('Could not load choices');

        query('[data-relation-status]').textContent = '';
        fakeServer(() => { throw new TypeError('Failed to fetch'); });
        expect(await picker.options.search('x')).toBeNull();
        expect(query('[data-relation-status]').textContent).toBe('Could not load choices');

        fakeServer(() => json({}, {status: 500}));
        expect(await picker.options.search('x')).toBeNull();
        expect(query('[data-relation-status]').textContent).toBe('Could not load choices');
    });

    it('clears an old message once a search succeeds', async () => {
        fakeServer(() => json({options: []}));
        await load({type: 'relation', target: '7'});
        query('[data-relation-status]').textContent = 'Old';

        await picker.options.search('x');

        expect(query('[data-relation-status]').textContent).toBe('');
    });

    it('drops a search superseded by another', async () => {
        let answer;
        const server = fakeServer(request => request.body.get('default_query') === 'a'
            ? new Promise(resolve => { answer = resolve; })
            : json({options: [{code: '2', label: 'Second'}]}));
        await load({type: 'relation', target: '7'});

        const first = picker.options.search('a');
        const second = picker.options.search('b');

        expect(await second).toEqual([{code: '2', label: 'Second'}]);
        expect(await first).toBeNull();
        answer?.(json({options: [{code: '1', label: 'First'}]}));
        expect(server.requests).toHaveLength(2);
        expect(picker.options.getOptions()).toEqual([{code: '2', label: 'Second'}]);
        expect(query('[data-relation-status]').textContent).toBe('');
    });

    it('ignores what a superseded search reads late, and stays busy for the newer one', async () => {
        const bodies = {};
        let answerSecond;
        fakeServer(request => {
            const term = request.body.get('default_query');
            if (term === 'b') return new Promise(resolve => { answerSecond = resolve; });

            return {response: () => ({ok: true, json: () => new Promise((resolve, reject) => { bodies[term] = {resolve, reject}; })})};
        });
        await load({type: 'relation', target: '7'});
        const lookup = query('[data-default-lookup]');

        const first = picker.options.search('a');
        const late = picker.options.search('c');
        await settle();
        const second = picker.options.search('b');
        bodies.a.resolve({options: [{code: '1', label: 'First'}]});
        bodies.c.reject(new Error('Late'));

        expect(await first).toBeNull();
        expect(await late).toBeNull();
        expect(picker.options.getOptions()).toEqual([]);
        expect(query('[data-relation-status]').textContent).toBe('');
        expect(lookup.getAttribute('aria-busy')).toBe('true');

        answerSecond(json({options: [{code: '2', label: 'Second'}]}));
        expect(await second).toEqual([{code: '2', label: 'Second'}]);
        expect(lookup.hasAttribute('aria-busy')).toBe(false);
    });

    it('stops a search the picker cancels', async () => {
        fakeServer(() => new Promise(() => {}));
        await load({type: 'relation', target: '7'});

        const found = picker.options.search('a');
        picker.options.cancelSearch();

        expect(await found).toBeNull();
        expect(query('[data-default-lookup]').hasAttribute('aria-busy')).toBe(false);
        expect(query('[data-relation-status]').textContent).toBe('');
    });

    it('forgets the records found when the target changes, and loads the names of the chosen ones', async () => {
        const server = fakeServer(() => json({options: [{code: '3', label: 'Gamma'}]}));
        await load({type: 'relation', target: '7', value: '3', lookupOptions: [{code: '3', label: 'Old'}]});

        change(field('target_collection_id'), '8');
        expect(picker.options.getOptions()).toEqual([]);
        await settle();

        expect(server.requests).toHaveLength(1);
        expect(server.requests[0].body.get('default_query')).toBe('');
        expect(picker.options.getOptions()).toEqual([{code: '3', label: 'Gamma'}]);
    });

    it('forgets the records found when the type changes', async () => {
        fakeServer(() => new Promise(() => {}));
        await load({type: 'relation', target: '7', lookupOptions: [{code: '3', label: 'Gamma'}]});
        picker.options.search('x');

        await switchType('select');

        expect(picker.options.getOptions()).toEqual([]);
        expect(query('[data-default-lookup]').hasAttribute('aria-busy')).toBe(false);
    });

    it('loads nothing when no record is chosen, or no target is, or the field is not a relation', async () => {
        const server = fakeServer(() => json({options: []}));
        await load({type: 'string', target: '7', value: '3'});
        change(field('target_collection_id'), '8');
        await settle();
        expect(server.requests).toHaveLength(0);

        document.body.innerHTML = '';
        await load({type: 'relation', target: '7'});

        change(field('target_collection_id'), '8');
        single().value = '3';
        change(field('target_collection_id'), '');
        await settle();

        expect(server.requests).toHaveLength(0);
    });
});

describe('the picker writes the default', () => {
    it('of a single relation into its field', async () => {
        await load({type: 'relation', target: '7'});

        expect(await picker.options.setValues(['5'])).toBe(true);

        expect(single().value).toBe('5');
        expect(field('use_default').checked).toBe(true);

        expect(await picker.options.setValues([])).toBe(true);
        expect(single().value).toBe('');
        expect(field('use_default').checked).toBe(false);
    });

    it('of a multiple relation into its rows', async () => {
        await load({type: 'relation', target: '7', multiple: true, values: ['1', '2', '3']});
        query('[data-default-multiple] [data-repeat-status]').textContent = 'Old';

        expect(await picker.options.setValues(['5', '6'])).toBe(true);

        expect(rows().map(source => source.value)).toEqual(['5', '6']);
        expect(rows()[1].closest('[data-repeat-row]').querySelector('[data-repeat-op="down"]').disabled).toBe(true);
        expect(shown('[data-default-multiple]')).toBe(false);
        expect(query('[data-default-multiple] [data-repeat-status]').textContent).toBe('');
        expect(field('use_default').checked).toBe(true);

        expect(await picker.options.setValues(['7', '8', '9'])).toBe(true);
        expect(rows().map(source => source.value)).toEqual(['7', '8', '9']);
    });

    it('refuses more values than the field takes', async () => {
        await load({type: 'relation', target: '7', multiple: true, maxValues: '2', values: ['1']});

        expect(picker.options.getLimit()).toBe(2);
        expect(await picker.options.setValues(['5', '6', '7'])).toBe(false);

        expect(query('[data-relation-status]').textContent).toBe('Too many defaults');
        expect(rows().map(source => source.value)).toEqual(['1']);
    });

    it('refuses values chosen for a field that has changed meanwhile', async () => {
        await load({type: 'relation', target: '7'});

        field('target_collection_id').value = '8';
        expect(await picker.options.setValues(['5'])).toBe(true);

        const pending = picker.options.setValues(['6']);
        field('target_collection_id').value = '7';
        change(field('type'), 'string');
        expect(await pending).toBe(false);
    });

    it('refuses values chosen for one value once the field takes several', async () => {
        await load({type: 'relation', target: '7'});

        const pending = picker.options.setValues(['5']);
        field('multiple').checked = true;

        expect(await pending).toBe(false);
        expect(single().value).toBe('');
    });

    it('refuses values when the field is no longer a relation', async () => {
        await load({type: 'relation', target: '7'});
        await switchType('string');

        expect(await picker.options.setValues(['5'])).toBe(false);
        expect(single().value).toBe('');
    });

    it('refuses values when the rows refuse to go', async () => {
        await load({type: 'relation', target: '7', multiple: true, values: ['1', '2']});
        editors.removable = false;

        expect(await picker.options.setValues(['5'])).toBe(false);
        expect(rows()).toHaveLength(2);
    });
});

describe('the number of values', () => {
    it('limits the default rows', async () => {
        await load({multiple: true, useDefault: true, values: ['a', 'b'], maxValues: '2'});

        const repeat = query('[data-default-multiple] [data-collection-repeat]');
        expect(repeat.dataset.limit).toBe('2');
        expect(repeat.querySelector('[data-repeat-op="add"]').disabled).toBe(true);

        type(field('max_values'), '3');
        expect(repeat.dataset.limit).toBe('3');
        expect(repeat.querySelector('[data-repeat-op="add"]').disabled).toBe(false);
    });

    it('takes the storage limit for anything but a whole number from 1 to 1000', async () => {
        await load({multiple: true, useDefault: true, values: ['a']});
        const repeat = query('[data-default-multiple] [data-collection-repeat]');

        for (const value of ['', '0', '1001', '2.5', 'x']) {
            type(field('max_values'), value);
            expect(repeat.dataset.limit).toBe('1000');
        }
        for (const value of ['1', '1000']) {
            type(field('max_values'), value);
            expect(repeat.dataset.limit).toBe(value);
        }
    });

    it('is invalid below the number of default values filled', async () => {
        await load({multiple: true, useDefault: true, values: ['a', 'b', ' ']});

        type(field('max_values'), '1');
        expect(field('max_values').validationMessage).toBe('Too many defaults');

        type(field('max_values'), '2');
        expect(field('max_values').validationMessage).toBe('');

        type(rows()[2], 'c');
        expect(field('max_values').validationMessage).toBe('Too many defaults');
    });

    it('may be anything when the default is not used, is single, or is not fixed', async () => {
        await load({multiple: false, useDefault: true, values: ['a', 'b'], maxValues: '1'});
        expect(field('max_values').validationMessage).toBe('');

        document.body.innerHTML = '';
        await load({multiple: true, useDefault: false, values: ['a', 'b'], maxValues: '1'});
        expect(field('max_values').validationMessage).toBe('');

        change(field('use_default'), true);
        expect(field('max_values').validationMessage).toBe('Too many defaults');

        document.body.innerHTML = '';
        await load({type: 'date', dateMode: 'current', multiple: true, values: ['2026-01-01', '2026-01-02'], maxValues: '1'});
        expect(field('max_values').validationMessage).toBe('');

        change(field('date_default_mode'), 'fixed');
        expect(field('max_values').validationMessage).toBe('Too many defaults');
    });

    it('shows only for a multiple field', async () => {
        await load();
        expect(shown('[data-field-multiple]')).toBe(false);
        expect(query('[data-field-multiple]').disabled).toBe(true);

        change(field('multiple'), true);
        expect(shown('[data-field-multiple]')).toBe(true);
        expect(query('[data-field-multiple]').disabled).toBe(false);
    });
});

describe('switching between one value and several', () => {
    it('moves the single default into the first row', async () => {
        await load({value: 'only', useDefault: true});

        change(field('multiple'), true);
        await settle();

        expect(rows().map(source => source.value)).toEqual(['only']);
        expect(shown('[data-default-multiple]')).toBe(true);
        expect(shown('[data-default-single]')).toBe(false);
        expect(query('[data-default-single]').disabled).toBe(true);
    });

    it('keeps the rows that have values', async () => {
        await load({value: 'only', useDefault: true, values: ['kept']});

        change(field('multiple'), true);

        expect(rows().map(source => source.value)).toEqual(['kept']);
    });

    it('moves one value back into the single field', async () => {
        await load({multiple: true, useDefault: true, values: ['', 'one']});

        change(field('multiple'), false);

        expect(single().value).toBe('one');
        expect(shown('[data-default-single]')).toBe(true);
        expect(shown('[data-default-multiple]')).toBe(false);
    });

    it('asks which of several values to keep', async () => {
        await load({multiple: true, useDefault: true, values: ['one', 'two']});

        change(field('multiple'), false);

        expect(field('multiple').checked).toBe(true);
        expect(shown('[data-default-choice]')).toBe(true);
        expect(query('[data-default-choice]').disabled).toBe(false);
        expect([...query('#default-choice').options].map(option => [option.value, option.textContent])).toEqual([['one', '1. one'], ['two', '2. two']]);
        expect(document.activeElement).toBe(query('#default-choice'));

        query('#default-choice').value = 'two';
        query('[data-default-choose]').click();

        expect(single().value).toBe('two');
        expect(field('multiple').checked).toBe(false);
        expect(shown('[data-default-choice]')).toBe(false);
        expect(shown('[data-default-single]')).toBe(true);
        expect(document.activeElement).toBe(control());
        expect(control().value).toBe('two');
    });

    it('names the records of a relation by their labels', async () => {
        await load({type: 'relation', target: '7', multiple: true, values: ['1', '2']});

        change(field('multiple'), false);

        expect([...query('#default-choice').options].map(option => option.textContent)).toEqual(['1. Record 1', '2. Record 2']);
    });

    it('keeps several values when the choice is cancelled', async () => {
        await load({multiple: true, useDefault: true, values: ['one', 'two']});

        change(field('multiple'), false);
        query('[data-default-cancel]').click();

        expect(shown('[data-default-choice]')).toBe(false);
        expect(field('multiple').checked).toBe(true);
        expect(document.activeElement).toBe(field('multiple'));
        expect(rows().map(source => source.value)).toEqual(['one', 'two']);
    });

    it('asks nothing for a date that is not fixed', async () => {
        await load({type: 'date', dateMode: 'current', multiple: true, values: ['2026-01-01', '2026-01-02']});

        change(field('multiple'), false);

        expect(shown('[data-default-choice]')).toBe(false);
        expect(field('multiple').checked).toBe(false);
        expect(single().value).toBe('');
    });

    it('hides the choice once the date is no longer fixed', async () => {
        await load({type: 'date', dateMode: 'fixed', useDefault: true, multiple: true, values: ['2026-01-01', '2026-01-02']});
        change(field('multiple'), false);
        expect(shown('[data-default-choice]')).toBe(true);

        change(field('date_default_mode'), 'none');

        expect(shown('[data-default-choice]')).toBe(false);
    });
});

describe('the default of another type', () => {
    it('starts empty, and comes back with the type', async () => {
        await load({type: 'string', value: 'text', useDefault: true});

        await switchType('integer');
        expect(single().value).toBe('');
        expect(field('use_default').checked).toBe(false);

        single().value = '42';
        await switchType('string');
        expect(single().value).toBe('text');
        expect(field('use_default').checked).toBe(true);

        await switchType('integer');
        expect(single().value).toBe('42');
    });

    it('is the same for the kinds of text', async () => {
        await load({type: 'string', value: 'text', useDefault: true, multiple: true, values: ['a', 'b']});
        change(field('multiple'), false);

        await switchType('text');

        expect(shown('[data-default-choice]')).toBe(true);
        expect(rows().map(source => source.value)).toEqual(['a', 'b']);

        expect(single().value).toBe('text');
        expect(field('use_default').checked).toBe(true);
    });

    it('keeps the rows of each type', async () => {
        await load({type: 'string', multiple: true, values: ['a', 'b'], useDefault: true});

        await switchType('integer');
        expect(rows().map(source => source.value)).toEqual(['']);

        rows()[0].value = '5';
        await switchType('string');
        expect(rows().map(source => source.value)).toEqual(['a', 'b']);

        await switchType('integer');
        expect(rows().map(source => source.value)).toEqual(['5']);
    });

    it('closes the choice between values', async () => {
        await load({type: 'string', multiple: true, values: ['a', 'b'], useDefault: true});
        change(field('multiple'), false);

        await switchType('integer');

        expect(shown('[data-default-choice]')).toBe(false);
    });

    it('loads the names of the records chosen for a relation it comes back to', async () => {
        const server = fakeServer(() => json({options: [{code: '3', label: 'Gamma'}]}));
        await load({type: 'relation', target: '7', value: '3'});

        await switchType('string');
        await switchType('relation');
        await settle();

        expect(single().value).toBe('3');
        expect(server.requests).toHaveLength(1);
        expect(picker.options.getOptions()).toEqual([{code: '3', label: 'Gamma'}]);
    });
});

describe('a file field', () => {
    it('has no default', async () => {
        await load({useDefault: true});

        await switchType('file');

        expect(field('use_default').checked).toBe(false);
        expect(shown('[data-default-settings]')).toBe(false);
        expect(shown('[data-field-types="file"]')).toBe(true);
        expect(shown('[data-field-types="string text html"]')).toBe(false);
        expect(query('[data-field-types="string text html"]').disabled).toBe(true);
    });

    it('drops a default it was saved with', async () => {
        await load({type: 'file', useDefault: true});

        expect(field('use_default').checked).toBe(false);
    });

    it('chooses a group of file types at once', async () => {
        await load({type: 'file', mimeTypes: ['image/png']});
        const toggler = document.getElementById('group-1');

        expect(toggler.hidden).toBe(false);
        expect(toggler.checked).toBe(false);
        expect(toggler.indeterminate).toBe(true);

        change(document.getElementById('mime-1'), true);
        expect(toggler.checked).toBe(true);
        expect(toggler.indeterminate).toBe(false);

        change(toggler, false);
        expect(document.getElementById('mime-0').checked).toBe(false);
        expect(document.getElementById('mime-1').checked).toBe(false);

        change(document.getElementById('mime-0'), false);
        expect(toggler.indeterminate).toBe(false);
        expect(toggler.checked).toBe(false);
    });

    it('converts the size to the unit chosen', async () => {
        await load({type: 'file', maxFileBytes: '2048', sizeUnit: '1'});

        change(field('file_size_unit'), '1024');
        expect(field('max_file_bytes').value).toBe('2');

        change(field('file_size_unit'), '1048576');
        expect(field('max_file_bytes').value).toBe(String(2 / 1024));

        field('max_file_bytes').value = '';
        change(field('file_size_unit'), '1');
        expect(field('max_file_bytes').value).toBe('');

        field('max_file_bytes').value = '3';
        change(field('file_size_unit'), '1024');
        expect(field('max_file_bytes').value).toBe('0.0029296875');
    });
});

describe('the role of a field', () => {
    it('offers the roles that fit the type and the number of values', async () => {
        await load({type: 'string'});
        const title = query('#field-role [value="title"]');
        const gallery = query('#field-role [value="gallery"]');

        expect([title.hidden, title.disabled]).toEqual([false, false]);
        expect([gallery.hidden, gallery.disabled]).toEqual([true, true]);
        expect(shown('[data-field-role]')).toBe(true);

        await switchType('file');
        expect(title.hidden).toBe(true);
        expect(gallery.hidden).toBe(true);
        expect(shown('[data-field-role]')).toBe(false);

        change(field('multiple'), true);
        expect(gallery.hidden).toBe(false);
        expect(shown('[data-field-role]')).toBe(true);
    });

    it('drops a role that no longer fits', async () => {
        await load({type: 'string', role: 'title'});

        await switchType('integer');

        expect(field('role').value).toBe('');
        expect(shown('[data-field-role]')).toBe(false);
    });
});

describe('the default of an HTML field', () => {
    it('is edited in an editor that takes the label of the field', async () => {
        await load({type: 'html', value: '<p>Hi</p>', useDefault: true});

        const wrapper = single().closest('[data-default-html]');
        expect(wrapper).not.toBeNull();
        expect(wrapper.querySelector('label')).toBeNull();
        expect(wrapper.querySelectorAll('textarea')).toHaveLength(1);
        expect(single().getAttribute('aria-label')).toBe('Default value');
        expect(single().hidden).toBe(false);
        expect(single().value).toBe('<p>Hi</p>');
        expect(editors.calls.filter(([call]) => call === 'initialize').map(([, root]) => root)).toEqual([wrapper]);
    });

    it('takes the label of the editor when the field has none', async () => {
        await load({type: 'html', multiple: true, values: ['<p>a</p>'], useDefault: true});
        document.querySelector('label[for="field-default_0"]').remove();

        await switchType('text');
        await switchType('html');

        expect(rows()[0].getAttribute('aria-label')).toBe('Editor default');
    });

    it('wraps no field that is switched off', async () => {
        await load({type: 'html', value: '<p>Hi</p>', useDefault: true, multiple: true, values: ['<p>a</p>']});

        expect(single().closest('[data-default-html]')).toBeNull();
        expect(rows()[0].closest('[data-default-html]')).not.toBeNull();
        expect(editors.calls.filter(([call]) => call === 'initialize')).toHaveLength(1);
    });

    it('shows the textarea that was replaced by an input', async () => {
        await load({type: 'string', value: 'Hi', useDefault: true});
        expect(single().hidden).toBe(true);

        await switchType('html');

        expect(single().closest('[data-default-html]')).not.toBeNull();
        expect(single().hidden).toBe(false);
    });

    it('wraps a row once it is added', async () => {
        await load({type: 'html', multiple: true, values: ['<p>a</p>'], useDefault: true});

        query('[data-default-multiple] [data-repeat-op="add"]').click();
        await settle();

        expect(rows()).toHaveLength(2);
        expect(rows()[1].closest('[data-default-html]')).not.toBeNull();
    });

    it('empties the editors it could not close when the type changes', async () => {
        await load({type: 'html', value: '<p>Hi</p>', multiple: false, useDefault: true});
        change(field('multiple'), true);
        await settle();
        editors.removable = false;
        editors.calls = [];

        await switchType('integer');

        const set = editors.calls.filter(([call]) => call === 'set');
        expect(set.map(([, root, value]) => [root, value])).toEqual([
            [single().closest('[data-default-html]'), ''],
            [rows()[0].closest('[data-default-html]'), ''],
        ]);
    });

    it('becomes a plain textarea for another type', async () => {
        await load({type: 'html', value: '<p>Hi</p>', useDefault: true});
        const wrapper = single().closest('[data-default-html]');

        await switchType('text');

        expect(single().closest('[data-default-html]')).toBeNull();
        expect(wrapper.isConnected).toBe(false);
        expect(editors.calls.some(([call, root]) => call === 'remove' && root === wrapper)).toBe(true);
        expect(single().value).toBe('<p>Hi</p>');
    });

    it('stays in the editor when it refuses to close', async () => {
        await load({type: 'html', value: '<p>Hi</p>', useDefault: true});
        editors.removable = false;

        await switchType('text');

        expect(single().closest('[data-default-html]')).not.toBeNull();
    });

    it('is written through the editor', async () => {
        await load({type: 'html', value: '<p>Hi</p>', useDefault: true, values: ['<p>a</p>', '<p>b</p>']});
        change(field('multiple'), true);
        await settle();

        change(field('multiple'), false);
        query('#default-choice').value = '<p>b</p>';
        query('[data-default-choose]').click();

        const set = editors.calls.filter(([call]) => call === 'set');
        expect(set.at(-1).slice(1)).toEqual([single().closest('[data-default-html]'), '<p>b</p>']);
        expect(single().value).toBe('<p>b</p>');
        expect(document.activeElement).toBe(single());
    });

    it('is moved through the editors between one value and several', async () => {
        await load({type: 'html', value: '', useDefault: true, values: ['', '<p>a</p>']});
        change(field('multiple'), true);
        await settle();
        editors.calls = [];

        change(field('multiple'), false);
        expect(editors.calls.filter(([call]) => call === 'set').map(([, root, value]) => [root, value])).toEqual([[single().closest('[data-default-html]'), '<p>a</p>']]);
        expect(single().value).toBe('<p>a</p>');
        await settle();

        rows().forEach(source => { source.value = ''; });
        change(field('multiple'), true);
        expect(editors.calls.filter(([call]) => call === 'set').at(-1).slice(1)).toEqual([rows()[0].closest('[data-default-html]'), '<p>a</p>']);
        expect(rows()[0].value).toBe('<p>a</p>');
    });

    it('comes back with the type through the editor', async () => {
        await load({type: 'html', value: '<p>Hi</p>', multiple: true, values: ['<p>a</p>'], useDefault: true});

        change(field('type'), 'integer');
        await settle();
        change(field('type'), 'html');
        await settle();
        await settle();

        expect(single().value).toBe('<p>Hi</p>');
        expect(rows()[0].value).toBe('<p>a</p>');
        expect(rows()[0].closest('[data-default-html]')).not.toBeNull();
    });

    it('says when the editors could not be updated', async () => {
        await load({type: 'text', value: 'x', useDefault: true});
        query('[data-default-editor-template]').remove();

        await switchType('html');

        expect(console.error).toHaveBeenCalledWith('Could not update default editors.', expect.any(TypeError));
    });
});

describe('the types of the settings', () => {
    it('shows the settings of the type chosen', async () => {
        await load({type: 'integer'});

        expect(shown('[data-field-types="integer double"]')).toBe(true);
        expect(query('[data-field-types="integer double"]').disabled).toBe(false);
        expect(shown('[data-field-types="select"]')).toBe(false);
        expect(query('[data-field-types="select"]').disabled).toBe(true);

        await switchType('select');
        expect(shown('[data-field-types="select"]')).toBe(true);
        expect(shown('[data-field-types="integer double"]')).toBe(false);
    });

    it('shows the default only when it is used', async () => {
        await load({value: 'x'});

        expect(shown('[data-default-single]')).toBe(false);

        change(field('use_default'), true);

        expect(shown('[data-default-single]')).toBe(true);
        expect(query('[data-default-single]').disabled).toBe(false);
    });
});

describe('the form', () => {
    it('sends the type its default was written for', async () => {
        await load({type: 'string'});
        field('type').value = 'integer';

        form().dispatchEvent(new Event('submit', {cancelable: true}));

        expect(field('default_type').value).toBe('integer');
    });

    it('closes the choice between values when reset', async () => {
        await load({multiple: true, useDefault: true, values: ['a', 'b']});
        change(field('multiple'), false);
        expect(shown('[data-default-choice]')).toBe(true);

        form().reset();
        await settle();

        expect(shown('[data-default-choice]')).toBe(false);
    });

    it('comes back to what it was when reset', async () => {
        fakeServer(() => new Promise(() => {}));
        await load({
            type: 'string', value: 'text', useDefault: true, multiple: true, values: ['a', 'b'],
            lookupOptions: [{code: '1', label: 'One'}], mimeTypes: ['image/png'], maxFileBytes: '2048',
        });
        await switchType('integer');
        single().value = '42';
        await switchType('relation');
        picker.options.search('x');
        expect(query('[data-default-lookup]').getAttribute('aria-busy')).toBe('true');
        change(field('file_size_unit'), '1024');
        change(document.getElementById('mime-1'), true);
        expect(document.getElementById('group-1').indeterminate).toBe(false);

        form().reset();
        await settle();

        expect(field('type').value).toBe('string');
        expect(query('[data-default-lookup]').hasAttribute('aria-busy')).toBe(false);
        expect(shown('[data-default-choice]')).toBe(false);
        expect(picker.options.getOptions()).toEqual([{code: '1', label: 'One'}]);
        expect(document.getElementById('group-1').indeterminate).toBe(true);
        expect(shown('[data-default-lookup]')).toBe(false);
        expect(shown('[data-field-types="string text html"]')).toBe(true);

        field('max_file_bytes').value = '2048';
        change(field('file_size_unit'), '1024');
        expect(field('max_file_bytes').value).toBe('2');

        await switchType('integer');
        expect(single().value).toBe('');
        await switchType('string');
        expect(field('use_default').checked).toBe(true);
    });
});
