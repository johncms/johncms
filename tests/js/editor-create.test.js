import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { createEditor } from '../../themes/default/src/js/editor/create.ts';
import { fakeServer, json } from './support/server.js';

let editor;

/** The data attributes of components/editor.twig, as the field gives them. */
const dataset = (more = {}) => ({language: 'en', toolbar: 'full', uploadUrl: '', ...more});

const SMILIES = {
    smiliesUrl: '/smilies/picker?v=1',
    smiliesLabel: 'Smilies',
    smiliesLoadingMessage: 'Loading…',
    smiliesErrorMessage: 'Could not load the smilies.',
    smiliesEmptyMessage: 'No smilies yet.',
};

async function create(more) {
    editor = await createEditor(document.querySelector('textarea'), dataset(more));

    return editor;
}

const toolbar = () => editor.config.get('toolbar').items;
const has = name => editor.plugins.has(name);

beforeEach(() => {
    document.head.innerHTML = '<meta name="csrf-token" content="token">';
    document.body.innerHTML = '<textarea>Hi</textarea>';
    fakeServer(() => json({sets: []}));
});

afterEach(async () => {
    await editor?.destroy();
    editor = null;
});

describe('the editor of a field', () => {
    it('takes the text of the field', async () => {
        await create();

        expect(editor.getData()).toBe('<p>Hi</p>');
    });

    it('has the full toolbar, without the pictures, the smilies and the mentions it was not given', async () => {
        await create();

        expect(toolbar()).toEqual([
            'heading', '|', 'bold', 'italic', 'link', 'fontColor', 'bulletedList', 'numberedList',
            'removeFormat', '|', 'codeBlock', 'blockQuote', 'insertTable', 'mediaEmbed', 'undo', 'redo',
        ]);
        expect(has('ImageUploadEditing')).toBe(false);
        expect(has('Mention')).toBe(false);
        expect(has('SiteSmilies')).toBe(false);
    });

    it('has the compact toolbar, kept on one line, when the field asks for it', async () => {
        await create({toolbar: 'compact'});

        expect(toolbar()).toEqual(['bold', 'italic', 'link', 'bulletedList', 'numberedList', 'blockQuote', 'codeBlock']);
        expect(editor.config.get('toolbar').shouldNotGroupWhenFull).toBe(true);
    });

    it('uploads pictures where the field gives an address, with the CSRF token', async () => {
        await create({uploadUrl: '/upload/image'});

        expect(toolbar()).toContain('insertImage');
        expect(has('ImageUploadEditing')).toBe(true);
        expect(editor.config.get('simpleUpload')).toEqual({
            uploadUrl: '/upload/image',
            headers: {'X-CSRF-Token': 'token', 'X-Requested-With': 'XMLHttpRequest'},
        });
    });

    it('suggests members after "@" where the field gives an address', async () => {
        await create({mentionsUrl: '/profile/mentions'});

        expect(has('Mention')).toBe(true);
        expect(editor.config.get('mention').feeds.map(feed => feed.marker)).toEqual(['@']);
    });

    it('has the smilies, in the toolbar and after ":", where the field gives their address', async () => {
        await create({toolbar: 'compact', mentionsUrl: '/profile/mentions', ...SMILIES});

        expect(toolbar()).toEqual(['bold', 'italic', 'smilies', 'link', 'bulletedList', 'numberedList', 'blockQuote', 'codeBlock']);
        expect(has('SiteSmilies')).toBe(true);
        expect(editor.config.get('mention').feeds.map(feed => feed.marker)).toEqual(['@', ':']);
        expect(editor.config.get('siteSmilies')).toMatchObject({url: '/smilies/picker?v=1', label: 'Smilies'});
    });
});

describe('the language', () => {
    it('is that of the site, for the interface and the text', async () => {
        await create({language: 'ru'});

        expect(editor.locale.uiLanguage).toBe('ru');
        expect(editor.locale.contentLanguage).toBe('ru');
    });

    it('takes the translation of the region where CKEditor has one', async () => {
        await create({language: 'pt_BR'});

        expect(editor.locale.uiLanguage).toBe('pt-br');
        expect(editor.locale.contentLanguage).toBe('pt-br');
    });

    it('takes the translation CKEditor names otherwise for the script of Chinese', async () => {
        await create({language: 'zh-Hans'});
        expect(editor.locale.uiLanguage).toBe('zh-cn');
        expect(editor.locale.contentLanguage).toBe('zh-hans');
        await editor.destroy();

        document.body.innerHTML = '<textarea></textarea>';
        await create({language: 'zh-Hant'});
        expect(editor.locale.uiLanguage).toBe('zh');
        expect(editor.locale.contentLanguage).toBe('zh-hant');
    });

    it('falls back to the translation of the language, then to English', async () => {
        await create({language: 'uk_UA'});
        expect(editor.locale.uiLanguage).toBe('uk');
        expect(editor.locale.contentLanguage).toBe('uk-ua');
        await editor.destroy();

        document.body.innerHTML = '<textarea></textarea>';
        await create({language: 'xx'});
        expect(editor.locale.uiLanguage).toBe('en');
    });
});
