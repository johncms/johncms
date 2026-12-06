// A popover opens downwards, and upwards when its panel does not fit below the button but does
// fit above it better: the menu of the last post on a page would otherwise run past the end of
// the page and make it longer. Decided anew each time it opens, as the page has scrolled since.
const GAP = 8;
const UP = 'site-popover--up';

document.addEventListener('toggle', event => {
  const popover = event.target;
  if (!(popover instanceof HTMLDetailsElement) || !popover.matches('[data-site-popover]')) return;

  const panel = popover.querySelector(':scope > .site-popover__panel');
  if (!panel) return;
  popover.classList.remove(UP);
  panel.style.removeProperty('max-block-size');
  if (!popover.open) return;

  const button = popover.querySelector(':scope > summary').getBoundingClientRect();
  const top = document.querySelector('.site-topbar')?.getBoundingClientRect().bottom ?? 0;
  const below = window.innerHeight - button.bottom - GAP;
  const above = button.top - Math.max(0, top) - GAP;
  if (panel.offsetHeight <= below || above <= below) return;

  popover.classList.add(UP);
  // Taller than the room above as well: it scrolls inside rather than slipping under the top bar.
  if (panel.offsetHeight > above) panel.style.maxBlockSize = `${above}px`;
}, true);
