/**
 * Mentions in the editor: after "@" and two letters the editor suggests members by their login.
 * The text keeps a plain "@login": the server finds the mentions in it and links them when it
 * shows the text, so nothing the editor adds is stored.
 */

import type { DowncastAttributeEvent, Editor, MentionFeed, MentionFeedItem } from 'ckeditor5';

/** A member as /profile/mentions lists them. */
interface Member {
  login: string;
  name: string;
  avatar: string | null;
}

/** A suggestion: the "@login" the text takes, and what the row shows. */
interface MemberSuggestion {
  id: string;
  text: string;
  name: string;
  avatar: string | null;
}

const MIN_LENGTH = 2;

/** The members whose login starts with the query; one request per query while the page is open. */
function feed(url: string): (query: string) => Promise<MemberSuggestion[]> {
  const cache = new Map<string, Promise<MemberSuggestion[]>>();

  return query => {
    const key = query.toLowerCase();
    let request = cache.get(key);
    if (!request) {
      request = fetch(`${url}?q=${encodeURIComponent(key)}`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
      })
        .then(response => (response.ok ? response.json() : { users: [] }))
        .then((data: { users?: Member[] }) => (data.users ?? []).map(user => ({
          id: `@${user.login}`,
          text: `@${user.login}`,
          name: user.name,
          avatar: user.avatar,
        })))
        .catch(() => {
          cache.delete(key);
          return [];
        });
      cache.set(key, request);
    }

    return request;
  };
}

/** One suggestion: the avatar, the name and the login. Text only, never HTML of the server. */
function renderItem(feedItem: MentionFeedItem): HTMLElement {
  // The feed above gives members alone.
  const item = feedItem as MemberSuggestion;
  const row = document.createElement('span');
  row.className = 'site-mention-item';

  let avatar: HTMLElement;
  if (item.avatar) {
    const picture = document.createElement('img');
    picture.src = item.avatar;
    picture.alt = '';
    picture.width = 24;
    picture.height = 24;
    avatar = picture;
  } else {
    // No picture: the first letter of the name, or of the login.
    avatar = document.createElement('span');
    avatar.textContent = (item.name || item.text.slice(1)).slice(0, 1).toUpperCase();
  }
  avatar.className = 'site-mention-item__avatar';

  const name = document.createElement('span');
  name.className = 'site-mention-item__name';
  name.textContent = item.name;

  const login = document.createElement('span');
  login.className = 'site-mention-item__login';
  login.textContent = item.text;

  row.append(avatar, name, login);

  return row;
}

/** The feed of the Mention plugin that suggests the members after "@". */
export function mentionFeed(url: string): MentionFeed {
  return {
    marker: '@',
    feed: feed(url),
    minimumCharacters: MIN_LENGTH,
    itemRenderer: renderItem,
  };
}

/**
 * The mention a member picked is saved as the plain text it shows: the attribute is taken before
 * the converter of the Mention plugin would wrap it in a span.
 */
export function PlainMentions(editor: Editor): void {
  editor.data.downcastDispatcher.on<DowncastAttributeEvent>('attribute:mention', (event, data, conversionApi) => {
    conversionApi.consumable.consume(data.item, event.name);
  }, { priority: 'high' });
}
