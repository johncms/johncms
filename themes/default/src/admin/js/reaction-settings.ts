/**
 * The set of reactions on their page of the settings (admin::reaction-settings): smilies are added
 * from the grid, moved and removed in place; the form posts the hidden fields in their order.
 */
import { required } from './dom';

document.querySelectorAll<HTMLElement>('[data-reaction-set]').forEach(root => {
  const list = required(root, '[data-reaction-chosen]', HTMLElement);
  const template = required(root, 'template[data-reaction-template]', HTMLTemplateElement);
  const empty = required(root, '[data-reaction-empty]', HTMLElement);
  const status = required(root, '[data-reaction-status]', HTMLElement);
  const search = required(root, 'input[data-reaction-search]', HTMLInputElement);
  const offers = [...root.querySelectorAll('button[data-reaction-add]')];
  const limit = Number(root.dataset.limit);
  const rows = () => [...list.querySelectorAll<HTMLElement>('[data-reaction-row]')];

  const refresh = () => {
    const entries = rows();
    const chosen = new Set(entries.map(row => row.dataset.code));
    entries.forEach((row, index) => {
      required(row, 'button[data-reaction-op="up"]', HTMLButtonElement).disabled = index === 0;
      required(row, 'button[data-reaction-op="down"]', HTMLButtonElement).disabled = index === entries.length - 1;
    });
    for (const offer of offers) {
      const code = offer.dataset.reactionAdd ?? '';
      offer.disabled = chosen.has(code) || entries.length >= limit;
      offer.setAttribute('aria-pressed', chosen.has(code) ? 'true' : 'false');
    }
    empty.hidden = entries.length > 0;
  };
  refresh();

  root.addEventListener('click', event => {
    const add = (event.target as Element).closest('button[data-reaction-add]');
    if (add && !add.disabled) {
      const code = add.dataset.reactionAdd ?? '';
      const row = required(template.content, '[data-reaction-row]', HTMLElement).cloneNode(true) as HTMLElement;
      row.dataset.code = code;
      required(row, 'input', HTMLInputElement).value = code;
      required(row, 'img', HTMLImageElement).src = add.dataset.picture ?? '';
      required(row, 'code', HTMLElement).textContent = code;
      list.append(row);
      status.textContent = code;
      refresh();
      return;
    }

    const button = (event.target as Element).closest('button[data-reaction-op]');
    const row = button?.closest('[data-reaction-row]');
    if (!button || !row || button.disabled) return;
    const operation = button.dataset.reactionOp;
    if (operation === 'remove') {
      const next = row.nextElementSibling ?? row.previousElementSibling;
      row.remove();
      refresh();
      (next?.querySelector<HTMLElement>('[data-reaction-op="remove"]') ?? search).focus();
      return;
    }
    if (operation === 'up') row.previousElementSibling?.before(row);
    if (operation === 'down') row.nextElementSibling?.after(row);
    refresh();
    // The button that moved keeps the focus, unless it can go no further that way.
    (button.disabled ? row.querySelector<HTMLElement>('[data-reaction-op]:not(:disabled)') : button)?.focus();
  });

  search.addEventListener('input', () => {
    const query = search.value.trim().toLowerCase();
    for (const offer of offers) offer.hidden = query !== '' && !(offer.dataset.reactionAdd ?? '').toLowerCase().includes(query);
  });
  // Enter in the search adds nothing and sends nothing.
  search.addEventListener('keydown', event => {
    if (event.key === 'Enter') event.preventDefault();
  });
});
