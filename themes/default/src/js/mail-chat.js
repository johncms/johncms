const root = document.querySelector('[data-mail-chat]');
const dialogs = root.querySelector('[data-mail-dialogs]');
const messages = root.querySelector('[data-mail-messages]');
const composer = root.querySelector('#mail-latest');
const older = root.querySelector('[data-mail-older]');
const newer = root.querySelector('[data-mail-newer]');
const latest = root.querySelector('[data-mail-latest]');
const params = new URLSearchParams(location.search);
const historyPage = params.has('before') || Number(params.get('from')) > 0;
const csrfToken = root.dataset.csrfToken;
let cursor = '';
let timer;
let polling = false;
let refreshPending = false;
let jumpPending = false;
let lastSeen = 0;
let request;

function visibleIncoming() {
    let seen = lastSeen;
    const bottom = Math.min(innerHeight, composer.getBoundingClientRect().top);
    for (const message of messages.querySelectorAll('[data-incoming]')) {
        const rect = message.getBoundingClientRect();
        if (rect.bottom > 72 && rect.top < bottom) {
            seen = Math.max(seen, Number(message.dataset.messageId));
        }
    }

    return seen;
}

function updateHistory(html) {
    const template = document.createElement('template');
    template.innerHTML = html;
    const previous = new Map(Array.from(messages.children, (node) => [node.id, node]));
    const anchor = Array.from(previous.values()).find((node) => node.getBoundingClientRect().bottom > 72);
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
            window.scrollBy(0, replacement.getBoundingClientRect().top - top);
        }
    }
}

function updateLink(link, key, value) {
    link.hidden = !value;
    if (value) {
        link.href = `?${key}=${value}`;
    }
}

async function poll() {
    if (document.hidden || polling) {
        return;
    }
    polling = true;
    clearTimeout(timer);
    request = new AbortController();
    const jump = jumpPending;
    jumpPending = false;
    const url = new URL(root.dataset.updates, location.origin);
    url.searchParams.set('page', params.get('page') ?? '1');
    const seen = messages ? visibleIncoming() : 0;
    let follow = false;
    if (messages) {
        const start = Number(messages.firstElementChild?.dataset.messageId ?? 0);
        const end = Number(messages.lastElementChild?.dataset.messageId ?? 0);
        const previousLatest = Number(root.dataset.latest);
        follow = jump || (!historyPage && end >= previousLatest && messages.getBoundingClientRect().bottom <= innerHeight + 60);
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
            body: new URLSearchParams({csrf_token: csrfToken, cursor, seen: String(seen)}),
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
            updateLink(older, 'before', data.older);
            updateLink(newer, 'from', data.newer);
            root.dataset.latest = data.latest ?? 0;
            const end = Number(messages.lastElementChild?.dataset.messageId ?? 0);
            latest.hidden = end >= Number(data.latest);
            if (jump) {
                composer.scrollIntoView({block: 'end'});
                lastSeen = Math.max(lastSeen, Number(data.last_incoming));
                refreshPending = true;
            } else if (follow && !composer.contains(document.activeElement)) {
                messages.lastElementChild?.scrollIntoView({block: 'nearest'});
            }
        }
    } catch (error) {
        jumpPending ||= jump;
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
    latest.addEventListener('click', (event) => {
        event.preventDefault();
        cursor = '';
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
            const file = composer.elements.attachment;
            if (file?.files[0] && file.files[0].name === formData.get('attachment')?.name) {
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
