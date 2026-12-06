import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ClassicEditor, Essentials, Mention, Paragraph, _getModelData, _setModelData } from 'ckeditor5';
import { PlainSmileySuggestions, Smilies, smileyFeed, smiliesConfig } from '../../themes/default/src/js/editor/smilies.ts';
import { fakeServer, json, settle } from './support/server.js';

const SETS = [
    {id: 'simply', title: 'Simple', smilies: [
        {code: ':)', url: '/s/smile.gif', aliases: []},
        {code: ':cool:', url: '/s/cool.gif', aliases: [':круто:']},
    ]},
    {id: 'user/animals', title: 'Animals', smilies: [
        {code: ':cat:', url: '/s/cat.gif', aliases: [':кот:']},
        {code: ':cow:', url: '/s/cow.gif', aliases: []},
        {code: ':)', url: '/s/smile.gif', aliases: []},
    ]},
    {id: 'user/food', title: 'Food', smilies: [
        {code: ':cake:', url: '/s/cake.gif', aliases: []},
        {code: ':ducat:', url: '/s/ducat.gif', aliases: []},
    ]},
];

let server;
let editor;
// The list is asked for once per address and page: each test takes an address of its own.
let version = 0;
let url;

/** The data attributes of components/editor.twig. */
const dataset = () => ({
    smiliesUrl: url,
    smiliesLabel: 'Smilies',
    smiliesLoadingMessage: 'Loading…',
    smiliesErrorMessage: 'Could not load the smilies.',
    smiliesEmptyMessage: 'No smilies yet.',
});

async function createEditor({data = ''} = {}) {
    document.body.innerHTML = '<textarea></textarea>';
    editor = await ClassicEditor.create(document.querySelector('textarea'), {
        licenseKey: 'GPL',
        plugins: [Essentials, Paragraph, Mention, Smilies, PlainSmileySuggestions],
        toolbar: ['smilies'],
        mention: {feeds: [smileyFeed(url)]},
        siteSmilies: smiliesConfig(dataset()),
    });
    if (data) editor.setData(data);
    await settle();

    return editor;
}

const model = () => _getModelData(editor.model, {withoutSelection: true});
const dropdown = () => editor.ui.view.toolbar.items.first;
const panel = () => dropdown().panelView.element.querySelector('.site-smilies');
const tabs = () => [...panel().querySelectorAll('.site-smilies__tab')];
const selectedTab = () => tabs().find(tab => tab.getAttribute('aria-selected') === 'true')?.textContent;
const pictures = () => [...panel().querySelectorAll('.site-smilies__item')].map(item => item.getAttribute('aria-label'));
const smileyRequests = () => server.requests.filter(request => request.url.endsWith(url));

async function open() {
    dropdown().isOpen = true;
    await settle();
}

function press(element, key) {
    element.dispatchEvent(new KeyboardEvent('keydown', {key, bubbles: true, cancelable: true}));
}

beforeEach(() => {
    url = `/smilies/picker?v=${++version}`;
    localStorage.clear();
    server = fakeServer(() => json({sets: SETS}));
});

afterEach(async () => {
    await editor?.destroy();
    editor = null;
});

describe('the list of the smilies', () => {
    it('is asked for once for every editor of the page, as JSON', async () => {
        await createEditor();
        const first = editor;
        await createEditor();
        await first.destroy();

        expect(smileyRequests()).toHaveLength(1);
        expect(smileyRequests()[0].headers.get('Accept')).toBe('application/json');
        expect(smileyRequests()[0].headers.get('X-Requested-With')).toBe('XMLHttpRequest');
    });

    it('turns the codes of the text into pictures as soon as it comes', async () => {
        await createEditor({data: '<p>Hi :cat:</p>'});

        expect(model()).toBe('<paragraph>Hi <smiley smileyCode=":cat:" src="/s/cat.gif"></smiley></paragraph>');
    });

    it('is asked for again after it failed', async () => {
        server.handler = () => json({}, {status: 500});
        vi.spyOn(console, 'error').mockImplementation(() => {});
        await createEditor();
        await open();
        expect(panel().textContent).toBe('Could not load the smilies.');

        server.handler = () => json({sets: SETS});
        dropdown().isOpen = false;
        await open();

        expect(tabs()).toHaveLength(3);
    });
});

