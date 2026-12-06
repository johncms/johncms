/**
 * The rich text editor of the public forms. A field marked data-editor keeps working as a plain
 * textarea; the editor is loaded only on pages that have one and replaces it once ready.
 */
import { required } from './dom';
import type { ClassicEditor, ModelElement, ModelRootElement } from 'ckeditor5';

/** The editor of a field: being created, created, or failed (null), and the promise of it. */
interface EditorRecord {
  loading: boolean;
  editor: ClassicEditor | null;
  ready: Promise<ClassicEditor | null>;
}

const editors = new WeakMap<Element, EditorRecord>();
let editorModule: Promise<typeof import('./editor/create')> | undefined;

export function editorFields(root: ParentNode = document): HTMLElement[] {
  return [...root.querySelectorAll('[data-editor]')];
}

/** Resolves to the editor of the field, or null when it could not be created. */
export function whenEditorReady(field: Element | null | undefined): Promise<ClassicEditor | null> {
  if (!field) {
    return Promise.resolve(null);
  }
  return editors.get(field)?.ready ?? Promise.resolve(null);
}

function initialize(field: HTMLElement): void {
  const textarea = required(field, 'textarea', HTMLTextAreaElement);
  const form = textarea.form;
  const status = required(field, '[data-editor-status]', HTMLElement);
  const record: EditorRecord = { loading: true, editor: null, ready: Promise.resolve(null) };
  const failedUploads = new Set<ModelElement>();
  editors.set(field, record);

  const show = (message: string | undefined) => {
    status.textContent = message ?? '';
    status.hidden = false;
  };
  form?.addEventListener('submit', event => {
    if (record.loading) {
      return;
    }
    if (record.editor?.plugins.get('PendingActions').hasAny) {
      event.preventDefault();
      show(field.dataset.uploadMessage);
    } else if (failedUploads.size > 0) {
      event.preventDefault();
      show(field.dataset.uploadErrorMessage);
    }
  });

  editorModule ??= import('./editor/create');
  record.ready = editorModule
    .then(module => module.createEditor(textarea, field.dataset))
    .then(editor => {
      record.editor = editor;
      record.loading = false;
      // The editor hides the field, so the browser could not point at it when it is empty.
      textarea.required = false;
      const editable = editor.editing.view.document.getRoot();
      if (editable) {
        editor.editing.view.change(writer => {
          writer.setAttribute('aria-label', textarea.getAttribute('aria-label') ?? '', editable);
        });
      }
      editor.model.document.on('change:data', () => {
        textarea.value = editor.getData();
        for (const image of failedUploads) {
          if ((image.root as ModelRootElement).rootName === '$graveyard') failedUploads.delete(image);
        }
        if (failedUploads.size === 0) status.hidden = true;
      });
      if (field.dataset.uploadUrl) {
        // The server takes the pictures the text shows; an answer without a file is a failed upload.
        editor.plugins.get('ImageUploadEditing').on('uploadComplete', (_event, { data, imageElement }) => {
          if (!Number.isInteger(data.id) || data.id <= 0) {
            failedUploads.add(imageElement);
            show(field.dataset.uploadErrorMessage);
            console.error('The image upload response must contain a positive integer file id.');
          }
        });
      }
      return editor;
    })
    .catch(error => {
      record.loading = false;
      show(field.dataset.errorMessage);
      console.error('Could not initialize the editor.', error);
      return null;
    });
}

/** Empties the field once its text was sent without leaving the page. */
export function clearEditor(field: Element): Promise<void> {
  required(field, 'textarea', HTMLTextAreaElement).value = '';
  return whenEditorReady(field).then(editor => editor?.setData(''));
}

/** Puts the caret at the end of the editor and scrolls the form into view. */
export function focusEditor(editor: ClassicEditor): void {
  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  // Focus first: the editor scrolls to its caret on focus, and a scroll of its own started after a
  // smooth one stops it halfway.
  editor.editing.view.focus();
  editor.ui.element?.scrollIntoView({ behavior: reduced ? 'instant' : 'smooth', block: 'center' });
}

/** Starts an answer: "name, " at the caret, then the caret at the end. */
export function insertAddressee(editor: ClassicEditor, name: string): void {
  const caret = editor.model.document.selection.getFirstPosition();
  const root = editor.model.document.getRoot();
  if (!caret || !root) return;
  editor.model.change(writer => {
    writer.insertText(name + ', ', {}, caret);
    writer.setSelection(writer.createPositionAt(root, 'end'));
  });
  focusEditor(editor);
}

// Links and buttons that answer someone, for pages with one editor: data-editor-reply="name".
document.addEventListener('click', event => {
  const trigger = (event.target as Element).closest('[data-editor-reply]');
  const field = editorFields()[0];
  if (!trigger || !field) return;
  event.preventDefault();
  whenEditorReady(field).then(editor => editor && insertAddressee(editor, trigger.dataset.editorReply ?? ''));
});

/**
 * Starts the editors of the fields that came after the page: a form a script or a live list put
 * on it. A field already started is left alone.
 */
export function setUpEditors(root: ParentNode = document): void {
  editorFields(root).filter(field => !editors.has(field)).forEach(initialize);
}

setUpEditors();
document.addEventListener('live-list:update', event => setUpEditors(event.target as Element));
