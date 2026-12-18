import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { createEditor } from '../../themes/default/src/admin/js/editor/create.ts';

let editor;

/** The data attributes of admin/components/ui/editor.twig, as the field gives them. */
async function create({language = 'en', uploadUrl = ''} = {}) {
    editor = await createEditor(document.querySelector('textarea'), {language, uploadUrl});

    return editor;
}

const toolbar = () => editor.config.get('toolbar').items;
const has = name => editor.plugins.has(name);

beforeEach(() => {
    document.head.innerHTML = '<meta name="csrf-token" content="token">';
    document.body.innerHTML = '<header class="admin-topbar"></header><textarea>Hi</textarea>';
});

afterEach(async () => {
    await editor?.destroy();
    editor = null;
});

describe('the editor of the panel', () => {
    it('takes the text of the field', async () => {
        await create();

        expect(editor.getData()).toBe('<p>Hi</p>');
    });

    it('has the toolbar of the panel, the formatting of tables, fonts and pictures with it', async () => {
        await create();

        expect(toolbar()).toEqual([
            'heading', '|', 'bold', 'italic', 'link', 'fontColor', 'bulletedList', 'numberedList',
            'removeFormat', '|', 'codeBlock', 'insertImage', 'blockQuote', 'insertTable', 'mediaEmbed', 'undo', 'redo',
        ]);
        for (const plugin of ['Underline', 'Strikethrough', 'TableProperties', 'TableCellProperties', 'FontFamily', 'FontSize', 'ImageResize']) {
            expect(has(plugin)).toBe(true);
        }
    });

    it('uploads no pictures without an address', async () => {
        await create();

        expect(has('ImageUploadEditing')).toBe(false);
        expect(editor.config.get('simpleUpload')).toBeUndefined();
    });

    it('uploads pictures where the field gives an address, with the CSRF token', async () => {
        await create({uploadUrl: '/admin/upload'});

        expect(has('ImageUploadEditing')).toBe(true);
        expect(editor.config.get('simpleUpload')).toEqual({
            uploadUrl: '/admin/upload',
            headers: {'X-CSRF-Token': 'token', 'X-Requested-With': 'XMLHttpRequest'},
        });
    });

    it('offers the blocks of alerts of Bootstrap among the headings', async () => {
        await create();

        const alerts = editor.config.get('heading').options.filter(option => option.model.startsWith('alert'));
        expect(alerts.map(option => option.model)).toEqual(['alertSuccess', 'alertInfo', 'alertDanger', 'alertWarning']);
        expect(alerts[2].view).toEqual({name: 'div', classes: ['alert', 'alert-danger']});

        editor.setData('<div class="alert alert-info">Note</div>');
        expect(editor.getData()).toBe('<div class="alert alert-info">Note</div>');
    });

    it('marks the languages of a block of code for Prism', async () => {
        await create();

        expect(editor.config.get('codeBlock').languages.map(language => language.class))
            .toContain('language-php line-numbers');
    });

    it('speaks the language of the page, or the nearest it knows', async () => {
        await create({language: 'pt_BR'});
        expect(editor.config.get('language')).toEqual({ui: 'pt-br', content: 'pt-br'});
        await editor.destroy();

        await create({language: 'ru_UA'});
        expect(editor.config.get('language')).toEqual({ui: 'ru', content: 'ru-ua'});
        await editor.destroy();

        await create({language: 'xx'});
        expect(editor.config.get('language')).toEqual({ui: 'en', content: 'xx'});
    });

    it('speaks the script of Chinese the page is written in', async () => {
        await create({language: 'zh-Hans'});
        expect(editor.config.get('language')).toEqual({ui: 'zh-cn', content: 'zh-hans'});
        await editor.destroy();

        await create({language: 'zh-Hant'});
        expect(editor.config.get('language')).toEqual({ui: 'zh', content: 'zh-hant'});
    });
});