describe('the panel', () => {
    it('shows the sets as tabs and the first one open', async () => {
        await createEditor();
        await open();

        expect(tabs().map(tab => tab.textContent)).toEqual(['Simple', 'Animals', 'Food']);
        expect(selectedTab()).toBe('Simple');
        expect(pictures()).toEqual([':)', ':cool:']);
        expect(panel().querySelector('.site-smilies__item img').getAttribute('src')).toBe('/s/smile.gif');
    });

    it('says so when there are no smilies', async () => {
        server.handler = () => json({sets: []});
        await createEditor();
        await open();

        expect(panel().textContent).toBe('No smilies yet.');
    });

    it('puts the smiley clicked at the caret', async () => {
        await createEditor();
        _setModelData(editor.model, '<paragraph>Hi []</paragraph>');
        await open();

        tabs()[1].click();
        panel().querySelector('[aria-label=":cat:"]').click();

        expect(editor.getData()).toBe('<p>Hi :cat:&nbsp;</p>');
    });

    it('opens the set opened last, in another editor as well', async () => {
        await createEditor();
        await open();
        tabs()[2].click();
        expect(pictures()).toEqual([':cake:', ':ducat:']);

        await editor.destroy();
        await createEditor();
        await open();

        expect(selectedTab()).toBe('Food');
    });

    it('walks the tabs with the arrows, Home and End, round from the last to the first', async () => {
        await createEditor();
        await open();
        const list = panel().querySelector('[role="tablist"]');

        press(list, 'ArrowRight');
        expect(selectedTab()).toBe('Animals');
        press(list, 'End');
        expect(selectedTab()).toBe('Food');
        press(list, 'ArrowRight');
        expect(selectedTab()).toBe('Simple');
        press(list, 'ArrowLeft');
        expect(selectedTab()).toBe('Food');
        press(list, 'Home');
        expect(selectedTab()).toBe('Simple');
    });

    it('closes when the author writes on, not on a modifier key', async () => {
        await createEditor();
        await open();
        const editable = editor.ui.view.editable.element;

        press(editable, 'Shift');
        expect(dropdown().isOpen).toBe(true);

        press(editable, 'a');
        expect(dropdown().isOpen).toBe(false);
    });

    it('is off while the editor is read-only', async () => {
        await createEditor();

        editor.enableReadOnlyMode('sending');
        expect(dropdown().isEnabled).toBe(false);

        editor.disableReadOnlyMode('sending');
        expect(dropdown().isEnabled).toBe(true);
    });
});

describe('the suggestions after ":"', () => {
    const suggest = query => smileyFeed(url).feed(query);

    it('offer the exact code first, then those that start with the query, then those that contain it', async () => {
        await createEditor();

        expect((await suggest('co')).map(item => item.id)).toEqual([':cool:', ':cow:']);
        expect((await suggest('cow')).map(item => item.id)).toEqual([':cow:']);
        expect((await suggest('ca')).map(item => item.id)).toEqual([':cat:', ':cake:', ':ducat:']);
        expect((await suggest('cat')).map(item => item.id)).toEqual([':cat:', ':ducat:']);
    });

    it('find a smiley by its Cyrillic spelling and offer its code', async () => {
        await createEditor();

        expect(await suggest('кот')).toEqual([{id: ':cat:', text: ':cat:', url: '/s/cat.gif'}]);
    });

    it('offer a smiley of several sets once', async () => {
        await createEditor();

        expect((await suggest(')')).map(item => item.id)).toEqual([':)']);
    });

    it('stop at a space', async () => {
        await createEditor();

        expect(suggest('c a')).toEqual([]);
    });

    it('are none when the list could not be had', async () => {
        server.handler = () => json({}, {status: 500});

        expect(await suggest('cat')).toEqual([]);
    });

    it('draw the picture and the code as text', async () => {
        const row = smileyFeed(url).itemRenderer({id: ':x:', text: '<b>:x:</b>', url: '/s/x.gif'});

        expect(row.querySelector('img').getAttribute('src')).toBe('/s/x.gif');
        expect(row.querySelector('.site-smiley-suggestion__code').textContent).toBe('<b>:x:</b>');
        expect(row.querySelector('b')).toBeNull();
    });

    it('put the smiley picked in place of what was typed, not a mention', async () => {
        await createEditor();
        _setModelData(editor.model, '<paragraph>Hi :ca[]</paragraph>');
        const paragraph = editor.model.document.getRoot().getChild(0);
        const range = editor.model.createRange(editor.model.createPositionAt(paragraph, 3), editor.model.createPositionAt(paragraph, 6));

        editor.execute('mention', {marker: ':', mention: {id: ':cat:', text: ':cat:', url: '/s/cat.gif'}, text: ':cat:', range});

        expect(model()).toBe('<paragraph>Hi <smiley smileyCode=":cat:" src="/s/cat.gif"></smiley> </paragraph>');
    });
});
