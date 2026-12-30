import { afterEach, describe, expect, it } from 'vitest';
import { Bold, ClassicEditor, Code, CodeBlock, Essentials, Paragraph, _getModelData, _setModelData } from 'ckeditor5';
import { SmileyCodes, SmileyEditing } from '../../themes/default/src/js/editor/smiley-editing.ts';

// The sets as /smilies/picker gives them: a code, its picture, and its Cyrillic spellings.
const SETS = [
    {id: 'simply', title: 'Simple', smilies: [
        {code: ':)', url: '/s/smile.gif', aliases: []},
        {code: ':))', url: '/s/laugh.gif', aliases: []},
    ]},
    {id: 'user/animals', title: 'Animals', smilies: [
        {code: ':cat:', url: '/s/cat.gif', aliases: [':кот:']},
    ]},
];

let editor;

/** A real editor on the page, with the smilies known unless the test says otherwise. */
async function createEditor({data = '', sets = SETS, plugins = []} = {}) {
    document.body.innerHTML = '<textarea></textarea>';
    editor = await ClassicEditor.create(document.querySelector('textarea'), {
        licenseKey: 'GPL',
        plugins: [Essentials, Paragraph, Bold, CodeBlock, SmileyEditing, ...plugins],
    });
    if (sets) editor.plugins.get(SmileyEditing).setSets(sets);
    if (data) editor.setData(data);

    return editor;
}

/** The model of the text without the selection, a smiley as <smiley code src>. */
const model = () => _getModelData(editor.model, {withoutSelection: true});

/** Types the way a person does: one batch of typing, as the editor makes it for a key. */
const type = text => editor.execute('insertText', {text});

afterEach(async () => {
    await editor?.destroy();
    editor = null;
});

describe('the codes', () => {
    const codes = new SmileyCodes(SETS);

    it('find the longest code at a place first, as strtr() of the server does', () => {
        expect(codes.find('a :)) b')).toEqual([{start: 2, code: ':))', src: '/s/laugh.gif'}]);
    });

    it('never overlap and keep their order', () => {
        expect(codes.find(':):cat::)').map(match => [match.start, match.code])).toEqual([[0, ':)'], [2, ':cat:'], [7, ':)']]);
    });

    it('know a Cyrillic spelling by the picture of its smiley', () => {
        expect(codes.find('мой :кот:')).toEqual([{start: 4, code: ':кот:', src: '/s/cat.gif'}]);
    });

    it('find nothing without smilies', () => {
        expect(new SmileyCodes([]).find('a :) b')).toEqual([]);
    });
});

describe('the text of the form', () => {
    it('shows the codes as pictures and gives them back as the same codes', async () => {
        await createEditor({data: '<p>Hi :) and :cat:</p>'});

        expect(model()).toBe('<paragraph>Hi <smiley smileyCode=":)" src="/s/smile.gif"></smiley> and <smiley smileyCode=":cat:" src="/s/cat.gif"></smiley></paragraph>');
        expect(editor.getData()).toBe('<p>Hi :) and :cat:</p>');
    });

    it('draws a smiley as its picture, the code as its text alternative', async () => {
        await createEditor({data: '<p>:cat:</p>'});

        const picture = editor.ui.view.editable.element.querySelector('.site-smiley img');
        expect(picture.getAttribute('src')).toBe('/s/cat.gif');
        expect(picture.getAttribute('alt')).toBe(':cat:');
    });

    it('fits a smiley drawn for the dense screens into the line', async () => {
        await createEditor({data: '<p>:joy: :cat:</p>', sets: [...SETS, {id: '9', title: 'New', smilies: [{code: ':joy:', url: '/s/joy.webp', still: '/s/joy-still.webp'}]}]});

        const pictures = [...editor.ui.view.editable.element.querySelectorAll('.site-smiley img')];
        expect(pictures.map(picture => picture.classList.contains('site-smiley__picture--emoji'))).toEqual([true, false]);
    });

    it('keeps the codes of a block of code as characters', async () => {
        await createEditor({data: '<pre><code class="language-plaintext">:) :cat:</code></pre>'});

        expect(model()).toBe('<codeBlock language="plaintext">:) :cat:</codeBlock>');
        expect(editor.getData()).toBe('<pre><code class="language-plaintext">:) :cat:</code></pre>');
    });

    it('is not taken for inline code, and leaves the codes of inline code as characters', async () => {
        await createEditor({data: '<p>Hi :) and <code>:cat:</code></p>', plugins: [Code]});

        expect(model()).toBe('<paragraph>Hi <smiley smileyCode=":)" src="/s/smile.gif"></smiley> and <$text code="true">:cat:</$text></paragraph>');
        expect(editor.getData()).toBe('<p>Hi :) and <code>:cat:</code></p>');
    });

    it('keeps them as characters in a block of code when the smilies come after the text', async () => {
        await createEditor({data: '<pre><code class="language-plaintext">:)</code></pre><p>:)</p>', sets: null});

        editor.plugins.get(SmileyEditing).setSets(SETS);

        expect(model()).toBe('<codeBlock language="plaintext">:)</codeBlock><paragraph><smiley smileyCode=":)" src="/s/smile.gif"></smiley></paragraph>');
    });

    it('turns the codes into pictures once the smilies come, as a step the undo does not take back', async () => {
        await createEditor({data: '<p>Hi :)</p>', sets: null});
        expect(model()).toBe('<paragraph>Hi :)</paragraph>');

        editor.plugins.get(SmileyEditing).setSets(SETS);

        expect(model()).toBe('<paragraph>Hi <smiley smileyCode=":)" src="/s/smile.gif"></smiley></paragraph>');
        expect(editor.commands.get('undo').isEnabled).toBe(false);
    });

    it('gives the smiley the formatting of the code it replaced', async () => {
        await createEditor({data: '<p><strong>:)</strong></p>'});

        expect(model()).toBe('<paragraph><smiley bold="true" smileyCode=":)" src="/s/smile.gif"></smiley></paragraph>');
        expect(editor.getData()).toBe('<p><strong>:)</strong></p>');
    });

    it('gives it the formatting as well when the smilies come after the text', async () => {
        await createEditor({data: '<p><strong>:)</strong></p>', sets: null});

        editor.plugins.get(SmileyEditing).setSets(SETS);

        expect(model()).toBe('<paragraph><smiley bold="true" smileyCode=":)" src="/s/smile.gif"></smiley></paragraph>');
    });
});

