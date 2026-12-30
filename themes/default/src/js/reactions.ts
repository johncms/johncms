/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

import { csrfHeaders } from './csrf';
import { toast } from './toast';

// The reactions under the objects of every module (components/reactions/bar.twig). A click on a
// chip puts that reaction or takes it back; the button opens the picker; a chip held under the
// mouse, or pressed long on a touch screen, opens its card: the picture large, since the smilies
// are small, and who put it. A double tap on the object puts the quick reaction, the first of the
// picker. The server answers every change with the reactions drawn anew, which replace the old.
//
// The bars come and go with the live list, so every event is taken on the document.

const HOVER_DELAY = 350;
const CLOSE_DELAY = 200;
const LONG_PRESS = 450;
const DOUBLE_TAP = 300;
const EXPANDED = 'site-reactions--expanded';
const POPPED = 'site-reactions__chip--popped';
// The arrows that move the focus along the row of the picker.
const STEPS: Record<string, number> = {ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1};

const finePointer = window.matchMedia('(hover: hover) and (pointer: fine)');

/** A smiley of the picker, as GET /reactions lists it. */
interface Reaction {
  code: string;
  title: string;
  picture: string;
  /** The picture without the motion, the same one when there is none. */
  still: string;
}

let catalogRequest: Promise<Reaction[]> | null = null;

