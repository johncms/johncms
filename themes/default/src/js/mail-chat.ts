/**
 * The messenger: keeps the list of conversations and the open one up to date, loads earlier
 * messages as the history is scrolled up, marks what is seen as read, and sends and edits messages
 * without leaving the page. Every part also works as ordinary links and forms without it.
 */
import { showActionForm } from './confirm';
import { toast } from './toast';
import { clearEditor, whenEditorReady } from './editor';
import { required } from './dom';
import type { Editor, EventInfo, ViewDocumentKeyEventData } from 'ckeditor5';

/** The open conversation: its parts come with its history, which the list alone has not. */
interface Thread {
    messages: HTMLElement;
    scroller: HTMLElement;
    older: HTMLAnchorElement;
    newer: HTMLAnchorElement;
    empty: HTMLElement;
    clear: HTMLElement;
    jump: HTMLAnchorElement;
    jumpCount: HTMLElement;
}

/** What /mail/updates answers: the list of conversations, and the history asked for. */
interface Update {
    cursor: string;
    dialogs: string;
    messages: string;
    older?: number;
    newer?: number;
    latest?: number;
}

const root = required(document, '[data-mail-chat]', HTMLElement);
const dialogs = required(root, '[data-mail-dialogs]', HTMLElement);
const timeline = root.querySelector('[data-mail-messages]');
const thread: Thread | null = timeline && {
    messages: timeline,
    scroller: required(root, '[data-mail-scroll]', HTMLElement),
    older: required(root, 'a[data-mail-older]', HTMLAnchorElement),
    newer: required(root, 'a[data-mail-newer]', HTMLAnchorElement),
    empty: required(root, '[data-mail-empty]', HTMLElement),
    clear: required(root, '[data-mail-clear]', HTMLElement),
    jump: required(root, 'a[data-mail-latest]', HTMLAnchorElement),
    jumpCount: required(root, '[data-mail-latest-count]', HTMLElement),
};
const composer = root.querySelector('form[data-mail-composer]');
const params = new URLSearchParams(location.search);
const historyPage = params.has('before') || Number(params.get('from')) > 0;
const csrfToken = root.dataset.csrfToken ?? '';
const updatesUrl = root.dataset.updates ?? '';
const POLL_DELAY = 5000;
// The most messages one update brings: the history shown is never longer than this.
const MAX_SHOWN = 300;

let cursor = '';
let timer: ReturnType<typeof setTimeout> | undefined;
let polling = false;
let refreshPending = false;
let jumpPending = false;
let readLatestPending = params.get('read_latest') === '1';
let loadingOlder = false;
let lastSeen = 0;
let request: AbortController | null = null;

root.classList.add('is-ready');

/* The list of conversations */

const filter = required(root, '[data-mail-filter]', HTMLElement);
const filterInput = required(filter, 'input', HTMLInputElement);
filter.hidden = false;

function applyFilter(): void {
    const query = filterInput.value.trim().toLowerCase();
    let shown = 0;
    for (const item of dialogs.querySelectorAll('[data-mail-item]')) {
        const match = query === '' || (item.dataset.name ?? '').includes(query);
        const row = item.parentElement;
        if (row) {
            row.hidden = !match;
        }
        shown += match ? 1 : 0;
    }
    const nothing = dialogs.querySelector('[data-mail-filter-empty]');
    if (nothing) {
        nothing.hidden = shown > 0;
    }
}

filterInput.addEventListener('input', applyFilter);

/* The history of the open conversation */

function idOf(node: HTMLElement | null | undefined): number {
    return Number(node?.dataset.messageId ?? 0);
}

function shownMessages(): ArrayLike<HTMLElement> {
    return thread ? thread.messages.querySelectorAll('[data-message-id]') : [];
}

function firstShown(): number {
    return idOf(shownMessages()[0]);
}

function lastShown(): number {
    const all = shownMessages();
    return idOf(all[all.length - 1]);
}

