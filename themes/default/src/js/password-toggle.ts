/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

/**
 * A button that shows the password typed into the field it controls, and hides it again.
 *
 *     <input type="password" id="password">
 *     <button type="button" data-password-toggle hidden aria-controls="password" aria-pressed="false"
 *             data-label-show="Show password" data-label-hide="Hide password">
 *
 * The button comes hidden: without the script it would do nothing. The field keeps the focus and
 * the caret where they were.
 */
document.querySelectorAll('[data-password-toggle]').forEach(button => {
  const field = document.getElementById(button.getAttribute('aria-controls') ?? '');
  if (!(field instanceof HTMLInputElement)) {
    return;
  }

  button.hidden = false;
  button.addEventListener('click', () => {
    const shown = field.type === 'password';
    const label = (shown ? button.dataset.labelHide : button.dataset.labelShow) ?? '';
    field.type = shown ? 'text' : 'password';
    button.setAttribute('aria-pressed', String(shown));
    button.setAttribute('aria-label', label);
    button.title = label;
  });
});
