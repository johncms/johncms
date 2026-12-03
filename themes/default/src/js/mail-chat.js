import { showActionForm } from './confirm';

const root = document.querySelector('[data-mail-chat]');
const dialogs = root.querySelector('[data-mail-dialogs]');
const messages = root.querySelector('[data-mail-messages]');
const composer = root.querySelector('#mail-latest');
const older = root.querySelector('[data-mail-older]');
const newer = root.querySelector('[data-mail-newer]');
const clear = root.querySelector('[data-mail-clear]');
const latest = root.querySelector('[data-mail-latest]');
const header = root.querySelector('.site-mail-header');
const viewport = window.visualViewport;
const params = new URLSearchParams(location.search);
const historyPage = params.has('before') || Number(params.get('from')) > 0;
const csrfToken = root.dataset.csrfToken;
let cursor = '';
let timer;
let polling = false;
let refreshPending = false;
let jumpPending = false;
let readLatestPending = params.get('read_latest') === '1';
let lastSeen = 0;
let request;

function visibleIncoming() {
    let seen = lastSeen;
    const viewportBottom = viewport ? viewport.height + viewport.offsetTop : innerHeight;
    const bottom = Math.min(viewportBottom, composer.getBoundingClientRect().top);
    const top = header.getBoundingClientRect().bottom;
    for (const message of messages.querySelectorAll('[data-incoming]')) {
        const rect = message.getBoundingClientRect();
        if (rect.bottom > top && rect.top < bottom) {
            seen = Math.max(seen, Number(message.dataset.messageId));
        }
    }

    return seen;
}

function scrollToLatest() {
    const last = messages.lastElementChild;
    if (last) {
        last.scrollIntoView({block: 'end', behavior: 'instant'});
        window.scrollBy({top: composer.getBoundingClientRect().height + 12, behavior: 'instant'});
    }
}

function updateHistory(html) {
    const template = document.createElement('template');
    template.innerHTML = html;
    const previous = new Map(Array.from(messages.children, (node) => [node.id, node]));
    const headerBottom = header.getBoundingClientRect().bottom;
    const anchor = Array.from(previous.values()).find((node) => node.getBoundingClientRect().bottom > headerBottom);
    const top = anchor?.getBoundingClientRect().top;
    const merged = [];

    for (const next of template.content.children) {
        const existing = previous.get(next.id);
        if (existing?.isEqualNode(next) || (existing?.contains(document.activeElement) && next.querySelector('textarea'))) {
            merged.push(existing);
        } else {
            if (existing?.querySelector('details')?.open) {
                next.querySelector('details').open = true;
            }
            merged.push(next);
        }
    }

    const remaining = new Set(merged);
    for (const node of previous.values()) {
        if (!remaining.has(node)) {
            node.remove();
        }
    }
    for (const [index, node] of merged.entries()) {
        if (messages.children[index] !== node) {
            messages.insertBefore(node, messages.children[index] ?? null);
        }
    }
    if (anchor && top !== undefined) {
        const replacement = document.getElementById(anchor.id);
        if (replacement) {
            window.scrollBy({top: replacement.getBoundingClientRect().top - top, behavior: 'instant'});
        }
    }
}

function updateLink(link, key, value) {
    link.hidden = !value;
    if (value) {
        link.href = `?${key}=${value}`;
    }
}

function nearLatest() {
    return messages.getBoundingClientRect().bottom <= innerHeight + 60;
}

async function poll() {
    if (document.hidden || polling) {
        return;
    }
    polling = true;
    clearTimeout(timer);
    request = new AbortController();
    const jump = jumpPending;
    const readLatest = readLatestPending;
    jumpPending = false;
    readLatestPending = false;
    const url = new URL(root.dataset.updates, location.origin);
    url.searchParams.set('page', params.get('page') ?? '1');
    const seen = messages ? visibleIncoming() : 0;
    let follow = false;
    if (messages) {
        const start = Number(messages.firstElementChild?.dataset.messageId ?? 0);
        const end = Number(messages.lastElementChild?.dataset.messageId ?? 0);
        const previousLatest = Number(root.dataset.latest);
        follow = jump || (!historyPage && end >= previousLatest && nearLatest());
        if (follow || !start) {
            url.searchParams.set('from', '-1');
        } else {
            url.searchParams.set('from', String(start));
            url.searchParams.set('before', String(end + 1));
        }
    }

    try {
        const response = await fetch(url, {
            method: 'POST',
            body: new URLSearchParams({
                csrf_token: csrfToken,
                cursor: jump ? '' : cursor,
                seen: String(seen),
                read_latest: readLatest ? '1' : '',
            }),
            cache: 'no-store',
            signal: request.signal,
        });
        if (response.status === 204) {
            lastSeen = seen;
            return;
        }
        if (!response.ok) {
            throw new Error('Chat update failed');
        }
        const data = await response.json();
        if (document.hidden) {
            jumpPending ||= jump;
            return;
        }

        if (follow && !jump && !nearLatest()) {
            refreshPending = true;
            return;
        }

        cursor = data.cursor;
        lastSeen = seen;
        if (dialogs.innerHTML.trim() !== data.dialogs.trim()) {
            if (dialogs.contains(document.activeElement)) {
                cursor = '';
            } else {
                dialogs.innerHTML = data.dialogs;
            }
        }
        if (messages) {
            updateHistory(data.messages);
            clear.hidden = messages.children.length === 0;
            updateLink(older, 'before', data.older);
            updateLink(newer, 'from', data.newer);
            root.dataset.latest = data.latest ?? 0;
            const end = Number(messages.lastElementChild?.dataset.messageId ?? 0);
            latest.hidden = end >= Number(data.latest);
            if (jump) {
                scrollToLatest();
                refreshPending = true;
            } else if (follow && !composer.contains(document.activeElement)) {
                scrollToLatest();
            }
        }
    } catch {
        jumpPending ||= jump;
        readLatestPending ||= readLatest;
    } finally {
        polling = false;
        request = null;
        if (!document.hidden) {
            const delay = refreshPending ? 0 : 5000;
            refreshPending = false;
            timer = setTimeout(poll, delay);
        }
    }
}

