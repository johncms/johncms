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
 * The dialogs of the panel: a link with data-admin-modal opens its address in the modal of the
 * layout (#admin-modal) instead of going there.
 *
 *     <a href="/admin/users/7/delete" data-admin-modal>Delete</a>
 *
 * The address is asked for with X-Requested-With, and the controller answers with the dialog
 * alone — the .modal-content of components/ui/dialog.twig. A form in it posts as any form does,
 * and the page that answers replaces this one. Without the script, or when the request fails,
 * the link leads to the same dialog shown as a page.
 *
 * A form, or the button that submits it, with data-admin-modal posts the same way and opens the
 * answer in the modal: a confirmation that needs what was chosen on the page.
 */
const element = document.getElementById('admin-modal');

if (element) {
  const dialog = required(element, '.modal-dialog', HTMLElement);
  const loading = required(element, 'template[data-admin-modal-loading]', HTMLTemplateElement);
  const modal = Modal.getOrCreateInstance(element);
  let pending: AbortController | null = null;

  async function open(url: string, trigger: HTMLElement, init: RequestInit = {}, fallback = () => window.location.assign(url)): Promise<void> {
    if (pending) {
      pending.abort();
    }

    const request = new AbortController();
    pending = request;
    dialog.replaceChildren(loading.content.cloneNode(true));
    modal.show(trigger);

    try {
      const response = await fetch(url, {
        headers: {'X-Requested-With': 'XMLHttpRequest'},
        credentials: 'same-origin',
        cache: 'no-store',
        signal: request.signal,
        ...init,
      });

      if (!response.ok) {
        throw new Error('The dialog answered ' + response.status);
      }

      dialog.innerHTML = await response.text();
      // A dialog that asks to delete something gives the focus to nothing in particular, so that
      // Enter does not confirm it; one with a field to fill names it with autofocus.
      dialog.querySelector<HTMLElement>('[autofocus]')?.focus();
    } catch (error) {
      if (!(error instanceof DOMException && error.name === 'AbortError')) {
        fallback();
      }
    } finally {
      if (pending === request) {
        pending = null;
      }
    }
  }

  document.addEventListener('click', function (event) {
    const trigger = (event.target as Element).closest<HTMLElement>('[data-admin-modal]');

    // A form, or the button that sends one, posts through the submit event below: taken as a
    // link here, it would ask for the page itself and never send the form.
    if (trigger instanceof HTMLFormElement || isSubmitButton(trigger)) {
      return;
    }

    if (!trigger || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
      return;
    }

    event.preventDefault();
    open(trigger.getAttribute('href') ?? trigger.dataset.adminModal ?? '', trigger);
  });

  function isSubmitButton(element: Element | null): boolean {
    return (element instanceof HTMLButtonElement || element instanceof HTMLInputElement)
      && element.form !== null && element.type === 'submit';
  }

  document.addEventListener('submit', function (event) {
    const form = (event.target as HTMLFormElement);
    const submitter = (event.submitter as HTMLButtonElement | HTMLInputElement | null);

    if (!form.hasAttribute('data-admin-modal') && !submitter?.hasAttribute('data-admin-modal')) {
      return;
    }

    event.preventDefault();
    const body = new FormData(form, submitter);
    form.removeAttribute('data-admin-modal');
    open(submitter?.getAttribute('formaction') || form.action, submitter ?? form, {method: 'POST', body}, function () {
      // The page answers the same post: carry the button that was pressed, which a plain submit loses.
      if (submitter?.name) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = submitter.name;
        input.value = submitter.value;
        form.append(input);
      }
      HTMLFormElement.prototype.submit.call(form);
    });
  });

  element.addEventListener('hidden.bs.modal', function () {
    if (pending) {
      pending.abort();
    }

    dialog.replaceChildren();
  });
}
