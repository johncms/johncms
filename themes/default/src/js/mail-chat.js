/**
 * The messenger: keeps the list of conversations and the open one up to date, loads earlier
 * messages as the history is scrolled up, marks what is seen as read, and sends and edits messages
 * without leaving the page. Every part also works as ordinary links and forms without it.
 */
import { showActionForm } from './confirm';
import { toast } from './toast';
import { clearEditor, whenEditorReady } from './editor';

const root = document.querySelector('[data-mail-chat]');
const dialogs = root.querySelector('[data-mail-dialogs]');
const scroller = root.querySelector('[data-mail-scroll]');
const messages = root.querySelector('[data-mail-messages]');
const composer = root.querySelector('form[data-mail-composer]');
const older = root.querySelector('[data-mail-older]');
const newer = root.querySelector('[data-mail-newer]');
const empty = root.querySelector('[data-mail-empty]');
const clear = root.querySelector('[data-mail-clear]');
const jump = root.querySelector('[data-mail-latest]');
const jumpCount = root.querySelector('[data-mail-latest-count]');
const params = new URLSearchParams(location.search);
const historyPage = params.has('before') || Number(params.get('from')) > 0;
const csrfToken = root.dataset.csrfToken;
const POLL_DELAY = 5000;
// The most messages one update brings: the history shown is never longer than this.
const MAX_SHOWN = 300;

let cursor = '';
let timer;
let polling = false;
let refreshPending = false;
let jumpPending = false;
let readLatestPending = params.get('read_latest') === '1';
let loadingOlder = false;
let lastSeen = 0;
let request;

root.classList.add('is-ready');

/* The list of conversations */

const filter = root.querySelector('[data-mail-filter]');
const filterInput = filter.querySelector('input');
filter.hidden = false;

function applyFilter() {
    const query = filterInput.value.trim().toLowerCase();
    let shown = 0;
    for (const item of dialogs.querySelectorAll('[data-mail-item]')) {
        const match = query === '' || item.dataset.name.includes(query);
        item.parentElement.hidden = !match;
        shown += match ? 1 : 0;
    }
    const nothing = dialogs.querySelector('[data-mail-filter-empty]');
    if (nothing) {
        nothing.hidden = shown > 0;
    }
}

filterInput.addEventListener('input', applyFilter);

/* The history of the open conversation */

function idOf(node) {
    return Number(node?.dataset.messageId ?? 0);
}

function shownMessages() {
    return messages ? messages.querySelectorAll('[data-message-id]') : [];
}

function firstShown() {
    return idOf(shownMessages()[0]);
}

function lastShown() {
    const all = shownMessages();
    return idOf(all[all.length - 1]);
}

function nearLatest() {
    return scroller.scrollHeight - scroller.scrollTop - scroller.clientHeight < 80;
}

function scrollToLatest() {
    scroller.scrollTop = scroller.scrollHeight;
}

function visibleIncoming() {
    let seen = lastSeen;
    const frame = scroller.getBoundingClientRect();
    for (const message of messages.querySelectorAll('[data-incoming]')) {
        const rect = message.getBoundingClientRect();
        if (rect.bottom > frame.top && rect.top < frame.bottom) {
            seen = Math.max(seen, idOf(message));
        }
    }

    return seen;
}

/** Incoming messages below the frame, which the button to the latest one counts. */
function unseenBelow() {
    const bottom = scroller.getBoundingClientRect().bottom;
    return Array.from(messages.querySelectorAll('[data-incoming]'))
        .filter((message) => idOf(message) > lastSeen && message.getBoundingClientRect().top >= bottom).length;
}

function updateJump() {
    if (!jump) {
        return;
    }
    const behind = !newer.hidden || !nearLatest();
    jump.hidden = !behind;
    const count = behind ? unseenBelow() : 0;
    jumpCount.hidden = count === 0;
    jumpCount.textContent = String(count);
}

/** The node the eye rests on, to keep it in place while the history around it changes. */
function anchorOf() {
    const top = scroller.getBoundingClientRect().top;
    const node = Array.from(messages.children).find((child) => child.getBoundingClientRect().bottom > top);
    return node ? {id: node.id, top: node.getBoundingClientRect().top} : null;
}

function restore(anchor) {
    const node = anchor && document.getElementById(anchor.id);
    if (node) {
        scroller.scrollTop += node.getBoundingClientRect().top - anchor.top;
    }
}

function parse(html) {
    const template = document.createElement('template');
    template.innerHTML = html;
    return Array.from(template.content.children);
}

