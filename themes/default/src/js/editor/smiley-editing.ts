import { Command, Plugin, UpcastWriter, Widget, toWidget, viewToModelPositionOutsideModelElement } from 'ckeditor5';
import type {
  ModelDocumentChangeEvent, ModelItem, ModelPosition, ModelRange, ModelText, ModelWriter, UpcastElementEvent,
  ViewDocumentFragment, ViewElement, ViewNode,
} from 'ckeditor5';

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
 *
 * A code typed by hand becomes a smiley when the word ends, with a space or a new line, the way
 * the editor turns "**" into bold: the undo right after brings the code back as text.
 */

/** A smiley as /smilies/picker lists it: its code, its picture, and other spellings of the code. */
export interface Smiley {
  code: string;
  url: string;
  /** The picture without the motion. A smiley that has it is drawn larger than it is shown. */
  still?: string | null;
  aliases?: string[];
}

/** A set of the smilies: a tab of the panel. */
export interface SmileySet {
  id: string;
  title: string;
  smilies: Smiley[];
}

/** A code found in a text: where it starts, and the picture it stands for. */
interface Match {
  start: number;
  code: string;
  src: string;
}

const MODEL = 'smiley';
/**
 * The attribute of a smiley that holds its code. Not "code": that is the attribute of inline code
 * (the Code plugin), which a smiley, an inline object, would take for formatting.
 */
const CODE = 'smileyCode';
/** The element that carries a code between the view of the data and the model. Never stored. */
const DATA_ELEMENT = 'site-smiley-code';
/** Where the server does not draw smilies, and so neither does the editor. */
const SKIPPED = new Set(['code', 'pre', 'script', 'style', 'textarea']);

/**
 * The codes and their pictures, with a lookup that works the way strtr() of PHP does: at every
 * place the longest code first.
 */
export class SmileyCodes {
  private readonly pictures = new Map<string, string>();
  private readonly longest: number;
  private readonly shortest: number;

