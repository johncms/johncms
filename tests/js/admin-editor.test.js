import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { ClassicEditor, Essentials, ImageBlock, ImageUpload, Paragraph, PendingActions } from 'ckeditor5';

// The editor is the real CKEditor, with what the module of the panel relies on; the test holds it
// back while it "loads", or makes it fail, through the module that creates it.
const creation = vi.hoisted(() => ({gate: null, fail: false, calls: 0}));
vi.mock('../../themes/default/src/admin/js/editor/create.js', () => ({
    createEditor: async textarea => {
        creation.calls++;
        await creation.gate;
        if (creation.fail) {
            throw new Error('No editor');
        }

        return ClassicEditor.create(textarea, {
            licenseKey: 'GPL',
            plugins: [Essentials, Paragraph, PendingActions, ImageBlock, ImageUpload],
        });
    },
}));

let admin;

/** A field of the panel (admin/components/ui/editor.twig). */
const field = (name, {upload = true, invalid = false, value = `<p>Text of ${name}</p>`} = {}) => `
    <div class="admin-editor" id="${name}" data-admin-editor data-language="en"
         data-upload-url="${upload ? '/admin/upload' : ''}"
         data-loading-message="Please wait" data-upload-message="Wait for the upload"
         data-upload-error-message="Upload it again" data-error-message="No editor, edit the HTML">
        <textarea name="${name}" aria-label="Text of ${name}"
                  ${invalid ? `aria-invalid="true" aria-describedby="${name}-errors"` : ''}>${value}</textarea>
        <div data-admin-editor-status role="alert" hidden></div>
    </div>`;

const fieldOf = name => document.getElementById(name);
const status = name => fieldOf(name).querySelector('[data-admin-editor-status]');
const textarea = name => fieldOf(name).querySelector('textarea');
const attached = name => [...fieldOf(name).querySelectorAll('input[name="attached_files[]"]')].map(input => input.value);
const created = [];

/** Starts the editors of a form, the module's own way, and keeps them to destroy afterwards. */
async function start(root) {
    const editors = await admin.initializeAdminEditors(root);
    created.push(...editors.filter(Boolean));

    return editors;
}

function submit(form) {
    const event = new SubmitEvent('submit', {bubbles: true, cancelable: true});
    form.dispatchEvent(event);

    return event;
}

/** The picture the editor puts in the text while it uploads it. */
function insertImage(editor) {
    let image;
    editor.model.change(writer => {
        image = writer.createElement('imageBlock', {src: 'blob:upload'});
        writer.insert(image, editor.model.document.getRoot(), 'end');
    });

    return image;
}

const uploaded = (editor, image, data) => editor.plugins.get('ImageUploadEditing').fire('uploadComplete', {data, imageElement: image});

beforeAll(async () => {
    document.body.innerHTML = `<form id="page">${field('page', {invalid: true})}</form>`;
    admin = await import('../../themes/default/src/admin/js/editor.js');
});

beforeEach(() => {
    creation.gate = null;
    creation.fail = false;
});

afterEach(async () => {
    vi.restoreAllMocks();
    while (created.length) {
        const editor = created.pop();
        if (editor.state !== 'destroyed') await editor.destroy();
    }
});

describe('the editor of the page', () => {
    let editor;

    beforeAll(async () => {
        [editor] = await admin.initializeAdminEditors(document);
    });

    it('takes the place of the field, named as it is, and says what is wrong with it', () => {
        const root = editor.editing.view.document.getRoot();

        expect(editor.getData()).toBe('<p>Text of page</p>');
        expect(root.getAttribute('aria-label')).toBe('Text of page');
        expect(root.getAttribute('aria-invalid')).toBe('true');
        expect(root.getAttribute('aria-describedby')).toBe('page-errors');
        expect(status('page').hidden).toBe(true);
    });

    it('is the same editor when the page asks for it again', async () => {
        const calls = creation.calls;

        expect(await admin.initializeAdminEditors(fieldOf('page'))).toEqual([editor]);
        expect(creation.calls).toBe(calls);
    });

    it('writes what is typed back into the field', () => {
        editor.setData('<p>Changed</p>');

        expect(textarea('page').value).toBe('<p>Changed</p>');
    });

    it('lets the form go while nothing is pending', () => {
        expect(submit(document.getElementById('page')).defaultPrevented).toBe(false);
    });

    it('holds the form back while a picture uploads, and lets it go after', () => {
        const pending = editor.plugins.get('PendingActions');
        const action = pending.add('Uploading');

        expect(submit(document.getElementById('page')).defaultPrevented).toBe(true);
        expect(status('page').textContent).toBe('Wait for the upload');
        expect(status('page').hidden).toBe(false);

        pending.remove(action);

        expect(status('page').hidden).toBe(true);
        expect(submit(document.getElementById('page')).defaultPrevented).toBe(false);
    });

    it('attaches a picture uploaded to the form by its file', () => {
        uploaded(editor, insertImage(editor), {id: 42, url: '/files/42.png'});

        expect(attached('page')).toEqual(['42']);
    });

    it('holds the form back after a picture the server gave no file for, until it is removed', () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        const image = insertImage(editor);
        uploaded(editor, image, {id: -1, url: '/files/x.png'});

        expect(status('page').textContent).toBe('Upload it again');
        expect(submit(document.getElementById('page')).defaultPrevented).toBe(true);

        editor.model.change(writer => writer.remove(image));

        expect(status('page').hidden).toBe(true);
        expect(submit(document.getElementById('page')).defaultPrevented).toBe(false);
    });

    it('goes back to the text the page came with when the form is reset, the files let go', async () => {
        uploaded(editor, insertImage(editor), {id: 7});
        editor.setData('<p>Changed</p>');

        document.getElementById('page').reset();
        await Promise.resolve();

        expect(editor.getData()).toBe('<p>Text of page</p>');
        expect(attached('page')).toEqual([]);
    });

    it('keeps the text when a reset was cancelled', async () => {
        editor.setData('<p>Kept</p>');
        const form = document.getElementById('page');
        form.addEventListener('reset', event => event.preventDefault(), {once: true});

        form.reset();
        await Promise.resolve();

        expect(editor.getData()).toBe('<p>Kept</p>');
    });
});

