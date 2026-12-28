/**
 * The choice of pictures in a plain form (the avatars of a set, the smilies of a category): their
 * number in the bar and the box that ticks the whole page. The bar comes up and hides by the styles
 * (.admin-bulk-choice), and its buttons post the form themselves; a live list has a script of its
 * own, bulk-selection.ts.
 */
import { required } from './dom';

document.querySelectorAll<HTMLFormElement>('form[data-bulk-choice]').forEach(form => {
  const boxes = [...form.querySelectorAll<HTMLInputElement>('input[name="ids[]"]')];
  if (boxes.length === 0) return;

  const count = required(form, '[data-count-label]', HTMLElement);
  const allRow = required(form, '[data-choice-all]', HTMLElement);
  const all = required(allRow, 'input', HTMLInputElement);
  const template = count.dataset.countLabel ?? '';

  const refresh = () => {
    const chosen = boxes.filter(box => box.checked).length;
    count.textContent = template.replace('%d', String(chosen));
    all.checked = chosen === boxes.length;
    all.indeterminate = chosen > 0 && chosen < boxes.length;
  };

  form.addEventListener('change', event => {
    if (event.target === all) boxes.forEach(box => { box.checked = all.checked; });
    refresh();
  });
  // The event comes before the boxes are cleared.
  form.addEventListener('reset', () => { setTimeout(refresh); });
  // The browser restores the boxes of a page it returns to.
  window.addEventListener('pageshow', refresh);
  allRow.hidden = false;
  refresh();
});
