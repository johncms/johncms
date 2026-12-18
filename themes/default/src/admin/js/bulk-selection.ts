/**
 * The selection of a live list of the panel (the items of a collection, the files of the
 * downloads): a box in the head selects the page, a bar at the foot of the list says how many are
 * chosen and offers what can be done to them. The choice survives a search, a filter and another
 * page of the live list, and is sent with the records that are not shown at the moment.
 *
 * The boxes of a row belong to the form of the bulk actions (form="<its id>"), whatever the id of
 * that form is. A click on a row outside its links, buttons and fields ticks its box as well, as a
 * file manager does; the title of a row is a link of its own for opening it. Without the script the
 * form above the table does the same for one page.
 */
import { required } from './dom';

/** What a click on a row leaves to itself instead of ticking the box of the row. */
const INTERACTIVE = 'a, button, input, select, textarea, label, summary, [role="button"], .dropdown, .dropdown-menu';

document.querySelectorAll('[data-live-list]').forEach(root => {
  const bar = root.querySelector<HTMLElement>('[data-bulk-bar]');
  if (!bar) return;
  setUpSelection(root, bar);
});

function setUpSelection(root: Element, bar: HTMLElement): void {
  const selected = new Set<string>();
  const limit = Number(bar.dataset.limit);
  const count = required(bar, '[data-bulk-count]', HTMLElement);
  const limitMessage = required(bar, '[data-bulk-limit]', HTMLElement);
  const form = () => root.querySelector<HTMLFormElement>('form[data-bulk-form]');
  const boxes = () => {
    const id = form()?.id;
    return id ? [...root.querySelectorAll<HTMLInputElement>(`input[name="ids[]"][form="${CSS.escape(id)}"]`)] : [];
  };
  const label = (template: string | undefined, value: number) => (template ?? '').replace('%d', String(value));

  const refresh = () => {
    const shown = boxes();
    shown.forEach(box => { box.checked = selected.has(box.value); box.closest('tr')?.classList.toggle('table-active', box.checked); });
    const all = root.querySelector<HTMLInputElement>('input[data-bulk-all]');
    if (all) {
      const chosen = shown.filter(box => box.checked).length;
      all.hidden = shown.length === 0;
      all.checked = shown.length > 0 && chosen === shown.length;
      all.indeterminate = chosen > 0 && chosen < shown.length;
      required(root, '[data-bulk-all-label]', HTMLElement).hidden = true;
    }
    const hidden = [...selected].filter(id => !shown.some(box => box.value === id)).length;
    count.textContent = label(bar.dataset.countLabel, selected.size) + (hidden ? ` (${label(bar.dataset.hiddenLabel, hidden)})` : '');
    const over = selected.size > limit;
    limitMessage.hidden = !over;
    limitMessage.textContent = label(bar.dataset.limitLabel, limit);
    bar.querySelectorAll<HTMLButtonElement>('[data-bulk-action], .dropdown-toggle').forEach(button => { button.disabled = over; });
    bar.hidden = selected.size === 0;
    // The form keeps its fields for the bar; .d-flex on it outweighs the hidden attribute.
    form()?.classList.add('d-none');
  };

  root.addEventListener('change', event => {
    const target = event.target;
    if (!(target instanceof HTMLInputElement)) return;
    if (target.matches('[data-bulk-all]')) {
      boxes().forEach(box => (target.checked ? selected.add(box.value) : selected.delete(box.value)));
    } else if (target.matches('input[name="ids[]"]')) {
      if (target.checked) selected.add(target.value);
      else selected.delete(target.value);
    } else {
      return;
    }
    refresh();
  });

  bar.addEventListener('click', event => {
    if (!(event.target instanceof Element)) return;
    if (event.target.closest('[data-bulk-clear]')) {
      selected.clear();
      refresh();
      return;
    }
    const button = event.target.closest<HTMLButtonElement>('button[data-bulk-action]');
    const target = form();
    if (!button || button.disabled || !target) return;
    const action = target.elements.namedItem('bulk_action');
    if (action instanceof HTMLSelectElement || action instanceof HTMLInputElement) action.value = button.dataset.bulkAction ?? '';
    const section = target.elements.namedItem('target_section');
    if (section instanceof HTMLSelectElement || section instanceof HTMLInputElement) section.value = button.dataset.bulkTarget ?? '0';
    target.querySelectorAll('[data-bulk-carried]').forEach(input => input.remove());
    const shown = new Set(boxes().map(box => box.value));
    for (const id of selected) {
      if (shown.has(id)) continue;
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'ids[]';
      input.value = id;
      input.setAttribute('data-bulk-carried', '');
      target.append(input);
    }
    target.setAttribute('data-admin-modal', '');
    target.requestSubmit();
  });

  root.classList.add('admin-bulk-rows');
  root.addEventListener('click', event => {
    if (!(event.target instanceof Element) || event.target.closest(INTERACTIVE)) return;
    // Text picked out with the mouse is a reason to click too, and not a choice.
    if (String(window.getSelection() ?? '') !== '') return;
    const id = form()?.id;
    const box = id ? event.target.closest('tr')?.querySelector<HTMLInputElement>(`input[name="ids[]"][form="${CSS.escape(id)}"]`) : null;
    if (!box) return;
    box.checked = !box.checked;
    box.dispatchEvent(new Event('change', { bubbles: true }));
  });

  root.addEventListener('live-list:update', refresh);
  refresh();
}
