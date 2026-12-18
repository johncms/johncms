/**
 * A field of files that is a zone (@admin/components/ui/file-drop): files are dropped on it or
 * chosen by a click, the files chosen add up instead of replacing each other, and each is shown
 * inside the zone as a tile, with a preview when it is a picture, until it is taken back. The
 * hidden plain field stays the carrier: its list of files is put together again on every change,
 * so the form sends what the tiles show.
 */
import { required } from './dom';

document.querySelectorAll<HTMLElement>('[data-file-drop]').forEach(setUpField);

/** Whether a file is what the field takes, as the browser tells its picker. */
function accepted(file: File, accept: string): boolean {
  const rules = accept.split(',').map(rule => rule.trim().toLowerCase()).filter(rule => rule !== '');
  if (rules.length === 0) return true;
  const type = file.type.toLowerCase();
  const name = file.name.toLowerCase();
  return rules.some(rule => rule.startsWith('.')
    ? name.endsWith(rule)
    : (rule.endsWith('/*') ? type.startsWith(rule.slice(0, -1)) : type === rule));
}

/** The size of a file in the units of the language of the page. */
function size(bytes: number): string {
  const units = ['byte', 'kilobyte', 'megabyte', 'gigabyte'];
  let value = bytes;
  let unit = 0;
  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024;
    unit++;
  }
  return new Intl.NumberFormat(document.documentElement.lang || undefined, {
    style: 'unit',
    unit: units[unit],
    unitDisplay: 'short',
    maximumFractionDigits: unit === 0 ? 0 : 1,
  }).format(value);
}

/** What a click on the zone leaves to itself instead of opening the picker. */
const INTERACTIVE = 'button, a, input';

function setUpField(root: HTMLElement): void {
  const input = required(root, 'input[data-file-drop-input]', HTMLInputElement);
  const zone = required(root, '[data-file-drop-zone]', HTMLElement);
  const empty = required(root, '[data-file-drop-empty]', HTMLElement);
  const list = required(root, '[data-file-drop-list]', HTMLElement);
  const more = required(root, '[data-file-drop-more]', HTMLElement);
  const removeIcon = required(root, 'template[data-file-drop-icon-remove]', HTMLTemplateElement);
  const fileIcon = required(root, 'template[data-file-drop-icon-file]', HTMLTemplateElement);
  const removeLabel = root.dataset.removeLabel ?? '%s';
  const maxSize = Number(root.dataset.maxSize ?? 0);
  const status = required(root, '[data-file-drop-status]', HTMLElement);
  const previews = new Map<File, string>();
  let files: File[] = [];

  const forget = (file: File) => {
    const url = previews.get(file);
    if (url) URL.revokeObjectURL(url);
    previews.delete(file);
  };

  const tile = (file: File): HTMLLIElement => {
    const item = document.createElement('li');
    item.className = 'admin-file-drop__item';

    const thumb = document.createElement('span');
    thumb.className = 'admin-file-drop__thumb';
    if (file.type.startsWith('image/')) {
      if (!previews.has(file)) previews.set(file, URL.createObjectURL(file));
      const picture = document.createElement('img');
      picture.src = previews.get(file) ?? '';
      picture.alt = '';
      thumb.append(picture);
    } else {
      thumb.append(fileIcon.content.cloneNode(true));
    }

    const name = document.createElement('span');
    name.className = 'admin-file-drop__name';
    name.textContent = file.name;
    name.title = file.name;
    const weight = document.createElement('span');
    weight.className = 'admin-file-drop__size';
    weight.textContent = size(file.size);

    const remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'admin-file-drop__remove';
    remove.setAttribute('aria-label', removeLabel.replace('%s', file.name));
    remove.append(removeIcon.content.cloneNode(true));
    remove.addEventListener('click', () => {
      files = files.filter(other => other !== file);
      forget(file);
      sync();
    });

    item.append(thumb, name, weight, remove);
    return item;
  };

  const sync = () => {
    const transfer = new DataTransfer();
    files.forEach(file => transfer.items.add(file));
    input.files = transfer.files;
    list.replaceChildren(...files.map(tile), more);
    list.hidden = files.length === 0;
    empty.hidden = files.length > 0;
    zone.classList.toggle('admin-file-drop__zone--filled', files.length > 0);
  };

  const add = (chosen: Iterable<File>) => {
    const kind = [...chosen].filter(file => accepted(file, input.accept));
    // A file larger than the server takes is turned away now, not after the form is sent.
    const tooLarge = maxSize > 0 ? kind.filter(file => file.size > maxSize) : [];
    status.textContent = tooLarge.map(file => (root.dataset.tooLargeLabel ?? '%s').replace('%s', file.name)).join(' ');
    const fitting = kind.filter(file => !tooLarge.includes(file));
    if (fitting.length === 0) return;
    if (!input.multiple) files.forEach(forget);
    files = input.multiple ? [...files, ...fitting] : fitting.slice(0, 1);
    sync();
  };

  // The picker replaces the list of the field with what was picked in it; the script keeps the
  // files chosen before and adds these to them.
  input.addEventListener('change', () => add(input.files ?? []));
  root.querySelectorAll<HTMLButtonElement>('[data-file-drop-browse]').forEach(button => button.addEventListener('click', () => input.click()));
  zone.addEventListener('click', event => {
    if (event.target instanceof Element && event.target.closest(INTERACTIVE)) return;
    input.click();
  });

  // The counter keeps the mark while the pointer crosses the tiles inside the zone.
  let depth = 0;
  const mark = (on: boolean) => zone.classList.toggle('admin-file-drop__zone--over', on);
  zone.addEventListener('dragenter', event => { event.preventDefault(); depth++; mark(true); });
  zone.addEventListener('dragover', event => { event.preventDefault(); mark(true); });
  zone.addEventListener('dragleave', () => { depth = Math.max(0, depth - 1); if (depth === 0) mark(false); });
  zone.addEventListener('drop', event => {
    event.preventDefault();
    depth = 0;
    mark(false);
    if (event.dataTransfer) add(event.dataTransfer.files);
  });
}
