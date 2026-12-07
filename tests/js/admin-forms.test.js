import { beforeAll, describe, expect, it } from 'vitest';

// The small forms of the panel whose fields depend on one another. Each script sets up the forms
// on the page as it loads, so the page holds one of each.

const check = input => {
    input.click();
};

beforeAll(async () => {
    document.body.innerHTML = `
        <form id="mail" data-mail-settings>
            <label><input type="radio" name="transport" value="sendmail" data-mail-transport checked> Sendmail</label>
            <label><input type="radio" name="transport" value="smtp" data-mail-transport> SMTP</label>
            <fieldset data-mail-for="sendmail">Path</fieldset>
            <fieldset data-mail-for="smtp">Host</fieldset>
        </form>
        <form id="languages" data-language-settings>
            <table>
                <tr><th>Header</th></tr>
                <tr id="en"><td><input type="radio" name="default" value="en" data-language-default checked></td>
                    <td><input type="checkbox" name="enabled[]" value="en" data-language-enabled checked></td></tr>
                <tr id="ru"><td><input type="radio" name="default" value="ru" data-language-default></td>
                    <td><input type="checkbox" name="enabled[]" value="ru" data-language-enabled></td></tr>
            </table>
        </form>
        <form id="ad" data-ad-form>
            <input name="name" data-ad-name value=" | Main site | Second">
            <input name="color" data-ad-color value="ff0000">
            <input type="color" data-ad-color-picker hidden>
            <input type="checkbox" data-ad-style="bold">
            <input type="checkbox" data-ad-style="italic" checked>
            <span data-ad-preview data-empty="Title of the link"></span>
        </form>
        <div id="roles" data-permission-matrix>
            <span data-permission-total></span>
            <fieldset id="forum" data-permission-group>
                <input type="checkbox" data-permission-all> <span data-permission-count></span>
                <input type="checkbox" data-permission checked>
                <input type="checkbox" data-permission>
            </fieldset>
            <fieldset id="news" data-permission-group>
                <input type="checkbox" data-permission-all> <span data-permission-count></span>
                <input type="checkbox" data-permission>
            </fieldset>
        </div>`;
    await import('../../themes/default/src/admin/js/mail-settings.js');
    await import('../../themes/default/src/admin/js/language-settings.js');
    await import('../../themes/default/src/admin/js/ad-form-preview.js');
    await import('../../themes/default/src/admin/js/role-permissions.js');
});

describe('the settings of mail', () => {
    const card = transport => document.querySelector(`[data-mail-for="${transport}"]`);

    it('show the settings of the way of sending chosen alone', () => {
        expect(card('sendmail').hidden).toBe(false);
        expect(card('smtp').hidden).toBe(true);

        check(document.querySelector('input[value="smtp"]'));

        expect(card('sendmail').hidden).toBe(true);
        expect(card('smtp').hidden).toBe(false);
    });
});

describe('the languages of the site', () => {
    const enabled = code => document.querySelector(`#${code} [data-language-enabled]`);

    it('keep the language by default on, its box out of reach, and free the one before', () => {
        check(document.querySelector('#ru [data-language-default]'));

        expect(enabled('ru').checked).toBe(true);
        expect(enabled('ru').disabled).toBe(true);
        expect(enabled('en').disabled).toBe(false);
        expect(enabled('en').checked).toBe(true);
    });
});

describe('the preview of an advertising link', () => {
    const preview = () => document.querySelector('[data-ad-preview]');
    const field = name => document.querySelector(`[data-ad-${name}]`);

    function type(input, value) {
        input.value = value;
        input.dispatchEvent(new Event('input'));
    }

    it('shows the first of the titles, in the colour and the styles chosen', () => {
        expect(preview().textContent).toBe('Main site');
        expect(preview().style.color).toBe('#ff0000');
        expect(preview().classList.contains('fst-italic')).toBe(true);
        expect(preview().classList.contains('fw-bold')).toBe(false);
        expect(field('color-picker').hidden).toBe(false);
        expect(field('color-picker').value).toBe('#ff0000');
    });

    it('follows the fields as they are typed in', () => {
        type(field('name'), 'Shop');
        type(field('color'), '#00AA00');
        check(document.querySelector('[data-ad-style="bold"]'));

        expect(preview().textContent).toBe('Shop');
        expect(preview().style.color.toLowerCase()).toBe('#00aa00');
        expect(field('color-picker').value).toBe('#00aa00');
        expect(preview().classList.contains('fw-bold')).toBe(true);
    });

    it('takes a colour from the picker into the field', () => {
        type(field('color-picker'), '#123abc');

        expect(field('color').value).toBe('123ABC');
        expect(preview().style.color.toLowerCase()).toBe('#123abc');
    });

    it('shows a placeholder without a title, and no colour for one that is not', () => {
        type(field('name'), ' | ');
        type(field('color'), 'red');

        expect(preview().textContent).toBe('Title of the link');
        expect(preview().style.color).toBe('');
    });
});

describe('the permissions of a role', () => {
    const group = id => document.getElementById(id);
    const all = id => group(id).querySelector('[data-permission-all]');
    const count = id => group(id).querySelector('[data-permission-count]').textContent;
    const total = () => document.querySelector('[data-permission-total]').textContent;

    it('count what is granted, in each group and in all', () => {
        expect([count('forum'), count('news'), total()]).toEqual(['1', '0', '1']);
        expect(all('forum').indeterminate).toBe(true);
        expect(all('forum').checked).toBe(false);
        expect(all('news').indeterminate).toBe(false);
    });

    it('grant or take back a whole group at once', () => {
        check(all('forum'));
        expect([...group('forum').querySelectorAll('[data-permission]')].every(box => box.checked)).toBe(true);
        expect([count('forum'), total()]).toEqual(['2', '2']);
        expect(all('forum').indeterminate).toBe(false);

        check(all('forum'));
        expect([count('forum'), total()]).toEqual(['0', '0']);
    });

    it('mark a group whole once each of its permissions is', () => {
        check(group('news').querySelector('[data-permission]'));

        expect(all('news').checked).toBe(true);
        expect(total()).toBe('1');
    });
});
