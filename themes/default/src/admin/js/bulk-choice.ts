/**
 * The number of the chosen pictures in the bar of a plain form (the avatars of a set, the smilies
 * of a category). The bar comes up and hides by the styles (.admin-bulk-choice), and its buttons
 * post the form themselves; a live list has a script of its own, bulk-selection.ts.
 */

document.querySelectorAll<HTMLFormElement>('form[data-bulk-choice]').forEach(form => {
  const count = form.querySelector('[data-count-label]');
  if (!(count instanceof HTMLElement)) return;

  const template = count.dataset.countLabel ?? '';
  const refresh = () => {
    count.textContent = template.replace('%d', String(form.querySelectorAll('input[name="ids[]"]:checked').length));
  };

  form.addEventListener('change', refresh);
  // The event comes before the boxes are cleared.
  form.addEventListener('reset', () => { setTimeout(refresh); });
  // The browser restores the boxes of a page it returns to.
  window.addEventListener('pageshow', refresh);
  refresh();
});
