import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { ClassicEditor, Essentials, Mention, Paragraph, _setModelData } from 'ckeditor5';
import { PlainMentions, mentionFeed } from '../../themes/default/src/js/editor/mentions.ts';
import { fakeServer, html, json } from './support/server.js';

// The members as /users/mentions gives them.
const USERS = [
    {login: 'maria', name: 'Maria', avatar: '/avatars/maria.png'},
    {login: 'mark', name: 'Mark', avatar: null},
];

let server;
let version = 0;
let url;

beforeEach(() => {
    // The answers are kept per feed: each test makes its own.
    url = `/users/mentions/${++version}`;
    server = fakeServer(() => json({users: USERS}));
});

describe('the suggestions after "@"', () => {
    it('start after two letters', () => {
        expect(mentionFeed(url)).toMatchObject({marker: '@', minimumCharacters: 2});
    });

    it('ask for the members whose login starts with the query, as JSON', async () => {
        const items = await mentionFeed(url).feed('Ma R');

        expect(server.requests[0].url).toBe(`https://site.test${url}?q=ma%20r`);
        expect(server.requests[0].headers.get('Accept')).toBe('application/json');
        expect(server.requests[0].headers.get('X-Requested-With')).toBe('XMLHttpRequest');
        expect(items).toEqual([
            {id: '@maria', text: '@maria', name: 'Maria', avatar: '/avatars/maria.png'},
            {id: '@mark', text: '@mark', name: 'Mark', avatar: null},
        ]);
    });

    it('ask once for a query, whatever its case', async () => {
        const {feed} = mentionFeed(url);

        await feed('ma');
        await feed('MA');

        expect(server.requests).toHaveLength(1);
    });

    it('are none when the server refuses, and asked for again next time', async () => {
        const {feed} = mentionFeed(url);
        server.handler = () => {
            throw new TypeError('Failed to fetch');
        };
        expect(await feed('ma')).toEqual([]);

        server.handler = () => json({users: USERS});

        expect(await feed('ma')).toHaveLength(2);
        expect(server.requests).toHaveLength(2);
    });

    it('are none when the server refuses the query, and the refusal is kept', async () => {
        const {feed} = mentionFeed(url);
        server.handler = () => html('<h1>Forbidden</h1>', {status: 403});

        expect(await feed('ma')).toEqual([]);
        expect(await feed('ma')).toEqual([]);
        expect(server.requests).toHaveLength(1);
    });

    it('show the avatar, the name and the login as text', () => {
        const row = mentionFeed(url).itemRenderer({id: '@maria', text: '@maria', name: '<b>Maria</b>', avatar: '/avatars/maria.png'});

        expect(row.querySelector('img').getAttribute('src')).toBe('/avatars/maria.png');
        expect(row.querySelector('.site-mention-item__name').textContent).toBe('<b>Maria</b>');
        expect(row.querySelector('.site-mention-item__login').textContent).toBe('@maria');
        expect(row.querySelector('b')).toBeNull();
    });

    it('show the first letter of the name in place of a missing avatar, or of the login without a name', () => {
        const {itemRenderer} = mentionFeed(url);

        expect(itemRenderer({id: '@mark', text: '@mark', name: 'mark', avatar: null}).querySelector('.site-mention-item__avatar').textContent).toBe('M');
        expect(itemRenderer({id: '@zed', text: '@zed', name: '', avatar: null}).querySelector('.site-mention-item__avatar').textContent).toBe('Z');
    });
});

describe('a mention picked', () => {
    let editor;

    afterEach(async () => {
        await editor?.destroy();
        editor = null;
    });

    it('is kept as the plain login, not as the markup of the Mention plugin', async () => {
        document.body.innerHTML = '<textarea></textarea>';
        editor = await ClassicEditor.create(document.querySelector('textarea'), {
            licenseKey: 'GPL',
            plugins: [Essentials, Paragraph, Mention, PlainMentions],
            mention: {feeds: [mentionFeed(url)]},
        });
        _setModelData(editor.model, '<paragraph>Hi @ma[]</paragraph>');
        const paragraph = editor.model.document.getRoot().getChild(0);
        const range = editor.model.createRange(editor.model.createPositionAt(paragraph, 3), editor.model.createPositionAt(paragraph, 6));

        editor.execute('mention', {marker: '@', mention: {id: '@maria', text: '@maria'}, range});

        expect(editor.getData()).toBe('<p>Hi @maria&nbsp;</p>');
    });
});
