import { required } from './dom';
import type { ClassicEditor, ModelElement, ModelRootElement, ObservableChangeEvent } from 'ckeditor5';

/** The editor of a field, while it loads and once it is there, and what a row asks of it. */
interface EditorRecord {
  loading: boolean;
  editor: ClassicEditor | null;
  removed: boolean;
  ready: Promise<ClassicEditor | null>;
  /** Says whether the editor may go now; an editor still busy says why on the page. */
  canRemove(): boolean;
  remove(): Promise<void>;
}

/** Editor instances belong to their fields, including fields added to repeated inputs. */
const records = new WeakMap<Element, EditorRecord>();
let editorModule: Promise<typeof import('./editor/create')> | undefined;

function editorFields(root: ParentNode): HTMLElement[] {
  const self = root instanceof HTMLElement && root.matches('[data-admin-editor]') ? [root] : [];
  return [...self, ...root.querySelectorAll<HTMLElement>('[data-admin-editor]')];
}

export function initializeAdminEditors(root: ParentNode = document): Promise<(ClassicEditor | null)[]> {
  return Promise.all(editorFields(root).map(initialize));
}

function initialize(field: HTMLElement): Promise<ClassicEditor | null> {
  const existing = records.get(field);
  if (existing) return existing.ready;
  const textarea = required(field, 'textarea', HTMLTextAreaElement);
  const initialValue = textarea.defaultValue;
  const form = textarea.form;
  const status = required(field, '[data-admin-editor-status]', HTMLElement);
  const failedUploads = new Set<ModelElement>();
  const record: EditorRecord = {
    loading: true,
    editor: null,
    removed: false,
    ready: Promise.resolve(null),
    canRemove: () => true,
    remove: async () => {},
  };
  records.set(field, record);

  const busy = () => record.loading || Boolean(record.editor?.plugins.get('PendingActions').hasAny);
  const showBusy = () => {
    status.textContent = (record.loading ? field.dataset.loadingMessage
      : failedUploads.size > 0 ? field.dataset.uploadErrorMessage : field.dataset.uploadMessage) ?? '';
    status.hidden = false;
  };
  const submit = (event: SubmitEvent) => {
    if (busy() || failedUploads.size > 0) {
      event.preventDefault();
      showBusy();
    }
  };
  const reset = (event: Event) => {
    queueMicrotask(() => {
      if (!event.defaultPrevented && !record.removed && record.editor) {
        record.editor.setData(initialValue);
        field.querySelectorAll('input[name="attached_files[]"]').forEach(input => input.remove());
        failedUploads.clear();
        status.hidden = true;
      }
    });
  };
  form?.addEventListener('submit', submit);
  form?.addEventListener('reset', reset);
  record.canRemove = () => {
    if (busy()) {
      showBusy();
      return false;
    }
    return true;
  };
  record.remove = async () => {
    await record.editor?.destroy();
    record.removed = true;
    form?.removeEventListener('submit', submit);
    form?.removeEventListener('reset', reset);
    records.delete(field);
  };

  editorModule ??= import('./editor/create');
  record.ready = editorModule
    .then(module => module.createEditor(textarea, field.dataset))
    .then(editor => {
      record.editor = editor;
      record.loading = false;
      status.hidden = true;
      const root = editor.editing.view.document.getRoot();
      if (root) {
        editor.editing.view.change(writer => {
          writer.setAttribute('aria-label', textarea.getAttribute('aria-label') ?? '', root);
          if (textarea.hasAttribute('aria-invalid')) {
            writer.setAttribute('aria-invalid', 'true', root);
            writer.setAttribute('aria-describedby', textarea.getAttribute('aria-describedby') ?? '', root);
          }
        });
      }
      editor.model.document.on('change:data', () => {
        textarea.value = editor.getData();
        for (const image of failedUploads) {
          if ((image.root as ModelRootElement).rootName === '$graveyard') failedUploads.delete(image);
        }
        if (failedUploads.size === 0 && status.textContent === field.dataset.uploadErrorMessage) status.hidden = true;
      });
      if (field.dataset.uploadUrl) {
        editor.plugins.get('ImageUploadEditing').on('uploadComplete', (_event, { data, imageElement }) => {
          if (!Number.isInteger(data.id) || data.id <= 0) {
            failedUploads.add(imageElement);
            status.textContent = field.dataset.uploadErrorMessage ?? '';
            status.hidden = false;
            console.error('The image upload response must contain a positive integer file id.');
            return;
          }
          const input = document.createElement('input');
          input.type = 'hidden';
          input.name = 'attached_files[]';
          input.value = String(data.id);
          field.append(input);
        });
      }
      editor.plugins.get('PendingActions').on<ObservableChangeEvent<boolean>>('change:hasAny', (_event, _name, hasAny) => {
        if (!hasAny && failedUploads.size === 0) status.hidden = true;
      });
      return editor;
    })
    .catch(error => {
      record.loading = false;
      status.textContent = field.dataset.errorMessage ?? '';
      status.hidden = false;
      console.error('Could not initialize the admin editor.', error);
      return null;
    });
  return record.ready;
}

/** Preflight every editor before destroying any, so a pending upload keeps its whole value. */
export async function removeAdminEditors(root: ParentNode): Promise<boolean> {
  const found = editorFields(root).map(field => records.get(field)).filter(record => record !== undefined);
  if (found.some(record => !record.canRemove())) return false;
  for (const record of found) await record.remove();
  return true;
}

export function setAdminEditorValue(root: ParentNode, value: string): void {
  for (const field of editorFields(root)) {
    required(field, 'textarea', HTMLTextAreaElement).value = value;
    records.get(field)?.editor?.setData(value);
  }
}

export function focusAdminEditor(root: ParentNode): boolean {
  const editor = editorFields(root).map(field => records.get(field)?.editor).find(Boolean);
  if (!editor) return false;
  editor.editing.view.focus();
  return true;
}

export function labelAdminEditors(root: ParentNode, label: string): void {
  for (const field of editorFields(root)) {
    required(field, 'textarea', HTMLTextAreaElement).setAttribute('aria-label', label);
    const editor = records.get(field)?.editor;
    const editable = editor?.editing.view.document.getRoot();
    if (editor && editable) editor.editing.view.change(writer => writer.setAttribute('aria-label', label, editable));
  }
}

initializeAdminEditors();
