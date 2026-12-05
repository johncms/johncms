import { Command, Plugin, UpcastWriter, Widget, toWidget, viewToModelPositionOutsideModelElement } from 'ckeditor5';

/**
 * A smiley inside the editor is its picture, but the text keeps the plain code: the server draws
 * the picture when it shows the text, as it always did, so nothing new is stored.
 *
 * - In the model a smiley is an inline object with the code and the address of its picture.
 * - Going out (the data of the form, the clipboard) it is written as the code itself.
 * - Coming in (the text of a post opened for editing, a paste) a code becomes a smiley the way
 *   the server finds it: at every place the longest code that fits, and never inside a block of
 *   code, where the author shows the characters themselves.
 *
 * The codes are known once the list of the smilies is loaded; a text that came in before that is
 * gone through again when it is, outside the history of the undo.
 */

const MODEL = 'smiley';
/** The element that carries a code between the view of the data and the model. Never stored. */
const DATA_ELEMENT = 'site-smiley-code';
/** Where the server does not draw smilies, and so neither does the editor. */
const SKIPPED = new Set(['code', 'pre', 'script', 'style', 'textarea']);

/**
 * The codes and their pictures, with a lookup that works the way strtr() of PHP does: at every
 * place the longest code first.
 */
export class SmileyCodes {
  constructor(sets) {
    this.pictures = new Map();
    for (const smiley of sets.flatMap(set => set.smilies)) {
      for (const code of [smiley.code, ...(smiley.aliases ?? [])]) {
        if (!this.pictures.has(code)) this.pictures.set(code, smiley.url);
      }
    }
    const lengths = [...this.pictures.keys()].map(code => code.length);
    this.longest = Math.max(0, ...lengths);
    this.shortest = Math.min(Infinity, ...lengths);
  }

  /** The codes of a text: [{start, code, src}], in their order and never overlapping. */
  find(text) {
    const found = [];
    let i = 0;
    while (i < text.length) {
      let match = null;
      for (let length = Math.min(this.longest, text.length - i); length >= this.shortest; length--) {
        const code = text.substr(i, length);
        if (this.pictures.has(code)) {
          match = { start: i, code, src: this.pictures.get(code) };
          break;
        }
      }
      if (match) {
        found.push(match);
        i += match.code.length;
      } else {
        i++;
      }
    }

    return found;
  }
}

/**
 * Puts a smiley at the caret or in place of a range, kept apart from the text around it by
 * spaces: `:D` right after a colon, or with letters after it, reads as another code.
 */
class InsertSmileyCommand extends Command {
  refresh() {
    this.isEnabled = this.editor.model.schema.checkChild(this.editor.model.document.selection.focus.parent, MODEL);
  }

  execute({ code, src, range }) {
    const model = this.editor.model;
    model.change(writer => {
      const target = range ?? model.document.selection.getFirstRange();
      const before = target.start.nodeBefore;
      const separated = !before || !before.is('$text') || /\s$/.test(before.data);
      // The formatting at the caret goes with the smiley and the spaces, as with a typed letter.
      const formatting = [...model.document.selection.getAttributes()];
      const smiley = writer.createElement(MODEL, { code, src });
      for (const [key, value] of formatting) {
        if (model.schema.checkAttribute(smiley, key)) writer.setAttribute(key, value, smiley);
      }
      const fragment = writer.createDocumentFragment();
      if (!separated) writer.append(writer.createText(' ', formatting), fragment);
      writer.append(smiley, fragment);
      writer.append(writer.createText(' ', formatting), fragment);
      model.insertContent(fragment, target);
    });
  }
}

export class SmileyEditing extends Plugin {
  static get pluginName() {
    return 'SiteSmileyEditing';
  }

  static get requires() {
    return [Widget];
  }

  init() {
    const editor = this.editor;
    /** The codes, once the list is loaded; until then a code stays text. */
    this.codes = null;

    editor.model.schema.register(MODEL, {
      inheritAllFrom: '$inlineObject',
      allowAttributes: ['code', 'src'],
    });
    editor.model.schema.addChildCheck((context, definition) => {
      if (definition.name === MODEL && [...context].some(item => item.name === 'codeBlock')) return false;
    });

    this.defineConverters();
    this.wrapDataProcessor();

    editor.commands.add('insertSmiley', new InsertSmileyCommand(editor));
    editor.editing.mapper.on(
      'viewToModelPosition',
      viewToModelPositionOutsideModelElement(editor.model, element => element.hasClass('site-smiley')),
    );
  }

  /** Called with the list of the smilies: the codes the text already holds become pictures. */
  setSets(sets) {
    this.codes = new SmileyCodes(sets);
    this.convertModel();
  }

