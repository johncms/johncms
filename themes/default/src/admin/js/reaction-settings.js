/**
 * The set of reactions on their page of the settings (admin::reaction-settings): smilies are added
 * from the grid, moved and removed in place; the form posts the hidden fields in their order.
 */
document.querySelectorAll('[data-reaction-set]').forEach(root => {
  const list = root.querySelector('[data-reaction-chosen]');
  const template = root.querySelector('template[data-reaction-template]');
  const empty = root.querySelector('[data-reaction-empty]');
  const status = root.querySelector('[data-reaction-status]');
  const search = root.querySelector('input[data-reaction-search]');
  const offers = [...root.querySelectorAll('button[data-reaction-add]')];
  const limit = Number(root.dataset.limit);
  const rows = () => [...list.querySelectorAll('[data-reaction-row]')];

  const refresh = () => {
    const entries = rows();
    const chosen = new Set(entries.map(row => row.dataset.code));
    entries.forEach((row, index) => {
      row.querySelector('button[data-reaction-op="up"]').disabled = index === 0;
      row.querySelector('button[data-reaction-op="down"]').disabled = index === entries.length - 1;
    });
    for (const offer of offers) {
      offer.disabled = chosen.has(offer.dataset.reactionAdd) || entries.length >= limit;
      offer.setAttribute('aria-pressed', chosen.has(offer.dataset.reactionAdd) ? 'true' : 'false');
    }
    empty.hidden = entries.length > 0;
  };
  refresh();

  root.addEventListener('click', event => {
    const add = /** @type {Element} */ (event.target).closest('button[data-reaction-add]');
    if (add && !add.disabled) {
      const row = /** @type {HTMLElement} */ (template.content.firstElementChild.cloneNode(true));
      row.dataset.code = add.dataset.reactionAdd;
      row.querySelector('input').value = add.dataset.reactionAdd;
      row.querySelector('img').src = add.dataset.picture;
      row.querySelector('code').textContent = add.dataset.reactionAdd;
      list.append(row);
      status.textContent = add.dataset.reactionAdd;
      refresh();
      return;
    }

    const button = /** @type {Element} */ (event.target).closest('button[data-reaction-op]');
    if (!button || button.disabled) return;
    const row = button.closest('[data-reaction-row]');
    const operation = button.dataset.reactionOp;
    if (operation === 'remove') {
      const next = row.nextElementSibling ?? row.previousElementSibling;
      row.remove();
      refresh();
      (next?.querySelector('[data-reaction-op="remove"]') ?? search).focus();
      return;
    }
    if (operation === 'up') row.previousElementSibling?.before(row);
    if (operation === 'down') row.nextElementSibling?.after(row);
    refresh();
    // The button that moved keeps the focus, unless it can go no further that way.
    (button.disabled ? row.querySelector('[data-reaction-op]:not(:disabled)') : button).focus();
  });

  search.addEventListener('input', () => {
    const query = search.value.trim().toLowerCase();
    for (const offer of offers) offer.hidden = query !== '' && !offer.dataset.reactionAdd.toLowerCase().includes(query);
  });
  // Enter in the search adds nothing and sends nothing.
  search.addEventListener('keydown', event => {
    if (event.key === 'Enter') event.preventDefault();
  });
});
