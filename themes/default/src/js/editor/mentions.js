/**
 * Mentions in the editor: after "@" and two letters the editor suggests members by their login.
 * The text keeps a plain "@login": the server finds the mentions in it and links them when it
 * shows the text, so nothing the editor adds is stored.
 */

const MIN_LENGTH = 2;

/** The members whose login starts with the query; one request per query while the page is open. */
function feed(url) {
  const cache = new Map();

  return query => {
    const key = query.toLowerCase();
    if (!cache.has(key)) {
      const request = fetch(`${url}?q=${encodeURIComponent(key)}`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
      })
        .then(response => (response.ok ? response.json() : { users: [] }))
        .then(data => (data.users ?? []).map(user => ({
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

    return cache.get(key);
  };
}

/** One suggestion: the avatar, the name and the login. Text only, never HTML of the server. */
function renderItem(item) {
  const row = document.createElement('span');
  row.className = 'site-mention-item';

  const avatar = item.avatar ? document.createElement('img') : document.createElement('span');
  avatar.className = 'site-mention-item__avatar';
  if (avatar instanceof HTMLImageElement) {
    avatar.src = item.avatar;
    avatar.alt = '';
    avatar.width = 24;
    avatar.height = 24;
  } else {
    avatar.textContent = (item.name || item.text.slice(1)).slice(0, 1).toUpperCase();
  }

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
export function mentionFeed(url) {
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
export function PlainMentions(editor) {
  editor.data.downcastDispatcher.on('attribute:mention', (event, data, conversionApi) => {
    conversionApi.consumable.consume(data.item, event.name);
  }, { priority: 'high' });
}
