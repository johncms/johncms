import { Plugin, View, createDropdown, IconEmoji } from 'ckeditor5';

/**
 * The smilies of the editor: a button of the toolbar opens a panel of pictures, set by set, and a
 * click puts the code of the smiley at the caret; after ":" the editor suggests the smilies whose
 * code starts with what was typed. The text keeps the plain code: the server draws the picture
 * when it shows the text, so nothing the editor adds is stored.
 *
 * The sets are asked for as soon as the editor is made, once for every editor of the page. The
 * address carries the version of the list, so the browser answers from its cache until the list
 * changes.
 */

/** The set opened last, so the favourite one is open the next time, on any page. */
const LAST_SET_KEY = 'johncms.editor.smilies.set';

function lastSet() {
  try {
    return localStorage.getItem(LAST_SET_KEY);
  } catch {
    return null;
  }
}

function rememberSet(id) {
  try {
    localStorage.setItem(LAST_SET_KEY, id);
  } catch {
    // Storage is off or full: the first set opens next time, nothing else is lost.
  }
}

const requests = new Map();

/** The sets of the smilies: [{id, title, smilies: [{code, url, aliases}]}]. One request per page. */
function loadSets(url) {
  if (!requests.has(url)) {
    requests.set(url, fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(response => {
        if (!response.ok) throw new Error(`The smilies could not be loaded: ${response.status}.`);
        return response.json();
      })
      .then(data => data.sets ?? [])
      .catch(error => {
        requests.delete(url);
        throw error;
      }));
  }

  return requests.get(url);
}

/**
 * The content of the panel. It is drawn with the DOM rather than with views of CKEditor: a set
 * can hold dozens of pictures, and only the tab that is open is drawn.
 */
class SmileyPanelView extends View {
  constructor(locale, { label, onPick }) {
    super(locale);
    this.label = label;
    this.onPick = onPick;
    this.sets = [];
    this.active = 0;
    /** Whether the panel takes the focus when it opens: only for the keyboard. */
    this.takesFocus = true;
    this.setTemplate({
      tag: 'div',
      attributes: { class: ['site-smilies'], role: 'dialog', 'aria-label': label },
      on: {
        // A click on the panel leaves the focus in the text: what is typed next goes there, and
        // the selection of the editor stays where the smiley is put.
        mousedown: this.bindTemplate.to(event => event.preventDefault()),
      },
    });
  }

  showMessage(text) {
    const message = document.createElement('p');
    message.className = 'site-smilies__message';
    message.textContent = text;
    this.element.replaceChildren(message);
  }

  showSets(sets) {
    this.sets = sets;
    this.active = 0;

    const tabs = document.createElement('div');
    tabs.className = 'site-smilies__tabs';
    tabs.setAttribute('role', 'tablist');
    tabs.setAttribute('aria-label', this.label);

    const grid = document.createElement('div');
    grid.className = 'site-smilies__grid';
    grid.setAttribute('role', 'tabpanel');

    sets.forEach((set, index) => {
      const tab = document.createElement('button');
      tab.type = 'button';
      tab.className = 'site-smilies__tab';
      tab.setAttribute('role', 'tab');
      tab.textContent = set.title;
      // The focus follows only from a tab that had it: a click leaves it in the text.
      tab.addEventListener('click', () => this.select(index, { focus: this.element.contains(document.activeElement) }));
      tabs.append(tab);
    });
    tabs.addEventListener('keydown', event => this.moveBetweenTabs(event));
    // The tabs scroll sideways; a mouse wheel turns only up and down.
    tabs.addEventListener('wheel', event => {
      if (Math.abs(event.deltaY) <= Math.abs(event.deltaX) || tabs.scrollWidth <= tabs.clientWidth) return;
      event.preventDefault();
      tabs.scrollLeft += event.deltaY;
    }, { passive: false });

    this.element.replaceChildren(tabs, grid);
    const remembered = sets.findIndex(set => set.id === lastSet());
    this.select(Math.max(remembered, 0), { focus: false, remember: false });
  }

