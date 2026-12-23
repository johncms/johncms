/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

import { required } from './dom';

/**
 * The pictures of the site open over the page, in the dialog of components/lightbox.twig, which
 * also says how a link asks for it. The links are looked up on the click, so those a live list
 * brings in later need no setting up.
 *
 * In a gallery the arrows of the keyboard, a swipe and a click on the picture lead on, round and
 * round. A click beside the picture and Esc close the dialog.
 */
const LINKS = 'a.image-preview, .image-gallery a.gallery-item';
/** How far a finger goes, in pixels, for a swipe rather than a tap. */
const SWIPE = 50;

const dialog = document.querySelector('dialog[data-lightbox]');

if (dialog instanceof HTMLDialogElement) {
  setUp(dialog);
}

function setUp(dialog: HTMLDialogElement): void {
  const stage = required(dialog, '[data-lightbox-stage]', HTMLElement);
  const loading = required(dialog, '[data-lightbox-loading]', HTMLElement);
  const error = required(dialog, '[data-lightbox-error]', HTMLElement);
  const caption = required(dialog, '[data-lightbox-caption]', HTMLElement);
  const title = required(dialog, '[data-lightbox-title]', HTMLElement);
  const download = required(dialog, '[data-lightbox-download]', HTMLAnchorElement);
  const counter = required(dialog, '[data-lightbox-counter]', HTMLElement);
  const previous = required(dialog, '[data-lightbox-prev]', HTMLButtonElement);
  const next = required(dialog, '[data-lightbox-next]', HTMLButtonElement);

  let links: HTMLAnchorElement[] = [];
  let current = 0;
  let touch: {x: number, y: number} | null = null;

  function show(index: number): void {
    current = (index + links.length) % links.length;
    const link = links[current];

    // An element of its own for every picture: one that arrives late finds itself off the stage.
    const image = new Image();
    image.className = 'site-lightbox__image';
    image.alt = link.title || (link.querySelector('img')?.alt ?? '');
    const settle = (failed: boolean) => {
      if (stage.contains(image)) {
        loading.hidden = true;
        error.hidden = !failed;
        image.hidden = failed;
      }
    };
    image.addEventListener('load', () => settle(false));
    image.addEventListener('error', () => settle(true));
    loading.hidden = false;
    error.hidden = true;
    stage.replaceChildren(image);
    image.src = link.href;

    const original = webAddress(link.dataset.source);
    title.textContent = link.title;
    download.hidden = original === null;
    download.href = original ?? '';
    counter.textContent = `${current + 1} / ${links.length}`;
    caption.hidden = !link.title && original === null && links.length < 2;

    if (links.length > 1) {
      new Image().src = links[(current + 1) % links.length].href;
    }
  }

  function open(link: HTMLAnchorElement): void {
    const gallery = link.matches('.gallery-item') ? link.closest('.image-gallery') : null;
    links = gallery ? Array.from(gallery.querySelectorAll<HTMLAnchorElement>('a.gallery-item')) : [link];
    const single = links.length < 2;
    previous.hidden = next.hidden = counter.hidden = single;
    dialog.classList.toggle('site-lightbox--single', single);
    show(links.indexOf(link));
    // The dialog gives the focus back to what had it; not every browser moves it to a clicked link.
    link.focus({preventScroll: true});
    dialog.showModal();
  }

  /** To the next picture, or to the previous one; a picture on its own stays. */
  function step(by: number): void {
    if (links.length > 1) {
      show(current + by);
    }
  }

  /** The side of the screen the reading goes to: the next picture lies there. */
  const forward = () => document.documentElement.dir === 'rtl' ? -1 : 1;

  document.addEventListener('click', event => {
    const link = (event.target as Element).closest<HTMLAnchorElement>(LINKS);

    // With a key held the link opens in a tab of its own, as any other.
    if (link && !event.defaultPrevented && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
      event.preventDefault();
      open(link);
    }
  });

  previous.addEventListener('click', () => step(-1));
  next.addEventListener('click', () => step(1));
  required(dialog, '[data-lightbox-close]', HTMLButtonElement).addEventListener('click', () => dialog.close());

  dialog.addEventListener('click', event => {
    const target = event.target as Element;

    if (target.closest('button, [data-lightbox-caption]')) {
      return;
    }

    if (target instanceof HTMLImageElement && links.length > 1) {
      step(1);
    } else {
      dialog.close();
    }
  });

  dialog.addEventListener('keydown', event => {
    const side = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;

    if (side !== 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
      event.preventDefault();
      step(side * forward());
    }
  });

  // A picture enlarged with two fingers is moved with one: no swipe then.
  dialog.addEventListener('touchstart', event => {
    const single = event.touches.length === 1 && (window.visualViewport?.scale ?? 1) <= 1.01;
    touch = single ? {x: event.touches[0].clientX, y: event.touches[0].clientY} : null;
  }, {passive: true});
  dialog.addEventListener('touchend', event => {
    const end = event.changedTouches[0];
    const x = touch ? end.clientX - touch.x : 0;
    const y = touch ? end.clientY - touch.y : 0;
    touch = null;

    // The picture follows the finger: moved to the left, it makes room for the one on the right.
    if (Math.abs(x) > SWIPE && Math.abs(x) > Math.abs(y) * 1.5) {
      step(-Math.sign(x) * forward());
    }
  });
  dialog.addEventListener('touchcancel', () => {
    touch = null;
  });

  // Nothing goes on loading behind the page.
  dialog.addEventListener('close', () => stage.replaceChildren());
}

/** The address of the original, when it is one of the web: never a script. */
function webAddress(source: string | undefined): string | null {
  if (!source) {
    return null;
  }

  try {
    const url = new URL(source, document.baseURI);

    return ['http:', 'https:'].includes(url.protocol) ? url.href : null;
  } catch {
    return null;
  }
}
