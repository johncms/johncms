// The shipped smilies move. Where many of them stand together each is drawn by its still picture,
// and the one under the pointer or the focus comes alive: the address of the animated picture is in
// data-motion. Nothing moves for those who asked their system for less motion.

const calm = window.matchMedia('(prefers-reduced-motion: reduce)');

/** What the pointer has to be over: the whole tile or button, not the picture alone. */
const HOST = 'button, label, .site-help-smiley';

function move(event: Event, moving: boolean): void {
  if (!(event.target instanceof Element)) return;
  const host = event.target.closest<HTMLElement>(HOST);
  const picture = host?.querySelector<HTMLImageElement>('img[data-motion]');
  if (!host || !picture) return;
  // Between the parts of one tile nothing changes.
  const other = (event as PointerEvent | FocusEvent).relatedTarget;
  if (other instanceof Node && host.contains(other)) return;

  if (!moving) {
    if (picture.dataset.still) picture.src = picture.dataset.still;
  } else if (!calm.matches) {
    picture.dataset.still ??= picture.src;
    picture.src = picture.dataset.motion ?? '';
  }
}

document.addEventListener('pointerover', event => move(event, true));
document.addEventListener('pointerout', event => move(event, false));
document.addEventListener('focusin', event => move(event, true));
document.addEventListener('focusout', event => move(event, false));

export {};