  constructor(sets: SmileySet[]) {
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
  find(text: string): Match[] {
    const found: Match[] = [];
    let i = 0;
    while (i < text.length) {
      let match: Match | null = null;
      for (let length = Math.min(this.longest, text.length - i); length >= this.shortest; length--) {
        const code = text.slice(i, i + length);
        const src = this.pictures.get(code);
        if (src !== undefined) {
          match = { start: i, code, src };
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
  override refresh(): void {
    const focus = this.editor.model.document.selection.focus;
    this.isEnabled = !!focus && this.editor.model.schema.checkChild(focus, MODEL);
  }

  /** The range is that of the code typed, when a suggestion puts the smiley in its place. */
  override execute({ code, src, range }: { code: string, src: string, range?: ModelRange }): void {
    const model = this.editor.model;
    model.change(writer => {
      const target = range ?? model.document.selection.getFirstRange();
      if (!target) return;
      const before = target.start.nodeBefore;
      const separated = !before || !before.is('$text') || /\s$/.test(before.data);
      // The formatting at the caret goes with the smiley and the spaces, as with a typed letter.
      const formatting = [...model.document.selection.getAttributes()];
      const smiley = writer.createElement(MODEL, { [CODE]: code, src });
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
  /** The codes, once the list is loaded; until then a code stays text. */
  private codes: SmileyCodes | null = null;
  /** The pictures drawn larger than they are shown (Smiley.still). */
  private dense = new Set<string>();

  static get pluginName() {
    return 'SiteSmileyEditing' as const;
  }

  static get requires() {
    return [Widget] as const;
  }

  init(): void {
    const editor = this.editor;

    editor.model.schema.register(MODEL, {
      inheritAllFrom: '$inlineObject',
      allowAttributes: [CODE, 'src'],
    });
    editor.model.schema.addChildCheck((context, definition) => {
      if (definition.name === MODEL && [...context].some(item => item.name === 'codeBlock')) return false;
    });

    this.defineConverters();
    this.wrapDataProcessor();

    editor.commands.add('insertSmiley', new InsertSmileyCommand(editor));
    this.convertTyped();
    editor.editing.mapper.on(
      'viewToModelPosition',
      viewToModelPositionOutsideModelElement(editor.model, element => element.hasClass('site-smiley')),
    );
  }

  /** Called with the list of the smilies: the codes the text already holds become pictures. */
  setSets(sets: SmileySet[]): void {
    this.codes = new SmileyCodes(sets);
    this.dense = new Set(sets.flatMap(set => set.smilies).filter(smiley => smiley.still).map(smiley => smiley.url));
    this.convertModel();
  }

  private defineConverters(): void {
    const conversion = this.editor.conversion;

    conversion.for('editingDowncast').elementToElement({
      model: MODEL,
      view: (element, { writer }) => {
        const code = String(element.getAttribute(CODE));
        const src = String(element.getAttribute('src'));
        const wrapper = writer.createContainerElement('span', { class: 'site-smiley', title: code });
        writer.insert(writer.createPositionAt(wrapper, 0), writer.createEmptyElement('img', {
          src,
          alt: code,
          class: this.dense.has(src) ? 'site-smiley__picture site-smiley__picture--emoji' : 'site-smiley__picture',
        }));

        return toWidget(wrapper, writer, { label: code });
      },
    });

    conversion.for('dataDowncast').elementToElement({
      model: MODEL,
      view: (element, { writer }) => writer.createContainerElement(DATA_ELEMENT, {}, [
        writer.createText(String(element.getAttribute(CODE))),
      ]),
    });

    // By hand rather than elementToElement(): the code inside is the smiley, not text to convert.
    conversion.for('upcast').add(dispatcher => {
      dispatcher.on<UpcastElementEvent>(`element:${DATA_ELEMENT}`, (_event, data, api) => {
        if (!api.consumable.consume(data.viewItem, { name: true })) return;
        const smiley = api.writer.createElement(MODEL, {
          [CODE]: data.viewItem.getAttribute('data-code'),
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
  private wrapDataProcessor(): void {
    const processor = this.editor.data.processor;
    const viewDocument = this.editor.data.viewDocument;
    const toView = processor.toView.bind(processor);
    const toData = processor.toData.bind(processor);

    processor.toView = (html: string) => {
      const fragment = toView(html);
      if (this.codes) this.markCodes(new UpcastWriter(viewDocument), fragment);
      return fragment;
    };
    processor.toData = (fragment: ViewDocumentFragment) => {
      this.unwrapCodes(new UpcastWriter(viewDocument), fragment);
      return toData(fragment);
    };
  }

  private markCodes(writer: UpcastWriter, parent: ViewElement | ViewDocumentFragment): void {
    const codes = this.codes;
    if (!codes) return;
    for (const child of [...parent.getChildren()]) {
      if (child.is('element')) {
        if (!SKIPPED.has(child.name)) this.markCodes(writer, child);
        continue;
      }
      if (!child.is('$text')) continue;

      const matches = codes.find(child.data);
      if (matches.length === 0) continue;

      const nodes: ViewNode[] = [];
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

  private unwrapCodes(writer: UpcastWriter, parent: ViewElement | ViewDocumentFragment): void {
    for (const child of [...parent.getChildren()]) {
      if (!child.is('element')) continue;
      if (child.name === DATA_ELEMENT) {
        const index = parent.getChildIndex(child);
        const code = [...child.getChildren()].map(text => (text.is('$text') ? text.data : '')).join('');
        writer.remove(child);
        writer.insertChild(index, writer.createText(code), parent);
      } else {
        this.unwrapCodes(writer, child);
      }
    }
  }

  /** The codes already in the model become smilies; not a step the author can undo. */
  private convertModel(): void {
    const model = this.editor.model;
    const root = model.document.getRoot();
    if (!root) return;
    const texts = new Set<ModelText>();
    for (const { item } of model.createRangeIn(root)) {
      if (item.is('$textProxy') && !inCodeBlock(item)) texts.add(item.textNode);
    }
    if (texts.size === 0) return;

    model.enqueueChange({ isUndoable: false }, writer => {
      for (const text of texts) {
        if (text.parent) this.replaceCodes(writer, text, 0, text.data.length);
      }
    });
  }

  /**
   * Watches the typing: a space, or a new line, ends a word, and the codes of that word become
   * smilies. Only the word: what the author typed long ago and left as text is not touched.
   */
  private convertTyped(): void {
    const editor = this.editor;
    const model = editor.model;

    this.listenTo<ModelDocumentChangeEvent>(model.document, 'change:data', (_event, batch) => {
      if (!batch.isTyping || !this.codes) return;
      const position = model.document.selection.getFirstPosition();
      if (!model.document.selection.isCollapsed || !position) return;
      const text = textBefore(position);
      if (!text || !/\s$/.test(text.node.data.slice(0, text.offset))) return;
      model.enqueueChange(writer => this.replaceWord(writer, text.node, text.offset - 1));
    });

    // Before the line is split: the word in front of the caret is the one that ends.
    for (const name of ['enter', 'shiftEnter']) {
      const command = editor.commands.get(name);
      if (!command) continue;
      this.listenTo(command, 'execute', () => {
        if (!this.codes || !model.document.selection.isCollapsed) return;
        const position = model.document.selection.getFirstPosition();
        const text = position && textBefore(position);
        if (text) model.change(writer => this.replaceWord(writer, text.node, text.offset));
      }, { priority: 'high' });
    }
  }

  /** The codes of the word that ends at the offset of a text node. */
  private replaceWord(writer: ModelWriter, node: ModelText, end: number): void {
    const word = node.data.slice(0, end).match(/\S+$/);
    if (word) this.replaceCodes(writer, node, end - word[0].length, end);
  }

  /**
   * Replaces the codes found between two offsets of a text node with smilies, from the last one,
   * so the offsets of those before stay true. The formatting of the text goes with them.
   */
  private replaceCodes(writer: ModelWriter, node: ModelText, from: number, to: number): void {
    const schema = this.editor.model.schema;
    const matches = this.codes?.find(node.data.slice(from, to)) ?? [];
    const parent = node.parent;
    if (matches.length === 0 || !parent || node.startOffset === null) return;

    const start = node.startOffset + from;
    const attributes = [...node.getAttributes()];
    for (const { start: at, code, src } of matches.reverse()) {
      const position = writer.createPositionAt(parent, start + at);
      writer.remove(writer.createRange(position, position.getShiftedBy(code.length)));
      const smiley = writer.createElement(MODEL, { [CODE]: code, src });
      writer.insert(smiley, position);
      for (const [key, value] of attributes) {
        if (schema.checkAttribute(smiley, key)) writer.setAttribute(key, value, smiley);
      }
    }
  }
}

/** Whether a piece of text stands in a block of code, where the codes stay as they are. */
function inCodeBlock(item: ModelItem): boolean {
  return item.getAncestors().some(node => node.is('element', 'codeBlock'));
}

/** The text node in front of a position and the offset of the position in it, if text is there. */
function textBefore(position: ModelPosition): { node: ModelText, offset: number } | null {
  const node = position.textNode ?? position.nodeBefore;
  if (!node || !node.is('$text') || inCodeBlock(node) || node.startOffset === null) return null;

  return { node, offset: position.offset - node.startOffset };
}
