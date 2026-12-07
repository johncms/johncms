import { Offcanvas } from 'bootstrap';
import { required } from './dom';
import { toast } from './toast';

function enableCopy(container: ParentNode): void {
    const button = container.querySelector<HTMLElement>('[data-copy-ip]');
    if (!button || typeof navigator.clipboard?.writeText !== 'function') return;

    button.hidden = false;
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(button.dataset.copyIp ?? '');
            toast(button.dataset.copySuccess ?? '');
        } catch {
            toast(button.dataset.copyError ?? '', {type: 'error'});
        }
    });
}

enableCopy(document);

const panel = document.querySelector('[data-site-ip-details-panel]');

if (panel) {
    setUpPanel(panel);
}

function setUpPanel(panel: Element): void {
    const offcanvas = Offcanvas.getOrCreateInstance(panel);
    const body = required(panel, '.offcanvas-body', HTMLElement);
    const loading = required(document, 'template[data-site-ip-details-loading]', HTMLTemplateElement);
    const error = required(document, 'template[data-site-ip-details-error]', HTMLTemplateElement);
    let pending: AbortController | null = null;
    let trigger: HTMLAnchorElement | null = null;

    document.addEventListener('click', async event => {
        const link = (event.target as Element).closest('a[data-site-ip-details-open]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target) {
            return;
        }

        event.preventDefault();
        pending?.abort();
        const request = new AbortController();
        pending = request;
        trigger = link;
        body.replaceChildren(loading.content.cloneNode(true));
        body.setAttribute('aria-busy', 'true');
        offcanvas.show(link);

        try {
            const response = await fetch(link.href, {
                headers: {'X-Requested-With': 'XMLHttpRequest'},
                credentials: 'same-origin',
                cache: 'no-store',
                signal: request.signal,
            });
            if (!response.ok) {
                throw new Error('IP details responded with HTTP ' + response.status);
            }

            const html = await response.text();
            if (pending !== request) return;

            const content = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-site-ip-details-content]');
            if (!content) {
                throw new Error('The IP details are missing.');
            }

            body.replaceChildren(content);
            enableCopy(content);
            body.scrollTop = 0;
        } catch {
            if (pending !== request) return;

            body.replaceChildren(error.content.cloneNode(true));
            required(body, 'a', HTMLAnchorElement).href = link.href;
        } finally {
            if (pending === request) {
                pending = null;
                body.removeAttribute('aria-busy');
            }
        }
    });

    panel.addEventListener('hide.bs.offcanvas', () => {
        pending?.abort();
        pending = null;
    });
    panel.addEventListener('hidden.bs.offcanvas', () => {
        body.replaceChildren();
        body.removeAttribute('aria-busy');
        trigger?.focus();
        trigger = null;
    });
}
