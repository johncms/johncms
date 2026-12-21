import { Modal } from 'bootstrap';
import { clampCrop, initialCrop, moveCrop, resizeCrop, sizeAt, turnCrop, zoomOf, type Crop } from './avatar-crop';
import { csrfHeaders } from './csrf';
import { required } from './dom';
import { toast } from './toast';

/**
 * Cropping an avatar in the browser (profile/public/components/avatar-cropper.twig). A link marked
 * data-avatar-upload asks for a file, the dialog shows it under a round frame, and the square in
 * the frame is sent. A photo of a phone therefore never meets the size limit of an upload. The
 * page stays as it is, so what was typed into the profile form is not lost.
 *
 * The server crops and re-encodes whatever comes in, so nothing here is relied on. The texts come
 * from the template.
 */
const OUTPUT = 400;
// A large photo is worked on at this size: phones run out of memory on a canvas of the full one.
const WORKING = 2400;
const KEYS: Record<string, [number, number]> = {ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1]};
const STEP = 0.02;

const root = document.querySelector<HTMLElement>('[data-avatar-cropper]');
if (root) {
  setUp(root);
}

function setUp(root: HTMLElement): void {
  const modal = new Modal(root);
  const file = required(root, '[data-avatar-file]', HTMLInputElement);
  const stage = required(root, '[data-avatar-stage]', HTMLElement);
  const view = required(stage, 'canvas', HTMLCanvasElement);
  const zoom = required(root, '[data-avatar-zoom]', HTMLInputElement);
  const rotate = required(root, '[data-avatar-rotate]', HTMLButtonElement);
  const save = required(root, '[data-avatar-save]', HTMLButtonElement);
  const error = required(root, '[data-avatar-error]', HTMLElement);
  const previews = [...root.querySelectorAll<HTMLCanvasElement>('canvas[data-avatar-preview]')];
  const pointers = new Map<number, {x: number, y: number}>();

  let picture: HTMLCanvasElement | null = null;
  let crop: Crop = {x: 0, y: 0, size: 1};
  let opener: HTMLElement | null = null;
  let frame = 0;

  const draw = () => {
    frame = 0;
    if (!picture) return;
    const ratio = window.devicePixelRatio || 1;
    paint(view, picture, crop, Math.round(stage.clientWidth * ratio));
    for (const preview of previews) {
      paint(preview, picture, crop, Math.round(Number(preview.dataset.avatarPreview) * ratio));
    }
  };

  const show = (next: Crop) => {
    if (!picture) return;
    crop = next;
    zoom.value = String(Math.round(zoomOf(crop, picture) * 100));
    frame ||= requestAnimationFrame(draw);
  };

  const fail = (message: string | undefined) => {
    error.textContent = message ?? '';
    error.hidden = !message;
  };

  document.addEventListener('click', event => {
    const link = (event.target as Element).closest<HTMLElement>('[data-avatar-upload]');
    if (!link) return;
    event.preventDefault();
    opener = link;
    file.click();
  });

  file.addEventListener('change', async () => {
    const chosen = file.files?.[0];
    // The same file chosen again has to be a change too.
    file.value = '';
    if (!chosen) return;

    try {
      picture = await open(chosen);
    } catch {
      toast(root.dataset.errorOpen, {type: 'error'});
      return;
    }

    fail('');
    show(initialCrop(picture));
    modal.show();
  });

  // The stage has a width only once the dialog is on the page.
  root.addEventListener('shown.bs.modal', () => {
    draw();
    stage.focus();
  });
  root.addEventListener('hidden.bs.modal', () => {
    picture = null;
    pointers.clear();
    opener?.focus();
  });
  window.addEventListener('resize', () => {
    if (picture) frame ||= requestAnimationFrame(draw);
  });

  const place = (event: MouseEvent) => {
    const box = stage.getBoundingClientRect();

    return {x: (event.clientX - box.left) / box.width, y: (event.clientY - box.top) / box.height};
  };

  stage.addEventListener('pointerdown', event => {
    if (event.pointerType === 'mouse' && event.button !== 0) return;
    stage.setPointerCapture(event.pointerId);
    pointers.set(event.pointerId, place(event));
  });

  stage.addEventListener('pointermove', event => {
    const before = pointers.get(event.pointerId);
    if (!before || !picture) return;
    const now = place(event);
    const other = [...pointers].find(([id]) => id !== event.pointerId)?.[1];
    pointers.set(event.pointerId, now);

    if (!other) {
      show(moveCrop(crop, picture, now.x - before.x, now.y - before.y));
      return;
    }

    // Two fingers: their distance zooms around the middle between them, and the middle moves.
    const stretch = Math.hypot(now.x - other.x, now.y - other.y) / (Math.hypot(before.x - other.x, before.y - other.y) || 1);
    const moved = moveCrop(crop, picture, (now.x - before.x) / 2, (now.y - before.y) / 2);
    show(resizeCrop(moved, picture, crop.size / (stretch || 1), (now.x + other.x) / 2, (now.y + other.y) / 2));
  });

  for (const type of ['pointerup', 'pointercancel'] as const) {
    stage.addEventListener(type, event => pointers.delete(event.pointerId));
  }

  stage.addEventListener('wheel', event => {
    if (!picture) return;
    event.preventDefault();
    const {x, y} = place(event);
    // A wheel that counts in lines sends 3 where one that counts in pixels sends about 100.
    const delta = event.deltaMode === WheelEvent.DOM_DELTA_LINE ? event.deltaY * 33 : event.deltaY;
    show(resizeCrop(crop, picture, crop.size * Math.exp(Math.max(-200, Math.min(200, delta)) / 500), x, y));
  }, {passive: false});

  stage.addEventListener('keydown', event => {
    if (!picture || event.ctrlKey || event.metaKey || event.altKey) return;
    const move = KEYS[event.key];
    if (move) {
      const step = event.shiftKey ? STEP * 5 : STEP;
      show(moveCrop(crop, picture, move[0] * step, move[1] * step));
    } else if (event.key === '+' || event.key === '=') {
      show(resizeCrop(crop, picture, crop.size / 1.1));
    } else if (event.key === '-') {
      show(resizeCrop(crop, picture, crop.size * 1.1));
    } else {
      return;
    }
    event.preventDefault();
  });

  zoom.addEventListener('input', () => {
    if (picture) show(resizeCrop(crop, picture, sizeAt(Number(zoom.value) / 100, picture)));
  });

  rotate.addEventListener('click', () => {
    if (!picture) return;
    const turned = turnCrop(crop, picture);
    picture = turn(picture);
    show(clampCrop(turned, picture));
  });

  save.addEventListener('click', async () => {
    if (!picture) return;
    save.disabled = true;
    fail('');
    try {
      const result = await send(root.dataset.avatarCropper ?? '', picture, crop);
      if (result.url) {
        const url = result.url;
        // The visitor's own avatar stands in the header as well.
        const images = 'img[data-avatar-image]' + (root.dataset.avatarOwn === undefined ? '' : ', img.site-avatar');
        document.querySelectorAll<HTMLImageElement>(images).forEach(image => { image.src = url; });
        document.querySelectorAll<HTMLElement>('[data-avatar-delete]').forEach(button => { button.hidden = false; });
        modal.hide();
        toast(result.message);
      } else {
        fail(result.message ?? root.dataset.errorUpload);
      }
    } catch {
      fail(root.dataset.errorUpload);
    } finally {
      save.disabled = false;
    }
  });
}

