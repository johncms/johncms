import { afterEach, describe, expect, it, vi } from 'vitest';
import { fakeServer, json, settle } from './support/server.js';

/** The files already uploaded, as the server describes them. */
const files = {
    7: {code: '7', label: 'photo.png', url: '/files/7.png', sizeLabel: '2 KB', image: true},
    8: {code: '8', label: 'report.pdf', url: '/files/8.pdf', sizeLabel: '5 KB', image: false},
};

const option = ({code, label, url, sizeLabel, image}, selected) =>
    `<option value="${code}"${selected ? ' selected' : ''} data-file-label="${label}" data-file-url="${url}" data-file-size="${sizeLabel}" data-file-image="${image ? '1' : '0'}">${label}</option>`;

/** One value of the field (collections admin/components/file-value.twig). */
const widget = (index, value = '') => `
    <div data-file-widget data-index="${index}">
        <div data-file-native>
            <select name="file[${index}]" data-file-select>
                <option value=""${value === '' ? ' selected' : ''}>No value</option>
                ${Object.values(files).map(file => option(file, file.code === value)).join('')}
                ${value !== '' && !files[value] ? `<option value="${value}" selected>Unavailable file</option>` : ''}
            </select>
        </div>
        <div data-file-card hidden>
            <div data-file-preview></div>
            <div data-file-actions hidden>
                <button type="button" data-file-browse>Replace</button>
                <button type="button" data-file-pick>Choose another</button>
                <button type="button" data-file-remove>Remove</button>
            </div>
        </div>
        <div data-file-drop hidden>
            <button type="button" data-file-browse>Upload a file</button>
            <button type="button" data-file-pick>Choose from uploaded</button>
        </div>
        <input type="file" hidden data-file-upload-input>
        <div data-file-status></div>
    </div>`;

/** The field (item-field.twig); with rows, a button that adds one, up to a limit, as the repeated values do. */
const markup = (values, rows) => `
    <form id="form">
        <input type="hidden" name="csrf_token" value="token">
        <div data-file-field data-source="/admin/files" data-upload-url="/admin/upload" data-max-bytes="1000"
             data-too-large="Too large" data-loading="Loading" data-empty="Nothing found" data-error="Could not load"
             data-more="Refine the search" data-unavailable="Unavailable" data-too-many="Too many" data-uploading="Still uploading"
             data-upload-error="Could not upload" data-uploaded="Uploaded" data-chosen="Chosen" data-cleared="Cleared">
            <label for="f_file">File</label>
            <template data-file-icon><svg data-icon="file"></svg></template>
            <dialog data-file-picker>
                <button type="button" data-file-picker-close>Close</button>
                <input type="search" data-file-picker-query>
                <div data-file-picker-results></div>
                <div data-file-picker-status></div>
            </dialog>
            <div data-rows>${values.map((value, index) => widget(index, value)).join('')}</div>
            ${rows ? `<button type="button" data-repeat-op="add" data-limit="${rows}">Add</button><div data-repeat-status></div>` : ''}
        </div>
    </form>`;

/** happy-dom selects another option than the one the markup marks: it is selected again. */
function selectMarked(root) {
    root.querySelectorAll('option[selected]').forEach(option => { option.selected = true; });
}

async function load(values = [''], {rows = 0, answer = () => json({files: Object.values(files)})} = {}) {
    vi.resetModules();
    const server = fakeServer(answer);
    document.body.innerHTML = markup(values, rows);
    selectMarked(document);
    const add = document.querySelector('[data-repeat-op="add"]');
    add?.addEventListener('click', () => {
        const list = document.querySelector('[data-rows]');
        if (list.children.length < Number(add.dataset.limit)) {
            list.insertAdjacentHTML('beforeend', widget(list.children.length));
            selectMarked(list.lastElementChild);
        }
    });
    HTMLDialogElement.prototype.showModal ??= function () { this.open = true; };
    await import('../../themes/default/src/admin/js/collection-files.js');

    return server;
}

const widgetAt = (index = 0) => document.querySelectorAll('[data-file-widget]')[index];
const part = (selector, index = 0) => widgetAt(index).querySelector(selector);
const status = (index = 0) => part('[data-file-status]', index);
const picker = () => document.querySelector('[data-file-picker]');
const tiles = () => [...document.querySelectorAll('[data-file-picker-results] button')];
const pickerStatus = () => document.querySelector('[data-file-picker-status]').textContent;
const upload = name => ({uploaded: 1, id: 9, name, url: `/files/${name}`, size_label: '1 KB', image: false});
const file = (name, size = 10) => new File(['x'.repeat(size)], name);

/** Files chosen in the browser's dialog of a widget. */
function chooseFiles(index, list) {
    const input = part('[data-file-upload-input]', index);
    Object.defineProperty(input, 'files', {configurable: true, value: list});
    input.dispatchEvent(new Event('change', {bubbles: true}));
}

