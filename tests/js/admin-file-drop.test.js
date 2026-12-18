import { beforeAll, beforeEach, describe, expect, it } from 'vitest';

/** The field as @admin/components/ui/file-drop.twig draws it. */
const field = (id, attributes, data = '') => `
    <form>
        <div class="admin-file-drop" data-file-drop data-remove-label="Remove: %s" ${data}>
            <label class="form-label" for="${id}">Screenshots</label>
            <input type="file" id="${id}" name="${id}[]" hidden ${attributes} data-file-drop-input>
            <div class="admin-file-drop__zone" data-file-drop-zone>
                <div data-file-drop-empty>
                    <span>Drop the files here</span>
                    <button type="button" data-file-drop-browse>Choose files</button>
                </div>
                <ul data-file-drop-list hidden>
                    <li data-file-drop-more><button type="button" data-file-drop-browse>Add more</button></li>
                </ul>
            </div>
            <div data-file-drop-status></div>
            <template data-file-drop-icon-remove><svg class="remove-icon"></svg></template>
            <template data-file-drop-icon-file><svg class="file-icon"></svg></template>
        </div>
    </form>`;

const picture = name => new File(['picture'], name, {type: 'image/png'});
const text = name => new File(['text'], name, {type: 'text/plain'});

const input = id => document.getElementById(id);
const root = id => input(id).closest('[data-file-drop]');
const zone = id => root(id).querySelector('[data-file-drop-zone]');
const listed = id => [...root(id).querySelectorAll('.admin-file-drop__name')].map(name => name.textContent);
const sent = id => [...input(id).files].map(file => file.name);

/** What the picker of the browser does: the field gets the files picked in it, and nothing else. */
function pick(id, ...files) {
    const transfer = new DataTransfer();
    files.forEach(file => transfer.items.add(file));
    input(id).files = transfer.files;
    input(id).dispatchEvent(new Event('change', {bubbles: true}));
}

function drop(id, ...files) {
    const transfer = new DataTransfer();
    files.forEach(file => transfer.items.add(file));
    const event = new Event('drop', {bubbles: true, cancelable: true});
    Object.defineProperty(event, 'dataTransfer', {value: transfer});
    zone(id).dispatchEvent(event);
    return event;
}

beforeAll(async () => {
    URL.createObjectURL = file => `blob:${file.name}`;
    URL.revokeObjectURL = () => {};
    document.body.innerHTML = field('shots', 'accept="image/*" multiple') + field('single', '')
        + field('limited', 'multiple', 'data-max-size="10" data-too-large-label="%s is larger than 10 B."');
    await import('../../themes/default/src/admin/js/file-drop.ts');
});

beforeEach(() => {
    // Every test starts from an empty field: what is listed is taken back.
    for (const id of ['shots', 'single', 'limited']) {
        root(id).querySelectorAll('.admin-file-drop__remove').forEach(button => button.click());
    }
});

describe('a field of files with a drop zone', () => {
    it('says what to do while it is empty and shows the tiles once something is chosen', () => {
        const empty = root('shots').querySelector('[data-file-drop-empty]');
        const list = root('shots').querySelector('[data-file-drop-list]');
        expect(empty.hidden).toBe(false);
        expect(list.hidden).toBe(true);

        pick('shots', picture('one.png'));

        expect(empty.hidden).toBe(true);
        expect(list.hidden).toBe(false);
        expect(list.lastElementChild.matches('[data-file-drop-more]')).toBe(true);
    });

    it('adds what is picked to what was picked before, and sends them all', () => {
        pick('shots', picture('one.png'));
        pick('shots', picture('two.png'), picture('three.png'));

        expect(listed('shots')).toEqual(['one.png', 'two.png', 'three.png']);
        expect(sent('shots')).toEqual(['one.png', 'two.png', 'three.png']);
    });

    it('takes dropped files, leaving out what the field does not accept', () => {
        const event = drop('shots', picture('dropped.png'), text('notes.txt'));

        expect(event.defaultPrevented).toBe(true);
        expect(sent('shots')).toEqual(['dropped.png']);
    });

    it('shows a preview of a picture, named as text', () => {
        pick('shots', picture('<b>shot</b>.png'));

        const item = root('shots').querySelector('.admin-file-drop__item');
        expect(item.querySelector('img').getAttribute('src')).toBe('blob:<b>shot</b>.png');
        expect(item.querySelector('.admin-file-drop__name').childElementCount).toBe(0);
        expect(item.querySelector('.admin-file-drop__size').textContent).not.toBe('');
        const remove = item.querySelector('.admin-file-drop__remove');
        expect(remove.getAttribute('aria-label')).toBe('Remove: <b>shot</b>.png');
        expect(remove.querySelector('svg.remove-icon')).not.toBeNull();
    });

    it('takes a file back before the form is sent', () => {
        pick('shots', picture('keep.png'), picture('drop.png'));

        root('shots').querySelectorAll('.admin-file-drop__remove')[1].click();

        expect(listed('shots')).toEqual(['keep.png']);
        expect(sent('shots')).toEqual(['keep.png']);
    });

    it('marks the zone while something is dragged over it', () => {
        const over = new Event('dragover', {bubbles: true, cancelable: true});
        zone('shots').dispatchEvent(over);
        expect(over.defaultPrevented).toBe(true);
        expect(zone('shots').classList.contains('admin-file-drop__zone--over')).toBe(true);

        zone('shots').dispatchEvent(new Event('dragleave', {bubbles: true}));
        expect(zone('shots').classList.contains('admin-file-drop__zone--over')).toBe(false);
    });

    it('keeps one file in a field that takes one', () => {
        pick('single', text('first.txt'));
        drop('single', text('second.txt'), text('third.txt'));

        expect(sent('single')).toEqual(['second.txt']);
        expect(root('single').querySelector('img')).toBeNull();
        expect(root('single').querySelector('.admin-file-drop__thumb svg.file-icon')).not.toBeNull();
    });

    it('turns away a file larger than the server takes, and says so', () => {
        const status = root('limited').querySelector('[data-file-drop-status]');

        pick('limited', new File(['small'], 'small.txt'), new File(['far too large'], 'large.txt'));

        expect(sent('limited')).toEqual(['small.txt']);
        expect(status.textContent).toBe('large.txt is larger than 10 B.');

        pick('limited', new File(['tiny'], 'tiny.txt'));
        expect(status.textContent).toBe('', 'The next choice clears what was said.');
    });

    it('opens the picker from its buttons and from the empty space of the zone, not from a tile', () => {
        pick('shots', picture('tile.png'));
        let opened = 0;
        const count = () => { opened++; };
        input('shots').addEventListener('click', count);

        root('shots').querySelectorAll('[data-file-drop-browse]').forEach(button => button.click());
        zone('shots').click();
        root('shots').querySelector('.admin-file-drop__remove').click();
        input('shots').removeEventListener('click', count);

        expect(opened).toBe(3);
    });
});