  defineConverters() {
    const conversion = this.editor.conversion;

    conversion.for('editingDowncast').elementToElement({
      model: MODEL,
      view: (element, { writer }) => {
        const code = element.getAttribute('code');
        const wrapper = writer.createContainerElement('span', { class: 'site-smiley', title: code });
        writer.insert(writer.createPositionAt(wrapper, 0), writer.createEmptyElement('img', {
          src: element.getAttribute('src'),
          alt: code,
          class: 'site-smiley__picture',
        }));

        return toWidget(wrapper, writer, { label: code });
      },
    });

    conversion.for('dataDowncast').elementToElement({
      model: MODEL,
      view: (element, { writer }) => writer.createContainerElement(DATA_ELEMENT, {}, [
        writer.createText(element.getAttribute('code')),
      ]),
    });

    // By hand rather than elementToElement(): the code inside is the smiley, not text to convert.
    conversion.for('upcast').add(dispatcher => {
      dispatcher.on(`element:${DATA_ELEMENT}`, (_event, data, api) => {
        if (!api.consumable.consume(data.viewItem, { name: true })) return;
        const smiley = api.writer.createElement(MODEL, {
          code: data.viewItem.getAttribute('data-code'),
          src: data.viewItem.getAttribute('data-src'),
        });
        if (!api.safeInsert(smiley, data.modelCursor)) return;
        api.updateConversionResult(smiley, data);
      });
    });
  }

  /**
   * Between the HTML and the view of the data: a code coming in becomes the element of a smiley,
   * the element going out becomes its code again. The clipboard goes through the same processor.
   */
  wrapDataProcessor() {
    const processor = this.editor.data.processor;
    const viewDocument = this.editor.data.viewDocument;
    const toView = processor.toView.bind(processor);
    const toData = processor.toData.bind(processor);

    processor.toView = html => {
      const fragment = toView(html);
      if (this.codes) this.markCodes(new UpcastWriter(viewDocument), fragment);
      return fragment;
    };
    processor.toData = fragment => {
      this.unwrapCodes(new UpcastWriter(viewDocument), fragment);
      return toData(fragment);
    };
  }

  markCodes(writer, parent) {
    for (const child of [...parent.getChildren()]) {
      if (child.is('element')) {
        if (!SKIPPED.has(child.name)) this.markCodes(writer, child);
        continue;
      }
      if (!child.is('$text')) continue;

      const matches = this.codes.find(child.data);
      if (matches.length === 0) continue;

      const nodes = [];
      let from = 0;
      for (const { start, code, src } of matches) {
        if (start > from) nodes.push(writer.createText(child.data.slice(from, start)));
        nodes.push(writer.createElement(DATA_ELEMENT, { 'data-code': code, 'data-src': src }));
        from = start + code.length;
      }
      if (from < child.data.length) nodes.push(writer.createText(child.data.slice(from)));

      const index = parent.getChildIndex(child);
      writer.remove(child);
      writer.insertChild(index, nodes, parent);
    }
  }

  unwrapCodes(writer, parent) {
    for (const child of [...parent.getChildren()]) {
      if (!child.is('element')) continue;
      if (child.name === DATA_ELEMENT) {
        const index = parent.getChildIndex(child);
        const code = [...child.getChildren()].map(text => text.data).join('');
        writer.remove(child);
        writer.insertChild(index, writer.createText(code), parent);
      } else {
        this.unwrapCodes(writer, child);
      }
    }
  }

  /** The codes already in the model become smilies; not a step the author can undo. */
  convertModel() {
    const model = this.editor.model;
    const root = model.document.getRoot();
    const texts = [];
    for (const { item } of model.createRangeIn(root)) {
      if (item.is('$textProxy') && !item.getAncestors().some(node => node.is('element', 'codeBlock'))) {
        texts.push(item.textNode);
      }
    }
    if (texts.length === 0) return;

    model.enqueueChange({ isUndoable: false }, writer => {
      for (const text of new Set(texts)) {
        if (!text.parent) continue;
        const matches = this.codes.find(text.data);
        // From the end, so the offsets of the codes before stay true.
        const start = text.startOffset;
        const parent = text.parent;
        // The formatting of the text goes with the code: bold text keeps a bold smiley.
        const attributes = [...text.getAttributes()];
        for (const { start: at, code, src } of matches.reverse()) {
          const position = writer.createPositionAt(parent, start + at);
          writer.remove(writer.createRange(position, position.getShiftedBy(code.length)));
          const smiley = writer.createElement(MODEL, { code, src });
          writer.insert(smiley, position);
          for (const [key, value] of attributes) {
            if (model.schema.checkAttribute(smiley, key)) writer.setAttribute(key, value, smiley);
          }
        }
      }
    });
  }
}