function drag(type, target, list = [], related = null) {
    const event = new Event(type, {bubbles: true, cancelable: true});
    Object.defineProperty(event, 'dataTransfer', {value: {types: list.length ? ['Files'] : ['text/plain'], files: list}});
    Object.defineProperty(event, 'relatedTarget', {value: related});
    target.dispatchEvent(event);

    return event;
}

afterEach(() => {
    vi.useRealTimers();
});

describe('a file field', () => {
    it('shows the card of the file chosen, with its picture and a link to it', async () => {
        await load(['7']);

        expect(part('[data-file-native]').hidden).toBe(true);
        expect(part('[data-file-card]').hidden).toBe(false);
        expect(part('[data-file-actions]').hidden).toBe(false);
        expect(part('[data-file-drop]').hidden).toBe(true);
        const link = part('[data-file-preview] a');
        expect([link.getAttribute('href'), link.target, link.rel, link.textContent]).toEqual(['/files/7.png', '_blank', 'noopener', 'photo.png']);
        expect(part('[data-file-preview] span.small').textContent).toBe('2 KB');
        expect(part('[data-file-preview] img').getAttribute('src')).toBe('/files/7.png');
        expect(part('[data-file-preview] img').alt).toBe('photo.png');
        expect(document.querySelector('[data-file-field] > label').hasAttribute('for')).toBe(false);
    });

    it('shows an icon for a file that is no picture', async () => {
        await load(['8']);

        expect(part('[data-file-preview] img')).toBeNull();
        expect(part('[data-file-preview] [data-icon="file"]')).not.toBeNull();
    });

    it('says when the file chosen is no longer there', async () => {
        await load(['99']);

        expect(part('[data-file-preview]').textContent).toBe('Unavailable');
        expect(part('[data-file-preview] a')).toBeNull();
    });

    it('offers to drop or pick a file while none is chosen, one at a time without rows', async () => {
        await load(['']);

        expect(part('[data-file-card]').hidden).toBe(true);
        expect(part('[data-file-drop]').hidden).toBe(false);
        expect(part('[data-file-upload-input]').multiple).toBe(false);
    });

    it('takes several files at once when it has rows', async () => {
        await load([''], {rows: 3});

        expect(part('[data-file-upload-input]').multiple).toBe(true);
    });

    it('lets the file go, back to the drop zone with the caret', async () => {
        await load(['7']);

        part('[data-file-remove]').click();

        expect(part('[data-file-select]').value).toBe('');
        expect(part('[data-file-drop]').hidden).toBe(false);
        expect(part('[data-file-preview]').childElementCount).toBe(0);
        expect(status().textContent).toBe('Cleared');
        expect(document.activeElement).toBe(part('[data-file-drop] [data-file-browse]'));
    });

    it('opens the dialog of the browser for a file to upload', async () => {
        await load(['']);
        const click = vi.spyOn(part('[data-file-upload-input]'), 'click').mockImplementation(() => {});

        part('[data-file-drop] [data-file-browse]').click();

        expect(click).toHaveBeenCalled();
    });

    it('draws its values again when the rows change', async () => {
        await load(['']);
        part('[data-file-select]').value = '8';

        document.querySelector('[data-file-field]').dispatchEvent(new CustomEvent('collection:values-changed'));

        expect(part('[data-file-preview] a').textContent).toBe('report.pdf');
    });
});

