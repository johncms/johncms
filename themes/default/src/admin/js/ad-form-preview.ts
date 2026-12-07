/**
 * The form of an advertising link: the color picker follows the hex field and back, and the
 * preview shows the first title with the chosen color and style.
 */
import { required } from './dom';

document.querySelectorAll('[data-ad-form]').forEach(function (form) {
  const name = required(form, 'input[data-ad-name]', HTMLInputElement);
  const color = required(form, 'input[data-ad-color]', HTMLInputElement);
  const picker = required(form, 'input[data-ad-color-picker]', HTMLInputElement);
  const preview = required(form, '[data-ad-preview]', HTMLElement);
  const styles = form.querySelectorAll('input[data-ad-style]');
  const hex = /^[\da-f]{6}$/i;
  const classes: Record<string, string> = {bold: 'fw-bold', italic: 'fst-italic', underline: 'text-decoration-underline'};

  function update() {
    const title = name.value.split('|').map(part => part.trim()).find(part => part !== '');
    const value = color.value.trim().replace(/^#/, '');

    preview.textContent = title || (preview.dataset.empty ?? '');
    preview.style.color = hex.test(value) ? '#' + value : '';

    if (hex.test(value)) {
      picker.value = '#' + value.toLowerCase();
    }

    styles.forEach(function (style) {
      const className = classes[style.dataset.adStyle ?? ''];
      if (className) preview.classList.toggle(className, style.checked);
    });
  }

  picker.hidden = false;
  picker.addEventListener('input', function () {
    color.value = picker.value.slice(1).toUpperCase();
    update();
  });

  [name, color, ...styles].forEach(function (field) {
    field.addEventListener('input', update);
    field.addEventListener('change', update);
  });

  update();
});
