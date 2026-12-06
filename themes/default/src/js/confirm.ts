/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

import { Modal } from 'bootstrap';
import { required } from './dom';

/**
 * Asking before an action, in the dialog of the page (components/confirm-dialog.twig) instead of
 * the window of the browser.
 *
 *     <form method="post" action="…" data-confirm="Delete this comment?" data-confirm-button="Delete">
 *
 *     import { confirmAction } from './confirm';
 *     if (await confirmAction({title: '…', button: '…'})) { … }
 *
 * The form is held back while the dialog is open and sent again, with the same button, once the
 * answer is yes. The answer travels with it as the confirmed field: a route that removes something
 * takes RequireConfirmationMiddleware, which refuses a form without it, so a page whose script did
 * not run cannot delete anything. The field stays in the form until the next question, so a list
 * that falls back to sending the form natively still carries it. The question is asked while the submit event goes down, so it comes before any
 * other handler of the form: a live list sends only a form that was let through. The cancel
 * button has the focus, so Enter does not go ahead by mistake; the focus goes back to the button
 * that asked once the dialog closes.
 *
 * A question that needs an answer beyond yes, the period to clear for instance, names a <template>
 * with the fields: data-confirm-fields="<id of the template>". They are shown under the question
 * and go into the form with the answer, so without the script there is nothing to choose and
 * nothing is sent.
 *
 * A link may open the dialog of a form that stands elsewhere on the page:
 *
 *     <a href="/topic/1/move" data-confirm-form="topic-move">Move</a>
 *     <form method="post" action="/topic/1/move" id="topic-move" data-confirm="…" data-confirm-fields="…">
 *
 * With the script the link sends that form, so the dialog asks; without it the link opens its
 * page, where the same form stands on its own. The focus goes back to the link afterwards.
 */
const element = document.querySelector('[data-confirm-dialog]');
const approved = new WeakSet<HTMLFormElement>();
const openers = new WeakMap<HTMLFormElement, HTMLElement>();
const FIELD = 'confirmed';

export interface ConfirmQuestion {
  title: string;
  text?: string;
  button?: string;
  tone?: string;
  fields?: HTMLTemplateElement | null;
}

/** The parts of the dialog, found once it is first needed. */
interface Dialog {
  modal: Modal;
  title: HTMLElement;
  text: HTMLElement;
  fields: HTMLFormElement;
  accept: HTMLButtonElement;
  cancel: HTMLButtonElement;
}

let dialog: Dialog | null = null;

function parts(root: HTMLElement): Dialog {
  dialog ??= {
    modal: new Modal(root),
    title: required(root, '[data-confirm-title]', HTMLElement),
    text: required(root, '[data-confirm-text]', HTMLElement),
    fields: required(root, '[data-confirm-fields]', HTMLFormElement),
    accept: required(root, '[data-confirm-accept]', HTMLButtonElement),
    cancel: required(root, '[data-confirm-cancel]', HTMLButtonElement),
  };

  return dialog;
}

/** Resolves to true when the user goes ahead, to false when the dialog is closed otherwise. */
export function confirmAction({title, text = '', button = '', tone = 'danger', fields = null}: ConfirmQuestion): Promise<boolean> {
  if (!element) {
    return Promise.resolve(window.confirm(title));
  }

  const {modal, accept, cancel, fields: fieldset, ...labels} = parts(element);
  labels.title.textContent = title;
  labels.text.textContent = text;
  labels.text.hidden = text === '';
  accept.textContent = button || (element.dataset.defaultButton ?? '');
  accept.className = 'btn btn-' + (tone === 'primary' ? 'primary' : 'danger');
  fieldset.replaceChildren(...(fields ? [fields.content.cloneNode(true)] : []));
  fieldset.hidden = fields === null;

  return new Promise(resolve => {
    let answer = false;
    const onAccept = () => {
      answer = true;
      modal.hide();
    };
    const onShown = () => cancel.focus();

    // Enter in a field of the dialog goes ahead, as the button would.
    const onSubmit = (event: SubmitEvent) => {
      event.preventDefault();
      onAccept();
    };

    accept.addEventListener('click', onAccept);
    fieldset.addEventListener('submit', onSubmit);
    element.addEventListener('shown.bs.modal', onShown, {once: true});
    element.addEventListener('hidden.bs.modal', () => {
      accept.removeEventListener('click', onAccept);
      fieldset.removeEventListener('submit', onSubmit);
      resolve(answer);
    }, {once: true});
    modal.show();
  });
}