// The smilies of the picker, the same for every object: asked for once, when first needed.
function catalog(): Promise<Reaction[]> {
  catalogRequest ??= fetch('/reactions', {headers: {'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
    .then(response => response.ok ? response.json() : {reactions: []})
    .then((data: {reactions?: Reaction[]}) => data.reactions ?? [])
    .catch(() => {
      catalogRequest = null;
      return [];
    });

  return catalogRequest;
}

// ---------------------------------------------------------------------------------------------
// Putting a reaction

async function toggle(bar: HTMLElement, code: string): Promise<void> {
  if (!bar.isConnected || bar.hasAttribute('aria-busy')) return;
  bar.setAttribute('aria-busy', 'true');
  closeFloating();
  try {
    const response = await fetch(bar.dataset.reactionsUrl ?? '', {
      method: 'POST',
      headers: {...csrfHeaders(), 'X-Requested-With': 'XMLHttpRequest'},
      body: new URLSearchParams({reaction: code}),
      credentials: 'same-origin',
    });
    if (!response.ok) {
      toast(await refusal(response, bar), {type: 'error'});
      return;
    }

    const template = document.createElement('template');
    template.innerHTML = (await response.text()).trim();
    const fresh = template.content.querySelector('[data-reactions]');
    if (!fresh) return;
    if (bar.classList.contains(EXPANDED)) expand(fresh);
    bar.replaceWith(fresh);
    const chip = fresh.querySelector('[data-reaction="' + CSS.escape(code) + '"][aria-pressed="true"]');
    if (chip) {
      chip.classList.add(POPPED);
      chip.addEventListener('animationend', () => chip.classList.remove(POPPED), {once: true});
    }
  } catch {
    toast(bar.dataset.reactionsError, {type: 'error'});
  } finally {
    bar.removeAttribute('aria-busy');
  }
}

async function refusal(response: Response, bar: HTMLElement): Promise<string | undefined> {
  try {
    const data = await response.json();
    if (data.message) return data.message;
  } catch {
    // Not an answer of the reactions: a page of an error.
  }

  return bar.dataset.reactionsError;
}

function expand(bar: Element): void {
  bar.classList.add(EXPANDED);
  bar.querySelector('[data-reactions-more]')?.remove();
}

document.addEventListener('click', event => {
  const chip = (event.target as Element).closest('[data-reactions] [data-reaction]');
  if (chip) {
    // The card a long press opened takes the click that ends it.
    if (chip.dataset.reactionHeld) {
      delete chip.dataset.reactionHeld;
      return;
    }
    const bar = chip.closest('[data-reactions]');
    if (bar?.hasAttribute('data-reactions-active')) toggle(bar, chip.dataset.reaction ?? '');
    return;
  }

  const more = (event.target as Element).closest('[data-reactions-more]');
  const folded = more?.closest('[data-reactions]');
  if (folded) {
    expand(folded);
    return;
  }

  const add = (event.target as Element).closest('[data-reactions-add]');
  const bar = add?.closest('[data-reactions]');
  if (add && bar) {
    if (floating.anchor === add) {
      closeFloating();
    } else {
      openPicker(bar, add);
    }
  }
});

// ---------------------------------------------------------------------------------------------
// The floating panel: the picker or the card of a reaction, one at a time

const floating: {
  element: HTMLElement | null;
  anchor: HTMLElement | null;
  /** Opened by the mouse resting on the anchor: it closes as the mouse leaves. */
  hovered: boolean;
  timer: ReturnType<typeof setTimeout> | undefined;
} = {element: null, anchor: null, hovered: false, timer: undefined};

function showFloating(element: HTMLElement, anchor: HTMLElement, hovered: boolean): void {
  closeFloating();
  floating.element = element;
  floating.anchor = anchor;
  floating.hovered = hovered;
  document.body.append(element);
  place(element, anchor);
  element.addEventListener('pointerenter', () => clearTimeout(floating.timer));
  element.addEventListener('pointerleave', event => {
    if (floating.hovered && event.pointerType === 'mouse') scheduleClose();
  });
}

function closeFloating({restoreFocus = false} = {}): void {
  clearTimeout(floating.timer);
  if (!floating.element) return;
  const anchor = floating.anchor;
  floating.element.remove();
  floating.element = null;
  anchor?.removeAttribute('aria-expanded');
  floating.anchor = null;
  if (restoreFocus && anchor?.isConnected) anchor.focus();
}

function scheduleClose(): void {
  clearTimeout(floating.timer);
  floating.timer = setTimeout(() => closeFloating(), CLOSE_DELAY);
}

// Below the anchor, or above it when there is no room below; never past the sides of the window.
function place(element: HTMLElement, anchor: HTMLElement): void {
  const rect = anchor.getBoundingClientRect();
  const gap = 6;
  const width = element.offsetWidth;
  const height = element.offsetHeight;
  let top = rect.bottom + gap;
  if (top + height > window.innerHeight && rect.top - gap - height > 0) top = rect.top - gap - height;
  const left = Math.min(Math.max(8, rect.left), window.innerWidth - width - 8);
  element.style.top = (top + window.scrollY) + 'px';
  element.style.left = (Math.max(8, left) + window.scrollX) + 'px';
}

document.addEventListener('pointerdown', event => {
  const target = event.target as Node;
  if (floating.element && !floating.element.contains(target) && !floating.anchor?.contains(target)) closeFloating();
});
document.addEventListener('keydown', event => {
  if (event.key === 'Escape' && floating.element) closeFloating({restoreFocus: true});
});
window.addEventListener('resize', () => closeFloating());
document.addEventListener('live-list:update', () => {
  if (floating.anchor && !floating.anchor.isConnected) closeFloating();
});

// A smiley in a panel, in a frame of a fixed size: the panel keeps its height whatever the picture,
// so nothing moves under the pointer. A small picture keeps its size (pixel art blurs when scaled
// up), a large one shrinks into the frame. A shipped one is drawn for the dense screens and shown at
// half its size.
function preview(src: string, alt: string, dense: boolean): HTMLElement {
  const frame = document.createElement('span');
  frame.className = 'site-reactions-preview';
  frame.classList.toggle('site-reactions-preview--dense', dense);
  const image = new Image();
  image.alt = alt;
  image.decoding = 'async';
  image.src = src;
  frame.append(image);

  return frame;
}

// ---------------------------------------------------------------------------------------------
// The picker

// A full object takes only the kinds it already holds, unless the member's own reaction is the
// only one of its kind: replacing it takes that kind away, so a new one fits in its place.
function takesNewKinds(bar: Element): boolean {
  if (!bar.hasAttribute('data-reactions-full')) return true;
  const mine = bar.querySelector('[data-reaction][aria-pressed="true"]');

  return mine !== null && mine.dataset.reactionCount === '1';
}

async function openPicker(bar: HTMLElement, button: HTMLElement): Promise<void> {
  const all = await catalog();
  if (!bar.isConnected) return;
  const held = new Set([...bar.querySelectorAll('[data-reaction]')].map(chip => chip.dataset.reaction));
  const mine = bar.querySelector('[data-reaction][aria-pressed="true"]')?.dataset.reaction;
  const offered = takesNewKinds(bar) ? all : all.filter(reaction => held.has(reaction.code));
  if (offered.length === 0) return;

  const picker = document.createElement('div');
  picker.className = 'site-reactions-pop site-reactions-picker';
  picker.setAttribute('role', 'dialog');
  picker.setAttribute('aria-label', button.getAttribute('aria-label') ?? '');

  // The smiley under the pointer or the focus, drawn large above the row.
  const lens = document.createElement('div');
  lens.className = 'site-reactions-picker__lens';
  lens.setAttribute('aria-hidden', 'true');
  const lensTitle = document.createElement('span');
  lensTitle.className = 'site-reactions-picker__title';
  const showInLens = (reaction: Reaction) => {
    lens.replaceChildren(preview(reaction.picture, '', reaction.still !== reaction.picture), lensTitle);
    lensTitle.textContent = reaction.title;
  };

  const row = document.createElement('div');
  row.className = 'site-reactions-picker__row';
  // Eight cells a row at most, fewer on a narrow screen; a short set makes a narrow picker.
  const fit = Math.max(1, Math.floor((window.innerWidth - 32) / 44));
  row.style.setProperty('--site-reactions-columns', String(Math.min(offered.length, 8, fit)));
  for (const reaction of offered) {
    const item = document.createElement('button');
    item.type = 'button';
    item.className = 'site-reactions-picker__item';
    item.dataset.reaction = reaction.code;
    item.setAttribute('aria-label', reaction.title);
    item.setAttribute('aria-pressed', reaction.code === mine ? 'true' : 'false');
    const image = new Image();
    image.src = reaction.still;
    image.alt = '';
    item.append(image);
    item.addEventListener('pointerenter', () => showInLens(reaction));
    item.addEventListener('focus', () => showInLens(reaction));
    item.addEventListener('click', () => toggle(bar, reaction.code));
    row.append(item);
  }

  row.addEventListener('keydown', event => {
    const items = ([...row.children] as HTMLElement[]);
    const index = items.indexOf((document.activeElement as HTMLElement));
    const step = STEPS[event.key];
    if (step === undefined || index < 0) return;
    event.preventDefault();
    items[(index + step + items.length) % items.length].focus();
  });

  picker.append(lens, row);
  showInLens(offered.find(reaction => reaction.code === mine) ?? offered[0]);
  showFloating(picker, button, false);
  button.setAttribute('aria-expanded', 'true');
  (row.querySelector('[aria-pressed="true"]') ?? (row.firstElementChild as HTMLElement)).focus({preventScroll: true});
}

// ---------------------------------------------------------------------------------------------
// The card of a reaction

function openCard(chip: HTMLElement): void {
  const bar = chip.closest('[data-reactions]');
  if (!bar || floating.anchor === chip) return;

  const card = document.createElement('div');
  card.className = 'site-reactions-pop site-reactions-card';
  card.setAttribute('role', 'tooltip');

  const head = document.createElement('div');
  head.className = 'site-reactions-card__head';
  const title = document.createElement('div');
  title.className = 'site-reactions-card__title';
  const name = document.createElement('strong');
  name.textContent = chip.dataset.reactionTitle ?? '';
  const count = document.createElement('span');
  count.className = 'site-reactions-card__count';
  count.textContent = chip.dataset.reactionCount ?? '';
  title.append(name, count);
  head.append(preview(chip.dataset.reactionPicture ?? '', chip.dataset.reactionTitle ?? '', chip.hasAttribute('data-reaction-dense')), title);

  const people = document.createElement('div');
  people.className = 'site-reactions-card__people';
  people.setAttribute('aria-busy', 'true');
  people.append(...placeholders(Number(chip.dataset.reactionCount)));

  card.append(head, people);
  showFloating(card, chip, finePointer.matches);
  loadReactors(people, bar.dataset.reactionsUrl + '/users?reaction=' + encodeURIComponent(chip.dataset.reaction ?? ''), card, chip);
}

// Grey rows in place of the members while they load, as many as will come (three at most).
function placeholders(count: number): HTMLElement[] {
  return Array.from({length: Math.min(Math.max(count, 1), 3)}, () => {
    const row = document.createElement('div');
    row.className = 'site-reactors__placeholder';
    row.setAttribute('aria-hidden', 'true');

    return row;
  });
}

async function loadReactors(people: HTMLElement, url: string, card: HTMLElement | null, anchor: HTMLElement | null): Promise<void> {
  try {
    const response = await fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'});
    if (!response.ok) throw new Error('The members who reacted answered ' + response.status);
    const template = document.createElement('template');
    template.innerHTML = await response.text();
    const page = template.content.querySelector('[data-reactors]');
    if (!page || !card?.isConnected) return;

    const list = people.querySelector('.site-reactors__list');
    const items = page.querySelector('.site-reactors__list');
    people.querySelector('[data-reactors-next]')?.remove();
    if (list && items) {
      list.append(...items.children);
      const next = page.querySelector('[data-reactors-next]');
      if (next) people.append(next);
    } else {
      people.replaceChildren(...page.children);
    }
    if (anchor && floating.element === card) place(card, anchor);
  } catch {
    people.querySelectorAll('.site-reactors__placeholder').forEach(row => row.remove());
    people.querySelector('[data-reactors-next]')?.removeAttribute('aria-busy');
  } finally {
    people.removeAttribute('aria-busy');
  }
}

document.addEventListener('click', event => {
  const next = (event.target as Element).closest('.site-reactions-card a[data-reactors-next]');
  if (!next) return;
  event.preventDefault();
  const people = next.closest('.site-reactions-card__people');
  if (!people) return;
  next.setAttribute('aria-busy', 'true');
  loadReactors(people, next.href, floating.element, floating.anchor);
});

// Under the mouse: the card opens after a pause and stays while the mouse is on it.
let hoverTimer: ReturnType<typeof setTimeout> | undefined;
document.addEventListener('pointerover', event => {
  if (event.pointerType !== 'mouse') return;
  const chip = (event.target as Element).closest('[data-reactions] [data-reaction]');
  if (!chip || chip.contains((event.relatedTarget as Node | null))) return;
  clearTimeout(hoverTimer);
  if (floating.anchor === chip) {
    clearTimeout(floating.timer);
    return;
  }
  hoverTimer = setTimeout(() => openCard(chip), HOVER_DELAY);
});
document.addEventListener('pointerout', event => {
  if (event.pointerType !== 'mouse') return;
  const chip = (event.target as Element).closest('[data-reactions] [data-reaction]');
  if (!chip || chip.contains((event.relatedTarget as Node | null))) return;
  clearTimeout(hoverTimer);
  if (floating.anchor === chip && floating.hovered && !floating.element?.contains(event.relatedTarget as Node | null)) scheduleClose();
});

// On a touch screen: a long press opens the card, and the click that ends it puts nothing.
let pressTimer: ReturnType<typeof setTimeout> | undefined;
document.addEventListener('pointerdown', event => {
  if (event.pointerType === 'mouse') return;
  const chip = (event.target as Element).closest('[data-reactions] [data-reaction]');
  if (!chip) return;
  clearTimeout(pressTimer);
  pressTimer = setTimeout(() => {
    chip.dataset.reactionHeld = '1';
    openCard(chip);
  }, LONG_PRESS);
});
for (const type of ['pointerup', 'pointercancel', 'pointermove']) {
  document.addEventListener(type, event => {
    if (event instanceof PointerEvent && type === 'pointermove' && Math.abs(event.movementX) + Math.abs(event.movementY) < 4) return;
    clearTimeout(pressTimer);
  });
}
// A long press would otherwise open the menu of the picture.
document.addEventListener('contextmenu', event => {
  if ((event.target as Element).closest('[data-reactions] [data-reaction]')) event.preventDefault();
});

// ---------------------------------------------------------------------------------------------
// The quick reaction: a double tap on the object

let lastTap: {host: Element | null, time: number} = {host: null, time: 0};
document.addEventListener('pointerup', event => {
  if (event.pointerType !== 'touch') return;
  const host = (event.target as Element).closest('[data-reactions-host]');
  // A tap on a link, a button, a field or the reactions themselves is theirs.
  if (!host || (event.target as Element).closest('a, button, input, textarea, select, label, [data-reactions], .ck-content img')) {
    lastTap = {host: null, time: 0};
    return;
  }

  const now = event.timeStamp;
  if (lastTap.host === host && now - lastTap.time < DOUBLE_TAP) {
    lastTap = {host: null, time: 0};
    const bar = host.querySelector('[data-reactions][data-reactions-active]');
    if (!bar) return;
    catalog().then(all => {
      const quick = all[0];
      if (quick && (takesNewKinds(bar) || bar.querySelector('[data-reaction="' + CSS.escape(quick.code) + '"]'))) {
        toggle(bar, quick.code);
      }
    });
    return;
  }
  lastTap = {host, time: now};
});