/** Puts the new history in place, keeping what did not change, an open menu and a focused field. */
function updateHistory(html) {
    const previous = new Map(Array.from(messages.children, (node) => [node.id, node]));
    const merged = parse(html).map((next) => {
        const existing = previous.get(next.id);
        if (existing && (existing.isEqualNode(next) || existing.contains(document.activeElement))) {
            return existing;
        }
        if (existing?.querySelector('details[open]')) {
            next.querySelector('details').open = true;
        }
        return next;
    });

    const anchor = anchorOf();
    const kept = new Set(merged);
    for (const node of previous.values()) {
        if (!kept.has(node)) {
            node.remove();
        }
    }
    merged.forEach((node, index) => {
        if (messages.children[index] !== node) {
            messages.insertBefore(node, messages.children[index] ?? null);
        }
    });
    restore(anchor);
}

function updateLink(link, key, value) {
    link.hidden = !value;
    if (value) {
        link.href = `?${key}=${value}`;
    }
}

function updateState(data) {
    updateLink(older, 'before', data.older);
    updateLink(newer, 'from', data.newer);
    root.dataset.latest = data.latest ?? 0;
    const hasMessages = shownMessages().length > 0;
    clear.hidden = !hasMessages;
    empty.hidden = hasMessages;
}

/* Updates */

function historyRange(url, follow) {
    const start = firstShown();
    const count = shownMessages().length;
    if (follow || !start) {
        url.searchParams.set('from', '-1');
        url.searchParams.set('limit', String(Math.min(MAX_SHOWN, Math.max(30, count))));
    } else {
        url.searchParams.set('from', String(start));
        url.searchParams.set('before', String(lastShown() + 1));
        url.searchParams.set('limit', String(Math.min(MAX_SHOWN, count + 1)));
    }
}