/**
 * Show a server-rendered form with its own submit buttons in the shared modal.
 * Each button keeps its native name/value and submits the same POST as the inline form.
 * With onSubmit the form is not sent: the callback gets its values, the button pressed included,
 * and the dialog closes.
 */
export function showActionForm(
  title: string,
  form: HTMLFormElement,
  restoreFocus: () => void,
  {text = '', onSubmit = null}: {text?: string, onSubmit?: ((data: FormData) => void) | null} = {},
): void {
  if (!element) {
    throw new Error('The page has no dialog to show the form in.');
  }

  const {modal, accept, cancel, fields, ...labels} = parts(element);
  const buttons = Array.from(form.querySelectorAll('button'));
  labels.title.textContent = title;
  labels.text.textContent = text;
  labels.text.hidden = text === '';
  fields.setAttribute('action', form.getAttribute('action') ?? '');
  fields.method = form.method;
  // Only hidden values and the buttons: the empty block would leave a gap under the question.
  const visible = Array.from(form.children).some(child => !child.matches('input[type="hidden"], button'));
  fields.replaceChildren(...form.childNodes);
  fields.hidden = !visible;
  accept.hidden = true;
  for (const button of buttons) {
    button.setAttribute('form', fields.id);
    accept.before(button);
  }

  const send = (event: SubmitEvent) => {
    event.preventDefault();
    onSubmit?.(new FormData(fields, event.submitter));
    modal.hide();
  };
  if (onSubmit) {
    fields.addEventListener('submit', send);
  }

  element.addEventListener('shown.bs.modal', () => cancel.focus(), {once: true});
  element.addEventListener('hidden.bs.modal', () => {
    fields.removeEventListener('submit', send);
    buttons.forEach(button => button.remove());
    fields.replaceChildren();
    fields.removeAttribute('action');
    fields.removeAttribute('method');
    fields.hidden = true;
    accept.hidden = false;
    restoreFocus();
  }, {once: true});
  modal.show();
}

document.addEventListener('submit', async event => {
  const form = (event.target as Element).closest('form[data-confirm]');

  if (!form) {
    return;
  }

  if (approved.has(form)) {
    approved.delete(form);
    return;
  }

  event.preventDefault();
  setAnswer(form, null);
  const submitter = event.submitter;
  const opener = submitter ?? openers.get(form);
  openers.delete(form);
  const fields = form.dataset.confirmFields ? document.getElementById(form.dataset.confirmFields) : null;
  const yes = await confirmAction({
    fields: fields instanceof HTMLTemplateElement ? fields : null,
    title: form.dataset.confirm ?? '',
    text: form.dataset.confirmText ?? '',
    button: form.dataset.confirmButton ?? '',
    tone: form.dataset.confirmTone ?? 'danger',
  });

  // Back on the button before the form is sent: a live list that replaces it then moves the focus on.
  if (opener?.isConnected) {
    opener.focus();
  }

  if (yes && form.isConnected) {
    // Asked in the window of the browser, where the page has no dialog, the answer is the yes alone.
    setAnswer(form, element ? new FormData(parts(element).fields) : new FormData());
    approved.add(form);
    form.requestSubmit(submitter?.isConnected ? submitter : null);
  }
}, true);

document.addEventListener('click', event => {
  const link = (event.target as Element).closest('a[data-confirm-form]');
  const form = link?.dataset.confirmForm ? document.getElementById(link.dataset.confirmForm) : null;

  if (!link || !(form instanceof HTMLFormElement) || !form.matches('[data-confirm]')) {
    return;
  }

  event.preventDefault();
  openers.set(form, link);
  form.requestSubmit();
});

/**
 * Puts the answer into the form — the field the server checks and the values chosen in the
 * dialog — or, given null, takes the previous one out.
 */
function setAnswer(form: HTMLFormElement, values: FormData | null): void {
  form.querySelectorAll(':scope > input[data-confirm-answer]').forEach(input => input.remove());

  if (values === null) {
    return;
  }

  values.set(FIELD, '1');

  for (const [name, value] of values) {
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = name;
    input.value = String(value);
    input.dataset.confirmAnswer = '';
    form.append(input);
  }
}