describe('typing', () => {
    it('turns a code into a picture once the word ends with a space', async () => {
        await createEditor();

        type('Hi :)');
        expect(model()).toBe('<paragraph>Hi :)</paragraph>');

        type(' ');
        expect(model()).toBe('<paragraph>Hi <smiley smileyCode=":)" src="/s/smile.gif"></smiley> </paragraph>');
    });

    it('brings the code back as text on the undo right after', async () => {
        await createEditor();
        type(':) ');

        editor.execute('undo');

        expect(model()).toBe('<paragraph>:) </paragraph>');
    });

    it('turns the word in front of the caret into pictures when the line ends', async () => {
        await createEditor();
        type('Bye :cat:');

        editor.execute('enter');

        expect(model()).toBe('<paragraph>Bye <smiley smileyCode=":cat:" src="/s/cat.gif"></smiley></paragraph><paragraph></paragraph>');
    });

    it('leaves a code typed into a block of code as it is', async () => {
        await createEditor();
        _setModelData(editor.model, '<codeBlock language="plaintext">[]</codeBlock>');

        type(':) ');

        expect(model()).toBe('<codeBlock language="plaintext">:) </codeBlock>');
    });

    it('leaves alone the codes typed before the smilies came', async () => {
        await createEditor({sets: null});
        type(':) ');

        type(':cat: ');

        expect(model()).toBe('<paragraph>:) :cat: </paragraph>');
    });
});

describe('the command that puts a smiley', () => {
    it('keeps it apart from a word before it, and puts a space after it', async () => {
        await createEditor();
        _setModelData(editor.model, '<paragraph>word[]</paragraph>');

        editor.execute('insertSmiley', {code: ':cat:', src: '/s/cat.gif'});

        expect(model()).toBe('<paragraph>word <smiley smileyCode=":cat:" src="/s/cat.gif"></smiley> </paragraph>');
        expect(editor.getData()).toBe('<p>word :cat:&nbsp;</p>');
    });

    it('adds no space after a space', async () => {
        await createEditor();
        _setModelData(editor.model, '<paragraph>word []</paragraph>');

        editor.execute('insertSmiley', {code: ':)', src: '/s/smile.gif'});

        expect(model()).toBe('<paragraph>word <smiley smileyCode=":)" src="/s/smile.gif"></smiley> </paragraph>');
    });

    it('takes the formatting at the caret', async () => {
        await createEditor();
        _setModelData(editor.model, '<paragraph><$text bold="true">a []</$text></paragraph>');

        editor.execute('insertSmiley', {code: ':)', src: '/s/smile.gif'});

        expect(model()).toBe('<paragraph><$text bold="true">a </$text><smiley bold="true" smileyCode=":)" src="/s/smile.gif"></smiley><$text bold="true"> </$text></paragraph>');
    });

    it('is off inside a block of code', async () => {
        await createEditor();
        _setModelData(editor.model, '<codeBlock language="plaintext">[]</codeBlock>');

        expect(editor.commands.get('insertSmiley').isEnabled).toBe(false);
    });
});