  /** Opens a set: the tab is marked and its pictures are drawn. */
  select(index, { focus = true, remember = true } = {}) {
    this.active = index;
    if (remember) rememberSet(this.sets[index].id);
    const tabs = [...this.element.querySelectorAll('.site-smilies__tab')];
    tabs.forEach((tab, i) => {
      tab.setAttribute('aria-selected', String(i === index));
      tab.tabIndex = i === index ? 0 : -1;
    });
    if (focus) tabs[index].focus();
    tabs[index].scrollIntoView({ block: 'nearest', inline: 'nearest' });

    const grid = this.element.querySelector('.site-smilies__grid');
    grid.setAttribute('aria-label', this.sets[index].title);
    grid.replaceChildren(...this.sets[index].smilies.map(smiley => this.smileyButton(smiley)));
    grid.scrollTop = 0;
  }

  smileyButton(smiley) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'site-smilies__item';
    button.title = smiley.code;
    button.setAttribute('aria-label', smiley.code);
    button.addEventListener('click', () => this.onPick(smiley.code));

    const picture = document.createElement('img');
    picture.src = smiley.url;
    picture.alt = '';
    picture.loading = 'lazy';
    picture.decoding = 'async';
    button.append(picture);

    return button;
  }

  /** The arrows move between the tabs, the way a list of tabs is walked. */
  moveBetweenTabs(event) {
    const last = this.sets.length - 1;
    const next = {
      ArrowRight: this.active === last ? 0 : this.active + 1,
      ArrowLeft: this.active === 0 ? last : this.active - 1,
      Home: 0,
      End: last,
    }[event.key];
    if (next === undefined) return;
    event.preventDefault();
    event.stopPropagation();
    this.select(next);
  }

  /** Called by the dropdown whenever it opens; the panel takes the focus when the keyboard opened it. */
  focus() {
    if (!this.takesFocus) return;
    this.element.querySelector('.site-smilies__tab[aria-selected="true"]')?.focus();
  }
}

/**
 * Moves the panel sideways into the screen. On a phone the button sits in the middle of the
 * toolbar, and the panel, wider than the room on either side of it, would go over an edge.
 */
function keepInViewport(panel) {
  panel.style.translate = '';
  const margin = 12;
  const { left, right } = panel.getBoundingClientRect();
  const width = document.documentElement.clientWidth;
  const shift = right > width - margin ? width - margin - right : left < margin ? margin - left : 0;
  if (shift !== 0) panel.style.translate = `${shift}px 0`;
}

/** Keys that change the next one rather than type anything. */
const MODIFIER_KEYS = new Set(['Shift', 'Control', 'Alt', 'Meta', 'CapsLock', 'AltGraph', 'Fn']);

export class Smilies extends Plugin {
  static get pluginName() {
    return 'SiteSmilies';
  }

  init() {
    const editor = this.editor;
    const config = editor.config.get('siteSmilies');
    const load = () => loadSets(config.url);
    // Asked at once: from the cache of the browser it is there before anyone opens the panel.
    load().catch(() => {});

    editor.ui.componentFactory.add('smilies', locale => {
      const dropdown = createDropdown(locale);
      dropdown.buttonView.set({ label: config.label, icon: IconEmoji, tooltip: true });
      dropdown.bind('isEnabled').to(editor.model.document, 'isReadOnly', readOnly => !readOnly);
      dropdown.panelView.extendTemplate({ attributes: { class: ['site-smilies-panel'] } });

      const panel = new SmileyPanelView(locale, {
        label: config.label,
        onPick: code => this.insert(code),
      });
      dropdown.panelView.children.add(panel);

      // Opened by the pointer, the panel leaves the focus in the text; by the keyboard, it takes it.
      dropdown.buttonView.on('render', () => {
        dropdown.buttonView.element.addEventListener('pointerdown', () => {
          panel.takesFocus = false;
        });
        dropdown.buttonView.element.addEventListener('keydown', () => {
          panel.takesFocus = true;
        });
      }, { priority: 'low' });

      // Writing on closes the panel: the smilies were picked, the text goes on from them.
      this.listenTo(editor.editing.view.document, 'keydown', (_event, data) => {
        if (dropdown.isOpen && !MODIFIER_KEYS.has(data.domEvent.key)) {
          dropdown.isOpen = false;
        }
      });

      let loaded = false;
      const place = () => requestAnimationFrame(() => keepInViewport(dropdown.panelView.element));
      dropdown.on('change:isOpen', (_event, _name, isOpen) => {
        if (!isOpen) return;
        place();
        if (loaded) return;
        panel.showMessage(config.loadingMessage);
        load()
          .then(sets => {
            loaded = true;
            if (sets.length === 0) {
              panel.showMessage(config.emptyMessage);
              return;
            }
            panel.showSets(sets);
            if (dropdown.isOpen) {
              place();
              panel.focus();
            }
          })
          .catch(error => {
            panel.showMessage(config.errorMessage);
            console.error(error);
          });
      });

      return dropdown;
    });
  }

