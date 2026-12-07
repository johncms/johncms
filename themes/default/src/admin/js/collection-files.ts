import { required } from './dom';

class FileRequestError extends Error {}

/** An uploaded file as the server describes it. */
interface FileChoice {
  code: string;
  label: string;
  url: string;
  sizeLabel: string;
  image: boolean;
}

const validChoice = (choice: unknown): choice is FileChoice => {
  if (typeof choice !== 'object' || choice === null) return false;
  const {code, label, url, sizeLabel, image} = choice as Record<string, unknown>;
  return typeof code === 'string' && /^[1-9]\d*$/u.test(code)
    && typeof label === 'string' && typeof url === 'string' && typeof sizeLabel === 'string' && typeof image === 'boolean';
};

const isAbort = (error: unknown) => error instanceof DOMException && error.name === 'AbortError';

function optionFor(choice: FileChoice): HTMLOptionElement {
  const option = new Option(`${choice.label} (${choice.sizeLabel})`, choice.code);
  option.dataset.fileLabel = choice.label;
  option.dataset.fileUrl = choice.url;
  option.dataset.fileSize = choice.sizeLabel;
  option.dataset.fileImage = choice.image ? '1' : '0';
  return option;
}

function thumbnail(root: Element, url: string, label: string, image: boolean): HTMLElement {
  if (image) {
    const picture = document.createElement('img');
    picture.src = url;
    picture.alt = label;
    picture.loading = 'lazy';
    picture.className = 'collection-file-thumb';
    return picture;
  }
  const icon = document.createElement('span');
  icon.className = 'collection-file-thumb';
  icon.append(required(root, 'template[data-file-icon]', HTMLTemplateElement).content.cloneNode(true));
  return icon;
}

/** A file field: the drop zone, the card of the chosen file and the picker of uploaded ones. */
document.querySelectorAll<HTMLElement>('[data-file-field]').forEach(root => {
  const form = root.closest('form');
  if (form) setUpField(root, form);
});