function refresh(jump = false) {
    if (document.hidden) {
        jumpPending ||= jump;
        return;
    }
    jumpPending ||= jump;
    if (polling) {
        refreshPending = true;
        return;
    }
    poll();
}

document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
        clearTimeout(timer);
        request?.abort();
    } else {
        refresh();
    }
});
window.addEventListener('online', () => refresh());

if (composer) {
    if (viewport) {
        const adjustComposer = () => {
            const typing = document.activeElement === composer.elements.text;
            const inset = typing ? Math.max(0, innerHeight - viewport.height - viewport.offsetTop) : 0;
            composer.style.setProperty('--mail-keyboard-inset', `${inset}px`);
        };
        viewport.addEventListener('resize', adjustComposer);
        viewport.addEventListener('scroll', adjustComposer);
        composer.addEventListener('focusin', adjustComposer);
        composer.addEventListener('focusout', () => requestAnimationFrame(adjustComposer));
    }

    const navigation = performance.getEntriesByType('navigation')[0];
    if (!historyPage && Number(root.dataset.from) <= 0 && navigation?.type !== 'back_forward') {
        const startAtLatest = async () => {
            await document.fonts.ready;
            requestAnimationFrame(scrollToLatest);
        };
        if (document.readyState === 'complete') {
            startAtLatest();
        } else {
            window.addEventListener('load', startAtLatest, {once: true});
        }
    }

    latest.addEventListener('click', (event) => {
        event.preventDefault();
        readLatestPending = true;
        refresh(true);
    });

    const back = root.querySelector('[data-mail-back]');
    back.addEventListener('click', (event) => {
        if (document.referrer && new URL(document.referrer).origin === location.origin
            && new URL(document.referrer).pathname === '/mail/chat' && history.length > 1) {
            event.preventDefault();
            history.back();
        }
    });

    const error = composer.querySelector('[data-mail-error]');
    const button = composer.querySelector('button[type="submit"]');
    composer.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (button.disabled) {
            return;
        }
        button.disabled = true;
        error.hidden = true;
        const file = composer.elements.attachment;
        const submittedFile = file?.files[0];
        const formData = new FormData(composer);
        try {
            const response = await fetch(composer.action, {
                method: 'POST',
                headers: {Accept: 'application/json'},
                body: formData,
            });
            const result = await response.json();
            if (!response.ok || !result.sent) {
                error.textContent = result.error || root.dataset.sendError;
                error.hidden = false;
                return;
            }

            const text = composer.elements.text;
            if (text.value === formData.get('text')) {
                text.value = '';
            }
            if (submittedFile && file.files[0] === submittedFile) {
                file.value = '';
            }
            cursor = '';
            refresh(true);
        } catch {
            error.textContent = root.dataset.sendError;
            error.hidden = false;
        } finally {
            button.disabled = false;
        }
    });
}

refresh();

root.addEventListener('click', (event) => {
    const summary = event.target.closest('[data-mail-modal] > summary');
    if (!summary) {
        return;
    }

    event.preventDefault();
    const menu = summary.closest('[data-site-popover]');
    const message = summary.closest('[data-message-id]');
    const form = summary.parentElement.querySelector('form').cloneNode(true);
    const editor = form.querySelector('textarea');
    if (editor) {
        editor.id = 'mail-dialog-edit';
        form.querySelector('label').htmlFor = editor.id;
    }

    menu.open = false;
    showActionForm(summary.textContent.trim(), form, () => {
        const currentMenu = message ? document.getElementById(message.id)?.querySelector('[data-site-popover]') : menu;
        currentMenu?.querySelector('summary').focus();
    });
});