describe('an editor still loading', () => {
    it('holds its form back, and says so', async () => {
        let release;
        creation.gate = new Promise(resolve => { release = resolve; });
        document.body.insertAdjacentHTML('beforeend', `<form id="slow">${field('slow')}</form>`);

        const ready = start(document.getElementById('slow'));

        expect(submit(document.getElementById('slow')).defaultPrevented).toBe(true);
        expect(status('slow').textContent).toBe('Please wait');
        expect(status('slow').hidden).toBe(false);

        release();
        await ready;

        expect(status('slow').hidden).toBe(true);
        expect(submit(document.getElementById('slow')).defaultPrevented).toBe(false);
    });
});

describe('an editor that could not start', () => {
    it('leaves the field as it is, and says so', async () => {
        creation.fail = true;
        vi.spyOn(console, 'error').mockImplementation(() => {});
        document.body.insertAdjacentHTML('beforeend', `<form id="broken">${field('broken')}</form>`);

        expect(await start(document.getElementById('broken'))).toEqual([null]);
        expect(status('broken').textContent).toBe('No editor, edit the HTML');
        expect(status('broken').hidden).toBe(false);
        expect(submit(document.getElementById('broken')).defaultPrevented).toBe(false);
    });
});

describe('the repeated values of a collection', () => {
    let row;

    beforeEach(async () => {
        document.body.insertAdjacentHTML('beforeend', `<form id="values"><div id="row">${field('first')}${field('second', {upload: false})}</div></form>`);
        row = document.getElementById('row');
        await start(row);
    });

    afterEach(() => {
        document.getElementById('values').remove();
    });

    const editorOf = async name => (await admin.initializeAdminEditors(fieldOf(name)))[0];

    it('get a value written into every editor of a row', async () => {
        admin.setAdminEditorValue(row, '<p>Same</p>');

        expect((await editorOf('first')).getData()).toBe('<p>Same</p>');
        expect(textarea('second').value).toBe('<p>Same</p>');
    });

    it('name the editors of a row', async () => {
        admin.labelAdminEditors(row, 'Value 2');

        const editor = await editorOf('first');
        const root = editor.editing.view.document.getRoot();
        expect(root.getAttribute('aria-label')).toBe('Value 2');
        expect(root.hasAttribute('aria-invalid')).toBe(false);
        expect(textarea('first').getAttribute('aria-label')).toBe('Value 2');
    });

    it('give the caret to the first editor of a row, and say when there is none', async () => {
        const editor = await editorOf('first');
        const focus = vi.spyOn(editor.editing.view, 'focus');

        expect(admin.focusAdminEditor(row)).toBe(true);
        expect(focus).toHaveBeenCalled();
        expect(admin.focusAdminEditor(document.createElement('div'))).toBe(false);
    });

    it('remove the editors of a row, and their hold on the form', async () => {
        const first = await editorOf('first');
        const pending = first.plugins.get('PendingActions');

        expect(await admin.removeAdminEditors(row)).toBe(true);

        expect(first.state).toBe('destroyed');
        pending.add('Too late');
        expect(submit(document.getElementById('values')).defaultPrevented).toBe(false);
    });

    it('keep every editor of a row while one of them uploads', async () => {
        const first = await editorOf('first');
        const second = await editorOf('second');
        second.plugins.get('PendingActions').add('Uploading');

        expect(await admin.removeAdminEditors(row)).toBe(false);

        expect(first.state).toBe('ready');
        expect(second.state).toBe('ready');
        expect(status('second').textContent).toBe('Wait for the upload');
    });
});
