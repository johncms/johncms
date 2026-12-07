/**
 * Load admin record details into a Bootstrap offcanvas while keeping the list in place.
 *
 * Links use data-admin-offcanvas and fall back to their regular page when this script is absent.
 * The controller answers XHR requests with the offcanvas contents alone.
 */
import { Offcanvas } from 'bootstrap';
import { required } from './dom';

const panels = document.querySelectorAll<HTMLElement>('[data-admin-offcanvas-panel]');

panels.forEach(function (panel) {
  const loading = required(document, 'template[data-admin-offcanvas-loading-template]', HTMLTemplateElement);
  const offcanvas = Offcanvas.getOrCreateInstance(panel);
  let pending: AbortController | null = null;

  async function open(url: string, trigger: HTMLElement): Promise<void> {
    if (pending) {
      pending.abort();
    }

    const request = new AbortController();
    pending = request;
    panel.replaceChildren(loading.content.cloneNode(true));
    panels.forEach(function (other) {
      if (other !== panel) {
        Offcanvas.getInstance(other)?.hide();
      }
    });
    offcanvas.show(trigger);

    try {
      const response = await fetch(url, {
        headers: {'X-Requested-With': 'XMLHttpRequest'},
        credentials: 'same-origin',
        cache: 'no-store',
        signal: request.signal,
      });

      if (!response.ok) {
        throw new Error('The offcanvas answered ' + response.status);
      }

      if (new URL(response.url).pathname !== new URL(url, location.href).pathname) {
        window.location.assign(response.url);
        return;
      }

      panel.innerHTML = await response.text();
      panel.dispatchEvent(new CustomEvent('admin:offcanvas-loaded', {bubbles: true}));
    } catch (error) {
      if (!(error instanceof DOMException && error.name === 'AbortError')) {
        window.location.assign(url);
      }
    } finally {
      if (pending === request) {
        pending = null;
      }
    }
  }

  document.addEventListener('click', function (event) {
    const trigger = (event.target as Element).closest('a');
    const navigation = trigger && panel.contains(trigger)
      && panel.dataset.adminOffcanvasNavigation === new URL(trigger.href).pathname;
    const target = trigger?.dataset.adminOffcanvasTarget;
    const opensPanel = trigger?.hasAttribute('data-admin-offcanvas')
      && (target ? target === panel.id : panel === panels[0]);

    if (!trigger || (!navigation && !opensPanel) || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey
      || trigger.target || trigger.hasAttribute('download')) {
      return;
    }

    event.preventDefault();
    open(trigger.href, trigger);
  });

  panel.addEventListener('hidden.bs.offcanvas', function () {
    if (pending) {
      pending.abort();
      pending = null;
    }

    panel.replaceChildren();
  });
});
