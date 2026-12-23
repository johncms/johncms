import { required } from './dom';

const navigation = document.querySelector('[data-album-navigation]');
if (navigation) {
  const preload = () => {
    // The Network Information API, in Chromium alone: the visitor asked to spare the data.
    if ((navigator as Navigator & {connection?: {saveData: boolean}}).connection?.saveData) {
      return;
    }
    for (const link of navigation.querySelectorAll('[data-album-preload]')) {
      if (link.dataset.albumPreload) {
        const thumbnail = new Image();
        thumbnail.src = link.dataset.albumPreload;
      }
    }
  };
  if (document.readyState === 'complete') {
    preload();
  } else {
    window.addEventListener('load', preload, {once: true});
  }

  document.addEventListener('keydown', event => {
    if (event.defaultPrevented || event.metaKey || event.ctrlKey || event.altKey || event.shiftKey
      || (event.target instanceof Element && event.target.closest('input, textarea, select, [contenteditable]'))
      || document.querySelector('dialog[open]')) {
      return;
    }

    const rtl = document.documentElement.dir === 'rtl';
    const previous = rtl ? 'ArrowRight' : 'ArrowLeft';
    const next = rtl ? 'ArrowLeft' : 'ArrowRight';
    const relation = event.key === previous ? 'prev' : event.key === next ? 'next' : null;
    const link = relation && (navigation.querySelector('a[rel="' + relation + '"]') as HTMLAnchorElement | null);
    if (link) {
      event.preventDefault();
      location.assign(link.href);
    }
  });
}

function showMissing(image: HTMLImageElement): void {
  image.hidden = true;
}
document.addEventListener('error', event => {
  if (event.target instanceof HTMLImageElement && event.target.hasAttribute('data-album-image')) {
    showMissing(event.target);
  }
}, true);

for (const image of document.querySelectorAll('img[data-album-image]')) {
  if (image.complete && !image.naturalWidth) {
    showMissing(image);
  }
}

for (const form of document.querySelectorAll('[data-album-access-form]')) {
  const password = required(form, '[data-album-password]', HTMLElement);
  const passwordField = required(password, 'input', HTMLInputElement);
  const update = () => {
    const needed = form.querySelector('input[name="access"]:checked')?.value === '2';
    password.hidden = !needed;
    passwordField.disabled = !needed;
  };
  form.addEventListener('change', update);
  update();
}

// The file field of the upload form becomes a drop area that shows the chosen photo.
for (const form of document.querySelectorAll('[data-album-upload]')) {
  const drop = required(form, '[data-album-drop]', HTMLElement);
  const input = required(drop, 'input[type="file"]', HTMLInputElement);
  const zone = required(drop, '[data-album-drop-zone]', HTMLElement);
  const preview = required(zone, 'img[data-album-upload-preview]', HTMLImageElement);
  const name = required(zone, '[data-album-drop-name]', HTMLElement);
  let current: string | undefined;

  drop.classList.add('site-album-drop--enhanced');
  zone.hidden = false;

  const show = () => {
    if (current) {
      URL.revokeObjectURL(current);
      current = undefined;
    }
    const file = input.files?.[0];
    const image = Boolean(file?.type.startsWith('image/'));
    zone.classList.toggle('site-album-drop__zone--filled', Boolean(file));
    preview.hidden = !image;
    if (file && image) {
      current = URL.createObjectURL(file);
      preview.src = current;
    } else {
      preview.removeAttribute('src');
    }
    name.hidden = !file;
    name.textContent = file ? file.name : '';
  };
  input.addEventListener('change', show);

  zone.addEventListener('dragover', event => {
    event.preventDefault();
    zone.classList.add('site-album-drop__zone--over');
  });
  zone.addEventListener('dragleave', () => zone.classList.remove('site-album-drop__zone--over'));
  zone.addEventListener('drop', event => {
    event.preventDefault();
    zone.classList.remove('site-album-drop__zone--over');
    if (event.dataTransfer?.files.length) {
      input.files = event.dataTransfer.files;
      show();
    }
  });
}

// On a phone the collections are one scrolling row: bring the current one into view.
const currentCollection = document.querySelector('.site-album-filters [aria-current="page"]');
if (currentCollection) {
  const row = currentCollection.parentElement;
  if (row && row.scrollWidth > row.clientWidth) {
    row.scrollLeft = currentCollection.offsetLeft - row.offsetLeft - (row.clientWidth - currentCollection.offsetWidth) / 2;
  }
}
