/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

import { required } from './dom';

/**
 * The page that finishes the update of the site (admin::system-update). The button starts the
 * work in a request of its own, and the script asks the server whether it still goes on: the
 * request may be cut off by the web server long before the work is over. The result is rendered
 * by the server, so at the end the page is simply opened again.
 */
const INTERVAL = 3000;

const root = document.querySelector<HTMLElement>('[data-system-update]');

if (root) {
  follow(root);
}

function follow(page: HTMLElement): void {
  const progress = required(page, '[data-system-update-progress]', HTMLElement);
  const idle = page.querySelector<HTMLElement>('[data-system-update-idle]');
  const form = page.querySelector<HTMLFormElement>('[data-system-update-form]');

  // Before the request is answered, "not running" may only mean that it has not begun yet.
  let answered = true;
  let seenRunning = false;

  async function ask(): Promise<void> {
    if (await isOver()) {
      window.location.reload();
      return;
    }

    setTimeout(ask, INTERVAL);
  }

  async function isOver(): Promise<boolean> {
    try {
      const response = await fetch(page.dataset.statusUrl ?? '', {headers: {'X-Requested-With': 'XMLHttpRequest'}});

      // Signed out meanwhile: the page itself knows where to send the visitor.
      if (response.redirected || response.status === 401 || response.status === 403) {
        return true;
      }

      // The site may answer with an error while its database is changing.
      if (!response.ok) {
        return false;
      }

      const {running} = await response.json() as {running: boolean};
      seenRunning ||= running;

      return !running && (answered || seenRunning);
    } catch {
      return false;
    }
  }

  form?.addEventListener('submit', function (event) {
    event.preventDefault();

    answered = false;
    progress.hidden = false;
    if (idle) {
      // The layout class of the block outweighs the attribute.
      idle.classList.replace('d-flex', 'd-none');
    }

    fetch(form.action, {
      method: 'POST',
      body: new FormData(form),
      headers: {'X-Requested-With': 'XMLHttpRequest'},
      redirect: 'manual',
    }).catch(() => undefined).finally(() => {
      answered = true;
    });

    setTimeout(ask, INTERVAL);
  });

  if (page.hasAttribute('data-running')) {
    setTimeout(ask, INTERVAL);
  }
}
