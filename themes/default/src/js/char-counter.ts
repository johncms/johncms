// How much of its limit a field holds: [data-char-counter] names the field by its id, and the limit
// is the maxlength of the field. Without the script the page names the limit alone.
for (const counter of document.querySelectorAll<HTMLElement>('[data-char-counter]')) {
  const field = document.getElementById(counter.dataset.charCounter ?? '');
  if (!(field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement) || field.maxLength < 0) continue;

  const count = () => {
    counter.textContent = field.value.length + ' / ' + field.maxLength;
  };
  field.addEventListener('input', count);
  count();
}
