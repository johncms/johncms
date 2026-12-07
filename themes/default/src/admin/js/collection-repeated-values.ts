import { initializeAdminEditors, labelAdminEditors, removeAdminEditors, focusAdminEditor } from './editor';
import { required } from './dom';

/** The rows of a multiple value: add, move and remove them in place; the form posts what is left. */
document.querySelectorAll<HTMLElement>('[data-collection-repeat]').forEach(setUpRows);

function setUpRows(root: HTMLElement): void {
  const list = required(root, '[data-repeat-rows]', HTMLElement);
  const template = required(root, 'template[data-repeat-template]', HTMLTemplateElement);
  const status = required(root, '[data-repeat-status]', HTMLElement);
  const add = required(root, 'button[data-repeat-op="add"]', HTMLButtonElement);
  const legend = root.querySelector('legend');
  const limit = () => Number(root.dataset.limit);
  let serial = 0;
  let busy = false;
  const rows = () => [...list.children].filter((row): row is HTMLElement => row instanceof HTMLElement && row.matches('[data-repeat-row]'));
  const refresh = () => {
    const entries = rows();
    entries.forEach((row, index) => {
      row.querySelectorAll('[data-repeat-number]').forEach(number => { number.textContent = String(index + 1); });
      labelAdminEditors(row, `${(legend?.textContent ?? '').trim()} ${index + 1}`);
      row.querySelectorAll<HTMLElement>('[data-file-widget]').forEach(widget => { widget.dataset.index = String(index); });
      row.querySelectorAll<HTMLButtonElement>('button[data-repeat-op]').forEach(button => {
        const operation = button.dataset.repeatOp;
        button.value = `${root.dataset.key}:${operation}:${index}`;
        button.disabled = (operation === 'up' && index === 0) || (operation === 'down' && index === entries.length - 1);
      });
    });
    add.disabled = entries.length >= limit();
    root.dispatchEvent(new CustomEvent('collection:values-changed', {bubbles: true}));
  };
  refresh();
  root.addEventListener('collection:refresh', refresh);

  const addRow = () => {
    if (rows().length >= limit()) {
      status.textContent = root.dataset.limitMessage ?? '';
      return false;
    }
    const fragment = template.content.cloneNode(true) as DocumentFragment;
    const next = required(fragment, '[data-repeat-row]', HTMLElement);
    const token = `new${++serial}`;
    next.querySelectorAll('[id], [for], [aria-describedby]').forEach(element => {
      for (const attribute of ['id', 'for', 'aria-describedby']) {
        const value = element.getAttribute(attribute);
        if (value !== null) element.setAttribute(attribute, value.replaceAll('__INDEX__', token));
      }
    });
    list.append(fragment);
    refresh();
    next.querySelector<HTMLElement>('textarea, input, select')?.focus();
    initializeAdminEditors(next).then(() => {
      if (next.isConnected && (document.activeElement === document.body || next.contains(document.activeElement))) focusAdminEditor(next);
    });
    return true;
  };

  const removeRow = async (row: HTMLElement) => {
    const pendingFile = row.querySelector('[data-file-widget][aria-busy="true"]');
    if (pendingFile) {
      status.textContent = pendingFile.closest<HTMLElement>('[data-file-field]')?.dataset.uploading ?? '';
      return false;
    }
    const index = rows().indexOf(row);
    if (!await removeAdminEditors(row)) return false;
    row.remove();
    refresh();
    const focus = rows()[index] ?? rows()[index - 1];
    if (!focus || !focusAdminEditor(focus)) (focus?.querySelector<HTMLElement>('textarea:not([hidden]), input, select') ?? add).focus();
    return true;
  };

  root.addEventListener('click', async event => {
    const button = event.target instanceof Element ? event.target.closest<HTMLButtonElement>('button[data-repeat-op]') : null;
    if (!button || button.closest('[data-collection-repeat]') !== root) return;
    event.preventDefault();
    if (busy || button.disabled) return;
    busy = true;
    const operation = button.dataset.repeatOp;
    const row = button.closest<HTMLElement>('[data-repeat-row]');
    try {
      if (operation === 'add') {
        if (!addRow()) return;
      } else if (!row) {
        return;
      } else if (operation === 'remove') {
        if (!await removeRow(row)) return;
      } else if (operation === 'up') {
        if (row.previousElementSibling) list.insertBefore(row, row.previousElementSibling);
        refresh();
        button.focus();
      } else if (operation === 'down') {
        if (row.nextElementSibling) list.insertBefore(row.nextElementSibling, row);
        refresh();
        button.focus();
      }
      status.textContent = root.dataset.changedMessage ?? '';
    } catch (error) {
      status.textContent = root.dataset.errorMessage ?? '';
      console.error('Could not change a repeated collection value.', error);
    } finally {
      busy = false;
    }
  });
}