  /**
   * Puts the code at the caret, in place of the selected text if any. A space keeps it apart from
   * the text around it: `:D` right after a colon, or with letters after it, reads as another code.
   */
  insert(code) {
    const model = this.editor.model;
    model.change(writer => {
      const selection = model.document.selection;
      const before = selection.getFirstPosition().nodeBefore;
      const separated = !before?.is('$text') || /\s$/.test(before.data);
      model.insertContent(writer.createText(`${separated ? '' : ' '}${code} `), selection);
    });
  }
}

export function smiliesConfig(dataset) {
  return {
    url: dataset.smiliesUrl,
    label: dataset.smiliesLabel,
    loadingMessage: dataset.smiliesLoadingMessage,
    errorMessage: dataset.smiliesErrorMessage,
    emptyMessage: dataset.smiliesEmptyMessage,
  };
}

const SUGGESTIONS = 10;

/** The name of a code without its colons, the way it is typed after the marker. */
const bare = code => code.replace(/^:|:$/g, '').toLowerCase();

/**
 * The smilies whose code, in Latin letters or in Cyrillic, starts with the query, then those that
 * merely contain it. A smiley of several sets is offered once.
 */
function suggestSmilies(sets, query) {
  const needle = query.toLowerCase();
  const seen = new Set();
  const found = [];
  for (const smiley of sets.flatMap(set => set.smilies)) {
    if (seen.has(smiley.code)) continue;
    seen.add(smiley.code);
    const names = [smiley.code, ...(smiley.aliases ?? [])].map(bare);
    const rank = names.includes(needle) ? 0 : names.some(name => name.startsWith(needle)) ? 1
      : names.some(name => name.includes(needle)) ? 2 : -1;
    if (rank >= 0) found.push({ rank, smiley });
  }

  return found
    .sort((a, b) => a.rank - b.rank)
    .slice(0, SUGGESTIONS)
    .map(({ smiley }) => ({ id: smiley.code, text: smiley.code, url: smiley.url }));
}

/** One suggestion: the picture and the code. Text only, never HTML of the server. */
function renderSuggestion(item) {
  const row = document.createElement('span');
  row.className = 'site-smiley-suggestion';

  const picture = document.createElement('img');
  picture.className = 'site-smiley-suggestion__picture';
  picture.src = item.url;
  picture.alt = '';

  const code = document.createElement('span');
  code.className = 'site-smiley-suggestion__code';
  code.textContent = item.text;

  row.append(picture, code);

  return row;
}

/** The feed of the Mention plugin that suggests the smilies after ":". */
export function smileyFeed(url) {
  return {
    marker: ':',
    minimumCharacters: 1,
    dropdownLimit: SUGGESTIONS,
    itemRenderer: renderSuggestion,
    feed: query => (/\s/.test(query) ? [] : loadSets(url).then(sets => suggestSmilies(sets, query), () => [])),
  };
}

/**
 * A smiley picked from the suggestions goes in as the plain code, the way the panel puts it: the
 * command of the Mention plugin would mark it as a mention.
 */
export class PlainSmileySuggestions extends Plugin {
  static get pluginName() {
    return 'SitePlainSmileySuggestions';
  }

  // After the init of every plugin: the command is registered by the Mention plugin.
  afterInit() {
    const editor = this.editor;
    this.listenTo(editor.commands.get('mention'), 'execute', (event, [options]) => {
      if (options.marker !== ':') return;
      event.stop();
      const model = editor.model;
      model.change(writer => {
        model.insertContent(writer.createText(`${options.text} `), options.range ?? model.document.selection.getFirstRange());
      });
    }, { priority: 'high' });
  }
}