function setUpField(root: HTMLElement, form: HTMLFormElement): void {
  const picker = required(root, 'dialog[data-file-picker]', HTMLDialogElement);
  const pickerQuery = required(root, 'input[data-file-picker-query]', HTMLInputElement);
  const pickerResults = required(root, '[data-file-picker-results]', HTMLElement);
  const pickerStatus = required(root, '[data-file-picker-status]', HTMLElement);
  const addRow = root.querySelector<HTMLElement>('[data-repeat-op="add"]');
  const uploads = new Map<HTMLElement, AbortController>();
  const text = root.dataset;
  let searchController: AbortController | null = null;
  let searchTimer: ReturnType<typeof setTimeout> | undefined;
  let pickerTarget: HTMLElement | null = null;
  const widgets = () => [...root.querySelectorAll<HTMLElement>('[data-file-widget]')];
  const selectOf = (widget: Element) => required(widget, 'select[data-file-select]', HTMLSelectElement);
  const uploadInputOf = (widget: Element) => required(widget, 'input[data-file-upload-input]', HTMLInputElement);
  const statusOf = (widget: Element) => required(widget, '[data-file-status]', HTMLElement);
  const show = (node: HTMLElement, message: string | undefined, error = false) => {
    node.textContent = message ?? '';
    node.classList.toggle('text-danger', error);
  };
  const render = (widget: HTMLElement) => {
    widget.querySelectorAll<HTMLElement>('[data-file-native]').forEach(node => { node.hidden = true; });
    uploadInputOf(widget).multiple = addRow !== null;
    const select = selectOf(widget);
    const preview = required(widget, '[data-file-preview]', HTMLElement);
    const option = select.selectedOptions[0];
    required(widget, '[data-file-card]', HTMLElement).hidden = !select.value;
    required(widget, '[data-file-drop]', HTMLElement).hidden = Boolean(select.value);
    required(widget, '[data-file-actions]', HTMLElement).hidden = !select.value;
    preview.replaceChildren();
    if (!select.value) return;
    const url = option?.dataset.fileUrl;
    if (!option || !url) {
      const unavailable = document.createElement('div');
      unavailable.className = 'small text-danger';
      unavailable.textContent = text.unavailable ?? '';
      preview.append(unavailable);
      return;
    }
    const label = option.dataset.fileLabel ?? '';
    const name = document.createElement('div');
    name.className = 'collection-file-name';
    const link = document.createElement('a');
    link.href = url;
    link.target = '_blank';
    link.rel = 'noopener';
    link.className = 'text-break';
    link.textContent = label;
    const size = document.createElement('span');
    size.className = 'small text-body-secondary';
    size.textContent = option.dataset.fileSize ?? '';
    name.append(link, size);
    preview.append(thumbnail(root, url, label, option.dataset.fileImage === '1'), name);
  };
  const setBusy = (widget: HTMLElement, value: boolean) => {
    if (value) widget.setAttribute('aria-busy', 'true');
    else widget.removeAttribute('aria-busy');
    widget.querySelectorAll<HTMLButtonElement>('[data-file-browse], [data-file-pick], [data-file-remove]').forEach(control => { control.disabled = value; });
  };
  const choose = (widget: HTMLElement, choice: FileChoice) => {
    const select = selectOf(widget);
    [...select.options].filter(option => option.value === choice.code).forEach(option => option.remove());
    select.append(optionFor(choice));
    select.value = choice.code;
    render(widget);
  };
  const upload = async (widget: HTMLElement, file: File) => {
    if (uploads.has(widget)) return;
    const status = statusOf(widget);
    if (file.size > Number(text.maxBytes)) { show(status, text.tooLarge, true); return; }
    const controller = new AbortController();
    uploads.set(widget, controller);
    setBusy(widget, true);
    show(status, text.uploading);
    const body = new FormData();
    body.append('upload', file);
    const token = form.elements.namedItem('csrf_token');
    body.append('csrf_token', token instanceof HTMLInputElement ? token.value : '');
    try {
      const response = await fetch(text.uploadUrl ?? '', {method: 'POST', body, signal: controller.signal, headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
      const data = await response.json();
      if (!response.ok || data.uploaded !== 1) throw new FileRequestError(data.error?.message || text.uploadError);
      const choice = {code: data.code ?? String(data.id), label: data.name, url: data.url, sizeLabel: data.size_label, image: data.image};
      if (!validChoice(choice)) throw new FileRequestError(text.uploadError);
      if (uploads.get(widget) !== controller || !widget.isConnected) return;
      choose(widget, choice);
      show(status, text.uploaded);
    } catch (error) {
      if (!isAbort(error) && uploads.get(widget) === controller) show(status, error instanceof FileRequestError ? error.message : text.uploadError, true);
    } finally {
      if (uploads.get(widget) === controller) { uploads.delete(widget); setBusy(widget, false); }
    }
  };
  /** The first file goes where it was dropped, the others fill the empty rows and then new ones. */
  const uploadAll = (widget: HTMLElement, files: File[]) => {
    const free = () => widgets().filter(candidate => candidate !== widget && !uploads.has(candidate) && !selectOf(candidate).value);
    const [first, ...rest] = files;
    if (first) upload(widget, first);
    for (const file of rest) {
      const [target] = free();
      if (target) { upload(target, file); continue; }
      const count = widgets().length;
      if (addRow) addRow.click();
      const added = widgets();
      const last = added.at(-1);
      if (added.length === count || !last) {
        const status = root.querySelector<HTMLElement>('[data-repeat-status]');
        if (status) show(status, text.tooMany, true);
        return;
      }
      upload(last, file);
    }
  };
  const showFiles = (files: FileChoice[]) => {
    const current = pickerTarget ? selectOf(pickerTarget).value : undefined;
    pickerResults.replaceChildren(...files.map(choice => {
      const tile = document.createElement('button');
      tile.type = 'button';
      tile.className = 'collection-file-tile';
      if (choice.code === current) tile.setAttribute('aria-current', 'true');
      const name = document.createElement('span');
      name.className = 'collection-file-tile-name';
      name.textContent = choice.label;
      name.title = choice.label;
      const size = document.createElement('small');
      size.className = 'text-body-secondary';
      size.textContent = choice.sizeLabel;
      tile.append(thumbnail(root, choice.url, '', choice.image), name, size);
      tile.addEventListener('click', () => {
        const widget = pickerTarget;
        picker.close();
        if (!widget) return;
        choose(widget, choice);
        show(statusOf(widget), text.chosen);
        required(widget, '[data-file-actions] [data-file-pick]', HTMLElement).focus();
      });
      return tile;
    }));
    show(pickerStatus, files.length === 0 ? text.empty : (files.length >= 30 ? text.more : ''));
  };
  const search = async () => {
    searchController?.abort();
    const controller = new AbortController();
    searchController = controller;
    picker.setAttribute('aria-busy', 'true');
    show(pickerStatus, text.loading);
    try {
      const url = new URL(text.source ?? '', window.location.origin);
      url.searchParams.set('q', pickerQuery.value);
      const response = await fetch(url, {signal: controller.signal, headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
      const data = await response.json();
      if (!response.ok) throw new FileRequestError(data.error?.message || text.error);
      const files: unknown = data.files;
      if (!Array.isArray(files) || !files.every(validChoice)) throw new FileRequestError(text.error);
      if (searchController === controller) showFiles(files);
    } catch (error) {
      if (!isAbort(error) && searchController === controller) show(pickerStatus, error instanceof FileRequestError ? error.message : text.error, true);
    } finally {
      if (searchController === controller) picker.removeAttribute('aria-busy');
    }
  };
  const openPicker = (widget: HTMLElement) => {
    pickerTarget = widget;
    pickerQuery.value = '';
    pickerResults.replaceChildren();
    picker.showModal();
    pickerQuery.focus();
    search();
  };
  root.addEventListener('click', event => {
    if (!(event.target instanceof Element)) return;
    if (event.target === picker || event.target.closest('[data-file-picker-close]')) { picker.close(); return; }
    const button = event.target.closest<HTMLButtonElement>('[data-file-browse], [data-file-pick], [data-file-remove]');
    const widget = button?.closest<HTMLElement>('[data-file-widget]');
    if (!button || !widget || button.disabled) return;
    if (button.matches('[data-file-browse]')) uploadInputOf(widget).click();
    else if (button.matches('[data-file-pick]')) openPicker(widget);
    else {
      selectOf(widget).value = '';
      uploadInputOf(widget).value = '';
      render(widget);
      show(statusOf(widget), text.cleared);
      required(widget, '[data-file-drop] [data-file-browse]', HTMLElement).focus();
    }
  });
  root.addEventListener('change', event => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.matches('[data-file-upload-input]') || !input.files?.length) return;
    const files = [...input.files];
    const widget = input.closest<HTMLElement>('[data-file-widget]');
    input.value = '';
    if (widget) uploadAll(widget, files);
  });
  const widgetOf = (event: Event) => (event.target instanceof Element ? event.target.closest<HTMLElement>('[data-file-widget]') : null);
  root.addEventListener('dragover', event => {
    const widget = widgetOf(event);
    if (!widget || !event.dataTransfer?.types.includes('Files')) return;
    event.preventDefault();
    widget.classList.add('is-dropping');
  });
  root.addEventListener('dragleave', event => {
    const widget = widgetOf(event);
    if (widget && !widget.contains(event.relatedTarget as Node | null)) widget.classList.remove('is-dropping');
  });
  root.addEventListener('drop', event => {
    const widget = widgetOf(event);
    if (!widget) return;
    event.preventDefault();
    widget.classList.remove('is-dropping');
    const files = event.dataTransfer?.files;
    if (!uploads.has(widget) && files?.length) uploadAll(widget, [...files]);
  });
  pickerQuery.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(search, 250);
  });
  pickerQuery.addEventListener('keydown', event => {
    if (event.key === 'Enter') {
      event.preventDefault();
      clearTimeout(searchTimer);
      search();
    }
  });
  picker.addEventListener('close', () => {
    clearTimeout(searchTimer);
    searchController?.abort();
    searchController = null;
    picker.removeAttribute('aria-busy');
  });
  root.addEventListener('collection:values-changed', () => widgets().forEach(render));
  form.addEventListener('submit', event => {
    const [widget] = uploads.keys();
    if (!widget) return;
    event.preventDefault();
    show(statusOf(widget), text.uploading, true);
  });
  form.addEventListener('reset', () => {
    uploads.forEach((controller, widget) => { controller.abort(); setBusy(widget, false); });
    uploads.clear();
    queueMicrotask(() => widgets().forEach(widget => { render(widget); show(statusOf(widget), ''); }));
  });
  root.querySelectorAll<HTMLElement>(':scope > [data-file-native]').forEach(node => { node.hidden = true; });
  root.querySelectorAll(':scope > label[for]').forEach(label => label.removeAttribute('for'));
  widgets().forEach(render);
}