function canvas(width: number, height: number): [HTMLCanvasElement, CanvasRenderingContext2D] {
  const element = document.createElement('canvas');
  element.width = width;
  element.height = height;

  return [element, context(element)];
}

function context(element: HTMLCanvasElement): CanvasRenderingContext2D {
  const found = element.getContext('2d');
  if (!found) throw new Error('The browser gives no canvas to draw on.');
  found.imageSmoothingQuality = 'high';

  return found;
}

function paint(target: HTMLCanvasElement, picture: HTMLCanvasElement, crop: Crop, size: number): void {
  // Setting the size clears the canvas too.
  target.width = target.height = size;
  context(target).drawImage(picture, crop.x, crop.y, crop.size, crop.size, 0, 0, size, size);
}

/** The picture of a file, upright (an img follows its EXIF orientation) and of a size to work with. */
async function open(file: File): Promise<HTMLCanvasElement> {
  const url = URL.createObjectURL(file);
  try {
    const image = new Image();
    image.src = url;
    await image.decode();
    // An SVG may have no size of its own.
    if (!image.naturalWidth || !image.naturalHeight) throw new Error('The picture has no size.');
    const scale = Math.min(1, WORKING / Math.max(image.naturalWidth, image.naturalHeight));
    const width = Math.max(1, Math.round(image.naturalWidth * scale));
    const height = Math.max(1, Math.round(image.naturalHeight * scale));
    const [element, drawing] = canvas(width, height);
    drawing.drawImage(image, 0, 0, width, height);

    return element;
  } finally {
    URL.revokeObjectURL(url);
  }
}

/** The picture turned a quarter to the left. */
function turn(picture: HTMLCanvasElement): HTMLCanvasElement {
  const [element, drawing] = canvas(picture.height, picture.width);
  drawing.translate(0, picture.width);
  drawing.rotate(-Math.PI / 2);
  drawing.drawImage(picture, 0, 0);

  return element;
}

async function send(url: string, picture: HTMLCanvasElement, crop: Crop): Promise<{url?: string, message?: string}> {
  // A small picture is sent as it is, not blown up.
  const size = Math.max(1, Math.min(OUTPUT, Math.round(crop.size)));
  const [element] = canvas(size, size);
  paint(element, picture, crop, size);
  // PNG: the server compresses the avatar, and twice would show.
  const blob = await new Promise<Blob | null>(resolve => element.toBlob(resolve, 'image/png'));
  if (!blob) throw new Error('The picture could not be written.');

  const body = new FormData();
  body.append('imagefile', blob, 'avatar.png');
  const response = await fetch(url, {
    method: 'POST',
    body,
    headers: {...csrfHeaders(), 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'},
  });

  return await response.json() as {url?: string, message?: string};
}