async function poll() {
    if (document.hidden || polling) {
        return;
    }
    polling = true;
    clearTimeout(timer);
    request = new AbortController();
    const jumping = jumpPending;
    const readLatest = readLatestPending;
    jumpPending = false;
    readLatestPending = false;
    const url = new URL(root.dataset.updates, location.origin);
    url.searchParams.set('page', params.get('page') ?? '1');
    url.searchParams.set('unread', root.dataset.unread || '0');
    const seen = messages ? visibleIncoming() : 0;
    let follow = false;
    if (messages) {
        follow = jumping || (newer.hidden && nearLatest());
        historyRange(url, follow);
    }

    try {
        const response = await fetch(url, {
            method: 'POST',
            headers: {'X-Requested-With': 'XMLHttpRequest'},
            body: new URLSearchParams({
                csrf_token: csrfToken,
                cursor: jumping ? '' : cursor,
                seen: String(seen),
                read_latest: readLatest ? '1' : '',
                // Nothing new read and nothing asked for: a poll of the timer alone.
                idle: !jumping && !readLatest && seen <= lastSeen ? '1' : '',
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
            jumpPending ||= jumping;
            return;
        }

        cursor = data.cursor;
        lastSeen = seen;
        if (dialogs.innerHTML.trim() !== data.dialogs.trim()) {
            if (dialogs.contains(document.activeElement)) {
                cursor = '';
            } else {
                dialogs.innerHTML = data.dialogs;
                applyFilter();
            }
        }
        if (messages) {
            const stick = follow && nearLatest();
            updateHistory(data.messages);
            updateState(data);
            if (jumping || stick) {
                scrollToLatest();
            }
            updateJump();
        }
    } catch {
        jumpPending ||= jumping;
        readLatestPending ||= readLatest;
    } finally {
        polling = false;
        request = null;
        if (!document.hidden) {
            const delay = refreshPending ? 0 : POLL_DELAY;
            refreshPending = false;
            timer = setTimeout(poll, delay);
        }
    }
}

function refresh(jumping = false) {
    jumpPending ||= jumping;
    if (document.hidden) {
        return;
    }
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

/** Puts the messages before the first one shown above it, keeping the view where it was. */
async function loadOlder() {
    if (loadingOlder || older.hidden || shownMessages().length >= MAX_SHOWN) {
        return;
    }
    loadingOlder = true;
    const url = new URL(root.dataset.updates, location.origin);
    url.searchParams.set('before', String(firstShown()));
    try {
        const response = await fetch(url, {
            method: 'POST',
            headers: {'X-Requested-With': 'XMLHttpRequest'},
            body: new URLSearchParams({csrf_token: csrfToken}),
            cache: 'no-store',
        });
        if (!response.ok) {
            return;
        }
        const data = await response.json();
        const known = new Set(Array.from(messages.children, (node) => node.id));
        const nodes = parse(data.messages).filter((node) => !known.has(node.id));
        const anchor = anchorOf();
        messages.prepend(...nodes);
        restore(anchor);
        updateLink(older, 'before', data.older);
        // The next update renders the whole range again, with the days joined where they meet.
        cursor = '';
        refresh();
    } finally {
        loadingOlder = false;
    }
}

/* The open conversation */

if (messages) {
    older.addEventListener('click', (event) => {
        if (shownMessages().length < MAX_SHOWN) {
            event.preventDefault();
            loadOlder();
        }
    });

    let scrollTimer;
    scroller.addEventListener('scroll', () => {
        if (scroller.scrollTop < 120) {
            loadOlder();
        }
        updateJump();
        clearTimeout(scrollTimer);
        scrollTimer = setTimeout(() => {
            if (visibleIncoming() > lastSeen) {
                refresh();
            }
        }, 800);
    }, {passive: true});

    jump.addEventListener('click', (event) => {
        event.preventDefault();
        if (newer.hidden) {
            scroller.scrollTo({top: scroller.scrollHeight, behavior: 'smooth'});
            return;
        }
        readLatestPending = true;
        refresh(true);
    });

    // Opened at the latest message, or at the first one not read yet.
    const navigation = /** @type {PerformanceNavigationTiming | undefined} */ (performance.getEntriesByType('navigation')[0]);
    if (!historyPage && navigation?.type !== 'back_forward') {
        const marker = messages.querySelector('#mail-unread');
        if (marker) {
            scroller.scrollTop = marker.offsetTop - 8;
        } else if (Number(root.dataset.from) <= 0) {
            scrollToLatest();
        }
    }
    updateJump();

    // The editor replaces the field and a picture loads: the latest message stays in view.
    let atLatest = nearLatest();
    scroller.addEventListener('scroll', () => {
        atLatest = nearLatest();
    }, {passive: true});
    new ResizeObserver(() => {
        if (atLatest) {
            scrollToLatest();
        }
        updateJump();
    }).observe(scroller);
    new ResizeObserver(() => {
        if (atLatest) {
            scrollToLatest();
        }
    }).observe(messages);

    const back = root.querySelector('[data-mail-back]');
    back.addEventListener('click', (event) => {
        const referrer = document.referrer ? new URL(document.referrer) : null;
        if (referrer?.origin === location.origin && referrer.pathname === '/mail' && history.length > 1) {
            event.preventDefault();
            history.back();
        }
    });
}

/* Sending and editing */

if (composer) {
    const field = composer.querySelector('[data-editor]');
    const textarea = /** @type {HTMLTextAreaElement} */ (composer.elements.namedItem('text'));
    const error = composer.querySelector('[data-mail-error]');
    const button = composer.querySelector('button[type="submit"]');
    const editing = composer.querySelector('[data-mail-editing]');
    const file = /** @type {HTMLInputElement | null} */ (composer.elements.namedItem('attachment'));
    const chip = composer.querySelector('[data-mail-file]');
    let editedId = 0;
    let draft = '';

    const setText = async (value) => {
        textarea.value = value;
        const editor = await whenEditorReady(field);
        editor?.setData(value);
        editor?.editing.view.focus();
        if (!editor) {
            textarea.focus();
        }
    };

    const showError = (message) => {
        error.textContent = message || root.dataset.sendError;
        error.hidden = false;
    };

    const stopEditing = () => {
        editedId = 0;
        editing.hidden = true;
        if (file) {
            file.closest('[data-mail-attach]').hidden = false;
        }
    };

    const showFile = () => {
        const chosen = file.files[0];
        chip.hidden = !chosen;
        chip.querySelector('[data-mail-file-name]').textContent = chosen?.name ?? '';
    };

    if (file) {
        file.addEventListener('change', showFile);
        chip.querySelector('[data-mail-file-remove]').addEventListener('click', () => {
            file.value = '';
            showFile();
        });
    }

    // Ctrl+Enter (Cmd+Enter on a Mac) sends, as in other messengers; Enter alone starts a new line.
    const sendOnShortcut = (event) => (event.ctrlKey || event.metaKey) && (event.key === 'Enter' || event.keyCode === 13);
    textarea.addEventListener('keydown', (event) => {
        if (sendOnShortcut(event)) {
            event.preventDefault();
            composer.requestSubmit();
        }
    });
    whenEditorReady(field).then((editor) => {
        editor?.editing.view.document.on('keydown', (event, data) => {
            if (sendOnShortcut(data.domEvent)) {
                data.preventDefault();
                event.stop();
                composer.requestSubmit();
            }
        }, {priority: 'high'});
    });

    composer.querySelector('[data-mail-edit-cancel]').addEventListener('click', () => {
        stopEditing();
        setText(draft);
    });

    root.addEventListener('click', (event) => {
        const summary = /** @type {Element} */ (event.target).closest('[data-mail-edit] > summary');
        if (!summary) {
            return;
        }
        event.preventDefault();
        summary.closest('details[data-site-popover]').open = false;
        const message = summary.closest('[data-message-id]');
        if (!editedId) {
            draft = textarea.value;
        }
        editedId = idOf(message);
        editing.hidden = false;
        error.hidden = true;
        if (file) {
            file.closest('[data-mail-attach]').hidden = true;
        }
        setText(message.querySelector('textarea[data-mail-source]').value);
    });

    composer.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (button.disabled) {
            return;
        }
        button.disabled = true;
        error.hidden = true;
        const formData = new FormData(composer);
        const submittedFile = file?.files[0];
        if (editedId) {
            formData.delete('attachment');
            formData.set('action', 'edit');
            formData.set('message_id', String(editedId));
        }
        try {
            const response = await fetch(editedId ? composer.dataset.editAction : composer.action, {
                method: 'POST',
                headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                body: formData,
            });
            const result = await response.json();
            if (!response.ok || result.error) {
                showError(result.error);
                return;
            }

            const wasEditing = editedId !== 0;
            if (textarea.value === formData.get('text')) {
                await clearEditor(field);
            }
            if (wasEditing) {
                stopEditing();
                await setText(draft);
            } else if (submittedFile && file.files[0] === submittedFile) {
                file.value = '';
                showFile();
            }
            cursor = '';
            refresh(!wasEditing);
        } catch {
            showError();
        } finally {
            button.disabled = false;
        }
    });
}

/* Deleting and clearing: a confirmation over the page */

root.addEventListener('click', (event) => {
    const summary = /** @type {Element} */ (event.target).closest('[data-mail-modal]:not([data-mail-edit]) > summary');
    if (!summary) {
        return;
    }

    event.preventDefault();
    const menu = summary.closest('details[data-site-popover]');
    const message = summary.closest('[data-message-id]');
    const form = /** @type {HTMLFormElement} */ (summary.parentElement.querySelector('form').cloneNode(true));
    const question = form.querySelector('[data-mail-question]');
    question?.remove();
    menu.open = false;
    showActionForm(summary.parentElement.dataset.mailTitle ?? summary.textContent.trim(), form, () => {
        const currentMenu = message ? document.getElementById(message.id)?.querySelector('[data-site-popover]') : menu;
        currentMenu?.querySelector('summary').focus();
    }, {
        text: question?.textContent.trim() ?? '',
        onSubmit: (data) => change(form.getAttribute('action'), data),
    });
});

/** Deletes or clears without leaving the page, then shows the history as it is now. */
async function change(action, data) {
    try {
        const response = await fetch(action, {
            method: 'POST',
            headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            body: data,
        });
        const result = await response.json();
        if (!response.ok || result.error) {
            toast(result.error || root.dataset.changeError, {type: 'error'});
            return;
        }
        cursor = '';
        refresh();
    } catch {
        toast(root.dataset.changeError, {type: 'error'});
    }
}

/* The search for a recipient */

const search = root.querySelector('form[data-mail-search]');
if (search) {
    const input = /** @type {HTMLInputElement} */ (search.elements.namedItem('recipient'));
    const results = root.querySelector('[data-mail-results]');
    let searchTimer;
    let searchRequest;
    input.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(async () => {
            searchRequest?.abort();
            searchRequest = new AbortController();
            const url = new URL(search.dataset.url, location.origin);
            url.searchParams.set('recipient', input.value.trim());
            try {
                const response = await fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest'}, signal: searchRequest.signal});
                if (response.ok) {
                    results.innerHTML = await response.text();
                    const address = new URL(location.href);
                    address.searchParams.set('recipient', input.value.trim());
                    history.replaceState(null, '', address);
                }
            } catch {
                // A newer search replaced this one, or the network failed: the form still works.
            }
        }, 250);
    });
    search.addEventListener('submit', (event) => {
        event.preventDefault();
        input.dispatchEvent(new Event('input'));
    });
}

refresh();