describe('an upload', () => {
    it('sends the file and chooses what the server made of it', async () => {
        const server = await load(['7'], {answer: () => json(upload('new.txt'))});

        chooseFiles(0, [file('new.txt')]);
        expect(widgetAt().getAttribute('aria-busy')).toBe('true');
        expect(part('[data-file-actions] [data-file-pick]').disabled).toBe(true);
        expect(status().textContent).toBe('Still uploading');
        await settle();

        expect(server.requests[0].url).toBe('https://site.test/admin/upload');
        expect(server.requests[0].method).toBe('POST');
        expect(server.requests[0].body.get('upload').name).toBe('new.txt');
        expect(server.requests[0].body.get('csrf_token')).toBe('token');
        expect(part('[data-file-select]').value).toBe('9');
        expect(part('[data-file-preview] a').textContent).toBe('new.txt');
        expect(status().textContent).toBe('Uploaded');
        expect(status().classList.contains('text-danger')).toBe(false);
        expect(widgetAt().hasAttribute('aria-busy')).toBe(false);
        expect(part('[data-file-actions] [data-file-pick]').disabled).toBe(false);
        expect(part('[data-file-upload-input]').value).toBe('');
    });

    it('is not sent for a file over the limit', async () => {
        const server = await load(['']);

        chooseFiles(0, [file('big.bin', 1001)]);
        await settle();

        expect(server.requests).toHaveLength(0);
        expect(status().textContent).toBe('Too large');
        expect(status().classList.contains('text-danger')).toBe(true);
    });

    it('says what the server refused', async () => {
        await load([''], {answer: () => json({uploaded: 0, error: {message: 'Wrong type'}}, {status: 422})});

        chooseFiles(0, [file('a.exe')]);
        await settle();

        expect(status().textContent).toBe('Wrong type');
        expect(status().classList.contains('text-danger')).toBe(true);
        expect(part('[data-file-select]').value).toBe('');
    });

    it('says it failed when the answer is not of a file', async () => {
        await load([''], {answer: () => json({uploaded: 1, id: 0, name: 'a.txt'})});

        chooseFiles(0, [file('a.txt')]);
        await settle();

        expect(status().textContent).toBe('Could not upload');
    });

    it('says it failed when the network did', async () => {
        await load([''], {answer: () => { throw new TypeError('Network'); }});

        chooseFiles(0, [file('a.txt')]);
        await settle();

        expect(status().textContent).toBe('Could not upload');
    });

    it('holds the form back while it goes', async () => {
        let answer;
        await load([''], {answer: () => new Promise(resolve => { answer = resolve; })});
        chooseFiles(0, [file('a.txt')]);
        status().textContent = '';

        const submit = new Event('submit', {cancelable: true});
        document.getElementById('form').dispatchEvent(submit);

        expect(submit.defaultPrevented).toBe(true);
        expect(status().textContent).toBe('Still uploading');
        expect(status().classList.contains('text-danger')).toBe(true);
        answer(json(upload('a.txt')));
        await settle();
        const after = new Event('submit', {cancelable: true});
        document.getElementById('form').dispatchEvent(after);
        expect(after.defaultPrevented).toBe(false);
    });

    it('is not started twice for a widget', async () => {
        const server = await load([''], {answer: () => new Promise(() => {})});

        chooseFiles(0, [file('a.txt')]);
        chooseFiles(0, [file('b.txt')]);
        drag('drop', part('[data-file-drop]'), [file('c.txt')]);
        await settle();

        expect(server.requests).toHaveLength(1);
    });

    it('is stopped by a reset of the form, the field drawn as it was', async () => {
        await load(['7'], {answer: () => new Promise(() => {})});
        chooseFiles(0, [file('a.txt')]);

        document.getElementById('form').reset();
        await settle();

        expect(fetch.mock.calls[0][1].signal.aborted).toBe(true);
        expect(widgetAt().hasAttribute('aria-busy')).toBe(false);
        expect(status().textContent).toBe('');
        expect(part('[data-file-preview] a').textContent).toBe('photo.png');
    });

    it('of several files fills the empty rows, then adds new ones', async () => {
        let id = 20;
        const server = await load(['7', '', '8'], {rows: 5, answer: request => json({...upload(request.body.get('upload').name), id: id++})});

        chooseFiles(0, [file('a.txt'), file('b.txt'), file('c.txt')]);
        await settle();

        expect(server.requests.map(request => request.body.get('upload').name)).toEqual(['a.txt', 'b.txt', 'c.txt']);
        expect([0, 1, 2, 3].map(index => part('[data-file-preview] a', index)?.textContent)).toEqual(['a.txt', 'b.txt', 'report.pdf', 'c.txt']);
    });

    it('of more files than the rows allow says so', async () => {
        const server = await load([''], {rows: 2, answer: () => json(upload('x.txt'))});

        chooseFiles(0, [file('a.txt'), file('b.txt'), file('c.txt')]);
        await settle();

        expect(server.requests).toHaveLength(2);
        expect(document.querySelector('[data-repeat-status]').textContent).toBe('Too many');
    });
});

describe('a file dragged over', () => {
    it('marks the widget, and lets it go when it leaves', async () => {
        await load(['']);
        const drop = part('[data-file-drop]');

        expect(drag('dragover', drop, [file('a.txt')]).defaultPrevented).toBe(true);
        expect(widgetAt().classList.contains('is-dropping')).toBe(true);

        drag('dragleave', drop, [], part('[data-file-drop] [data-file-pick]'));
        expect(widgetAt().classList.contains('is-dropping')).toBe(true);

        drag('dragleave', drop, [], document.body);
        expect(widgetAt().classList.contains('is-dropping')).toBe(false);
    });

    it('is not taken when it carries no file', async () => {
        await load(['']);

        expect(drag('dragover', part('[data-file-drop]')).defaultPrevented).toBe(false);
        expect(widgetAt().classList.contains('is-dropping')).toBe(false);
    });

    it('is uploaded when dropped', async () => {
        const server = await load([''], {answer: () => json(upload('d.txt'))});
        drag('dragover', part('[data-file-drop]'), [file('d.txt')]);

        const drop = drag('drop', part('[data-file-drop]'), [file('d.txt')]);
        await settle();

        expect(drop.defaultPrevented).toBe(true);
        expect(widgetAt().classList.contains('is-dropping')).toBe(false);
        expect(server.requests).toHaveLength(1);
        expect(part('[data-file-select]').value).toBe('9');
    });
});