function nearLatest({scroller}: Thread): boolean {
    return scroller.scrollHeight - scroller.scrollTop - scroller.clientHeight < 80;
}

function scrollToLatest({scroller}: Thread): void {
    scroller.scrollTop = scroller.scrollHeight;
}

function visibleIncoming({scroller, messages}: Thread): number {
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
function unseenBelow({scroller, messages}: Thread): number {
    const bottom = scroller.getBoundingClientRect().bottom;
    return Array.from(messages.querySelectorAll('[data-incoming]'))
        .filter((message) => idOf(message) > lastSeen && message.getBoundingClientRect().top >= bottom).length;
}

function updateJump(thread: Thread): void {
    const behind = !thread.newer.hidden || !nearLatest(thread);
    thread.jump.hidden = !behind;
    const count = behind ? unseenBelow(thread) : 0;
    thread.jumpCount.hidden = count === 0;
    thread.jumpCount.textContent = String(count);
}

/** The node the eye rests on, to keep it in place while the history around it changes. */
interface Anchor {
    id: string;
    top: number;
}

function anchorOf({scroller, messages}: Thread): Anchor | null {
    const top = scroller.getBoundingClientRect().top;
    const node = Array.from(messages.children).find((child) => child.getBoundingClientRect().bottom > top);
    return node ? {id: node.id, top: node.getBoundingClientRect().top} : null;
}

function restore({scroller}: Thread, anchor: Anchor | null): void {
    const node = anchor && document.getElementById(anchor.id);
    if (anchor && node) {
        scroller.scrollTop += node.getBoundingClientRect().top - anchor.top;
    }
}

function parse(html: string): Element[] {
    const template = document.createElement('template');
    template.innerHTML = html;
    return Array.from(template.content.children);
}

/** Puts the new history in place, keeping what did not change, an open menu and a focused field. */
function updateHistory(thread: Thread, html: string): void {
    const {messages} = thread;
    const previous = new Map(Array.from(messages.children, (node) => [node.id, node]));
    const merged = parse(html).map((next) => {
        const existing = previous.get(next.id);
        if (existing && (existing.isEqualNode(next) || existing.contains(document.activeElement))) {
            return existing;
        }
        const menu = next.querySelector('details');
        if (menu && existing?.querySelector('details[open]')) {
            menu.open = true;
        }
        return next;
    });

    const anchor = anchorOf(thread);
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
    restore(thread, anchor);
}

function updateLink(link: HTMLAnchorElement, key: string, value: number | undefined): void {
    link.hidden = !value;
    if (value) {
        link.href = `?${key}=${value}`;
    }
}

function updateState(thread: Thread, data: Update): void {
    updateLink(thread.older, 'before', data.older);
    updateLink(thread.newer, 'from', data.newer);
    root.dataset.latest = String(data.latest ?? 0);
    const hasMessages = shownMessages().length > 0;
    thread.clear.hidden = !hasMessages;
    thread.empty.hidden = hasMessages;
}

/* Updates */

function historyRange(url: URL, follow: boolean): void {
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

async function poll(): Promise<void> {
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
    const url = new URL(updatesUrl, location.origin);
    url.searchParams.set('page', params.get('page') ?? '1');
    url.searchParams.set('unread', root.dataset.unread || '0');
    const seen = thread ? visibleIncoming(thread) : 0;
    let follow = false;
    if (thread) {
        follow = jumping || (thread.newer.hidden && nearLatest(thread));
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
        const data: Update = await response.json();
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
        if (thread) {
            const stick = follow && nearLatest(thread);
            updateHistory(thread, data.messages);
            updateState(thread, data);
            if (jumping || stick) {
                scrollToLatest(thread);
            }
            updateJump(thread);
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

function refresh(jumping = false): void {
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
async function loadOlder(thread: Thread): Promise<void> {
    if (loadingOlder || thread.older.hidden || shownMessages().length >= MAX_SHOWN) {
        return;
    }
    loadingOlder = true;
    const url = new URL(updatesUrl, location.origin);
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
        const data: Update = await response.json();
        const known = new Set(Array.from(thread.messages.children, (node) => node.id));
        const nodes = parse(data.messages).filter((node) => !known.has(node.id));
        const anchor = anchorOf(thread);
        thread.messages.prepend(...nodes);
        restore(thread, anchor);
        updateLink(thread.older, 'before', data.older);
        // The next update renders the whole range again, with the days joined where they meet.
        cursor = '';
        refresh();
    } finally {
        loadingOlder = false;
    }
}

/* The open conversation */

if (thread) {
    const {messages, scroller, older, newer, jump} = thread;
    older.addEventListener('click', (event) => {
        if (shownMessages().length < MAX_SHOWN) {
            event.preventDefault();
            loadOlder(thread);
        }
    });

    let scrollTimer: ReturnType<typeof setTimeout> | undefined;
    scroller.addEventListener('scroll', () => {
        if (scroller.scrollTop < 120) {
            loadOlder(thread);
        }
        updateJump(thread);
        clearTimeout(scrollTimer);
        scrollTimer = setTimeout(() => {
            if (visibleIncoming(thread) > lastSeen) {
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
    const navigation = performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming | undefined;
    if (!historyPage && navigation?.type !== 'back_forward') {
        const marker = messages.querySelector('#mail-unread');
        if (marker) {
            scroller.scrollTop = marker.offsetTop - 8;
        } else if (Number(root.dataset.from) <= 0) {
            scrollToLatest(thread);
        }
    }
    updateJump(thread);

    // The editor replaces the field and a picture loads: the latest message stays in view.
    let atLatest = nearLatest(thread);
    scroller.addEventListener('scroll', () => {
        atLatest = nearLatest(thread);
    }, {passive: true});
    new ResizeObserver(() => {
        if (atLatest) {
            scrollToLatest(thread);
        }
        updateJump(thread);
    }).observe(scroller);
    new ResizeObserver(() => {
        if (atLatest) {
            scrollToLatest(thread);
        }
    }).observe(messages);

    root.querySelector('[data-mail-back]')?.addEventListener('click', (event) => {
        const referrer = document.referrer ? new URL(document.referrer) : null;
        if (referrer?.origin === location.origin && referrer.pathname === '/mail' && history.length > 1) {
            event.preventDefault();
            history.back();
        }
    });
}

/* Sending and editing */

if (composer) {
    const field = required(composer, '[data-editor]', HTMLElement);
    const textarea = composer.elements.namedItem('text') as HTMLTextAreaElement;
    const error = required(composer, '[data-mail-error]', HTMLElement);
    const button = required(composer, 'button[type="submit"]', HTMLButtonElement);
    const editing = required(composer, '[data-mail-editing]', HTMLElement);
    // A file goes with a message only where the site takes them.
    const file = composer.elements.namedItem('attachment') as HTMLInputElement | null;
    const attach = file?.closest('[data-mail-attach]');
    const chip = file ? required(composer, '[data-mail-file]', HTMLElement) : null;
    let editedId = 0;
    let draft = '';

    const setText = async (value: string) => {
        textarea.value = value;
        const editor: Editor | null = await whenEditorReady(field);
        editor?.setData(value);
        editor?.editing.view.focus();
        if (!editor) {
            textarea.focus();
        }
    };

    const showError = (message?: string) => {
        error.textContent = message || root.dataset.sendError || '';
        error.hidden = false;
    };

    const stopEditing = () => {
        editedId = 0;
        editing.hidden = true;
        if (attach) {
            attach.hidden = false;
        }
    };

    const showFile = () => {
        if (!file || !chip) {
            return;
        }
        const chosen = file.files?.[0];
        chip.hidden = !chosen;
        required(chip, '[data-mail-file-name]', HTMLElement).textContent = chosen?.name ?? '';
    };

    if (file && chip) {
        file.addEventListener('change', showFile);
        required(chip, '[data-mail-file-remove]', HTMLElement).addEventListener('click', () => {
            file.value = '';
            showFile();
        });
    }

    // Ctrl+Enter (Cmd+Enter on a Mac) sends, as in other messengers; Enter alone starts a new line.
    const sendOnShortcut = (event: KeyboardEvent) => (event.ctrlKey || event.metaKey) && (event.key === 'Enter' || event.keyCode === 13);
    textarea.addEventListener('keydown', (event) => {
        if (sendOnShortcut(event)) {
            event.preventDefault();
            composer.requestSubmit();
        }
    });
    whenEditorReady(field).then((editor: Editor | null) => {
        editor?.editing.view.document.on('keydown', (event: EventInfo, data: ViewDocumentKeyEventData) => {
            if (sendOnShortcut(data.domEvent)) {
                data.preventDefault();
                event.stop();
                composer.requestSubmit();
            }
        }, {priority: 'high'});
    });

    required(composer, '[data-mail-edit-cancel]', HTMLElement).addEventListener('click', () => {
        stopEditing();
        setText(draft);
    });

    root.addEventListener('click', (event) => {
        const summary = (event.target as Element).closest('[data-mail-edit] > summary');
        if (!summary) {
            return;
        }
        event.preventDefault();
        const menu = summary.closest('details[data-site-popover]');
        if (menu) {
            menu.open = false;
        }
        const message = summary.closest('[data-message-id]');
        if (!message) {
            return;
        }
        if (!editedId) {
            draft = textarea.value;
        }
        editedId = idOf(message);
        editing.hidden = false;
        error.hidden = true;
        if (attach) {
            attach.hidden = true;
        }
        setText(required(message, 'textarea[data-mail-source]', HTMLTextAreaElement).value);
    });

    composer.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (button.disabled) {
            return;
        }
        button.disabled = true;
        error.hidden = true;
        const formData = new FormData(composer);
        const submittedFile = file?.files?.[0];
        if (editedId) {
            formData.delete('attachment');
            formData.set('action', 'edit');
            formData.set('message_id', String(editedId));
        }
        try {
            const response = await fetch(editedId ? composer.dataset.editAction ?? '' : composer.action, {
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
            } else if (file && submittedFile && file.files?.[0] === submittedFile) {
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
    const summary = (event.target as Element).closest('[data-mail-modal]:not([data-mail-edit]) > summary');
    if (!summary) {
        return;
    }

    event.preventDefault();
    const menu = summary.closest('details[data-site-popover]');
    const message = summary.closest('[data-message-id]');
    // The selector puts the summary in the [data-mail-modal] that holds the form.
    const modal = summary.parentElement as HTMLElement;
    const form = required(modal, 'form', HTMLFormElement).cloneNode(true) as HTMLFormElement;
    const question = form.querySelector('[data-mail-question]');
    question?.remove();
    if (menu) {
        menu.open = false;
    }
    showActionForm(modal.dataset.mailTitle ?? summary.textContent.trim(), form, () => {
        const currentMenu = message ? document.getElementById(message.id)?.querySelector('[data-site-popover]') : menu;
        currentMenu?.querySelector('summary')?.focus();
    }, {
        text: question?.textContent.trim() ?? '',
        onSubmit: (data) => change(form.getAttribute('action') ?? '', data),
    });
});

/** Deletes or clears without leaving the page, then shows the history as it is now. */
async function change(action: string, data: FormData): Promise<void> {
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
    const input = search.elements.namedItem('recipient') as HTMLInputElement;
    const results = required(root, '[data-mail-results]', HTMLElement);
    let searchTimer: ReturnType<typeof setTimeout> | undefined;
    let searchRequest: AbortController | null = null;
    input.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(async () => {
            searchRequest?.abort();
            searchRequest = new AbortController();
            const url = new URL(search.dataset.url ?? '', location.origin);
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
