import { toast } from './toast';

/**
 * The date of a message as its lasting link (components/message-link.twig): a plain click copies
 * the link instead of following it. A click with a key held or another button opens it as any
 * link does, and a browser that cannot write to the clipboard keeps following it.
 *
 * Listened to on the document, so the messages a live list brings in are covered as well.
 */
if (typeof navigator.clipboard?.writeText === 'function') {
  document.addEventListener('click', event => {
    if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    const link = event.target instanceof Element ? event.target.closest<HTMLAnchorElement>('a[data-message-link]') : null;
    if (!link) return;
    event.preventDefault();
    navigator.clipboard.writeText(link.href).then(
      () => toast(link.dataset.copied),
      error => {
        console.error('Could not copy the link.', error);
        toast(link.dataset.copyError, {type: 'error'});
      },
    );
  });
}