describe('the picker of uploaded files', () => {
    it('opens with every file, the one chosen marked', async () => {
        const server = await load(['8']);

        part('[data-file-actions] [data-file-pick]').click();
        expect(picker().open).toBe(true);
        expect(document.activeElement).toBe(document.querySelector('[data-file-picker-query]'));
        expect(picker().getAttribute('aria-busy')).toBe('true');
        expect(pickerStatus()).toBe('Loading');
        await settle();

        expect(server.requests[0].url).toBe('https://site.test/admin/files?q=');
        expect(tiles().map(tile => tile.textContent)).toEqual(['photo.png2 KB', 'report.pdf5 KB']);
        expect(tiles().map(tile => tile.getAttribute('aria-current'))).toEqual([null, 'true']);
        expect(tiles()[0].querySelector('img').getAttribute('src')).toBe('/files/7.png');
        expect(picker().hasAttribute('aria-busy')).toBe(false);
        expect(pickerStatus()).toBe('');
    });

    it('chooses the file clicked, and closes', async () => {
        await load(['']);
        part('[data-file-drop] [data-file-pick]').click();
        await settle();

        tiles()[0].click();

        expect(picker().open).toBe(false);
        expect(part('[data-file-select]').value).toBe('7');
        expect(part('[data-file-preview] a').textContent).toBe('photo.png');
        expect(status().textContent).toBe('Chosen');
        expect(document.activeElement).toBe(part('[data-file-actions] [data-file-pick]'));
    });

    it('searches what is typed once the typing pauses, or at once on Enter', async () => {
        const server = await load(['']);
        part('[data-file-pick]').click();
        await settle();
        vi.useFakeTimers();
        const query = document.querySelector('[data-file-picker-query]');

        query.value = 'rep';
        query.dispatchEvent(new Event('input'));
        await vi.advanceTimersByTimeAsync(200);
        expect(server.requests).toHaveLength(1);
        await vi.advanceTimersByTimeAsync(50);
        expect(server.requests[1].url).toBe('https://site.test/admin/files?q=rep');

        query.value = 'phot';
        query.dispatchEvent(new Event('input'));
        const enter = new KeyboardEvent('keydown', {key: 'Enter', cancelable: true});
        query.dispatchEvent(enter);
        await vi.advanceTimersByTimeAsync(500);

        expect(enter.defaultPrevented).toBe(true);
        expect(server.requests.map(request => request.url.split('=')[1])).toEqual(['', 'rep', 'phot']);
    });

    it('says when nothing was found, or when there may be more', async () => {
        const server = await load([''], {answer: () => json({files: []})});
        part('[data-file-pick]').click();
        await settle();
        expect(pickerStatus()).toBe('Nothing found');

        server.handler = () => json({files: Array.from({length: 30}, (_, index) => ({...files[7], code: String(index + 1)}))});
        document.querySelector('[data-file-picker-query]').dispatchEvent(new KeyboardEvent('keydown', {key: 'Enter'}));
        await settle();
        expect(pickerStatus()).toBe('Refine the search');
    });

    it('says when the files could not be loaded', async () => {
        await load([''], {answer: () => json({files: [{code: 'x'}]})});
        part('[data-file-pick]').click();
        await settle();

        expect(pickerStatus()).toBe('Could not load');
        expect(document.querySelector('[data-file-picker-status]').classList.contains('text-danger')).toBe(true);
    });

    it('says what the server said of its failure', async () => {
        await load([''], {answer: () => json({error: {message: 'Denied'}}, {status: 403})});
        part('[data-file-pick]').click();
        await settle();

        expect(pickerStatus()).toBe('Denied');
    });

    it('stops its search when closed, by its button or a click beside it', async () => {
        await load([''], {answer: () => new Promise(() => {})});
        part('[data-file-pick]').click();
        picker().addEventListener('close', () => {}, {once: true});

        document.querySelector('[data-file-picker-close]').click();
        picker().dispatchEvent(new Event('close'));

        expect(picker().open).toBe(false);
        expect(fetch.mock.calls[0][1].signal.aborted).toBe(true);
        expect(picker().hasAttribute('aria-busy')).toBe(false);

        part('[data-file-pick]').click();
        picker().dispatchEvent(new MouseEvent('click', {bubbles: true}));
        expect(picker().open).toBe(false);
    });
});
