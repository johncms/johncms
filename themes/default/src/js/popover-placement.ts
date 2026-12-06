// A popover opens downwards, and upwards when its panel does not fit below the button but does
// fit above it better: the menu of the last post on a page would otherwise run past the end of
// the page and make it longer. Sideways it keeps the side its styles give it unless the panel
// would cross an edge there; then it lines up with the other side of the button. The room is what
// is seen of the page — under the top bar, inside any frame that clips or scrolls on its own (the
// messages of a chat) — and is measured anew on every opening, as the page has scrolled since.
import { required } from './dom';

/** The part of the window a panel may take: the edges, as getBoundingClientRect() gives them. */
interface Room {
  top: number;
  bottom: number;
  left: number;
  right: number;
}

const GAP = 8;
const UP = 'site-popover--up';

document.addEventListener('toggle', event => {
  const popover = event.target;
  if (!(popover instanceof HTMLDetailsElement) || !popover.matches('[data-site-popover]')) return;

  const panel = popover.querySelector(':scope > .site-popover__panel');
  if (!panel) return;
  popover.classList.remove(UP);
  for (const property of ['max-block-size', 'left', 'right']) panel.style.removeProperty(property);
  if (!popover.open) return;

  const room = visibleRoom(popover);
  placeVertically(popover, panel, room);
  placeSideways(panel, room);
}, true);

function placeVertically(popover: HTMLDetailsElement, panel: HTMLElement, room: Room): void {
  const button = required(popover, ':scope > summary', HTMLElement).getBoundingClientRect();
  const below = room.bottom - button.bottom - GAP;
  const above = button.top - room.top - GAP;
  if (panel.offsetHeight <= below || above <= below) return;

  popover.classList.add(UP);
  // Taller than the room above as well: it scrolls inside rather than slipping out of sight.
  if (panel.offsetHeight > above) panel.style.maxBlockSize = `${above}px`;
}

function placeSideways(panel: HTMLElement, room: Room): void {
  const rect = panel.getBoundingClientRect();
  if (rect.right > room.right - GAP) {
    // Lined up with the right edge of the button, it grows to the left.
    panel.style.left = 'auto';
    panel.style.right = '0';
  } else if (rect.left < room.left + GAP) {
    panel.style.left = '0';
    panel.style.right = 'auto';
  }
}

/** The part of the window the popover is seen in: below the top bar, within the frames that clip it. */
function visibleRoom(popover: HTMLElement): Room {
  const room: Room = {
    top: Math.max(0, document.querySelector('.site-topbar')?.getBoundingClientRect().bottom ?? 0),
    bottom: window.innerHeight,
    left: 0,
    right: document.documentElement.clientWidth,
  };
  for (let frame = popover.parentElement; frame && frame !== document.body; frame = frame.parentElement) {
    const style = getComputedStyle(frame);
    const rect = frame.getBoundingClientRect();
    if (style.overflowY !== 'visible') {
      room.top = Math.max(room.top, rect.top);
      room.bottom = Math.min(room.bottom, rect.bottom);
    }
    if (style.overflowX !== 'visible') {
      room.left = Math.max(room.left, rect.left);
      room.right = Math.min(room.right, rect.right);
    }
  }

  return room;
}
