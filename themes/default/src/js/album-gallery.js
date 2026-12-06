const navigation = document.querySelector('[data-album-navigation]');
if (navigation) {
  const preload = () => {
    if (/** @type {{connection?: {saveData: boolean}}} */ (navigator).connection?.saveData) {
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
      || document.querySelector('.mfp-wrap')) {
      return;
    }

    const rtl = document.documentElement.dir === 'rtl';
    const previous = rtl ? 'ArrowRight' : 'ArrowLeft';
    const next = rtl ? 'ArrowLeft' : 'ArrowRight';
    const relation = event.key === previous ? 'prev' : event.key === next ? 'next' : null;
    const link = relation && /** @type {HTMLAnchorElement | null} */ (navigation.querySelector('a[rel="' + relation + '"]'));
    if (link) {
      event.preventDefault();
      location.assign(link.href);
    }
  });
}

function showMissing(image) {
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
  const password = form.querySelector('[data-album-password]');
  const update = () => {
    const needed = form.querySelector('input[name="access"]:checked')?.value === '2';
    password.hidden = !needed;
    password.querySelector('input').disabled = !needed;
  };
  form.addEventListener('change', update);
  update();
}

// The file field of the upload form becomes a drop area that shows the chosen photo.
for (const form of document.querySelectorAll('[data-album-upload]')) {
  const drop = form.querySelector('[data-album-drop]');
  const input = drop.querySelector('input[type="file"]');
  const zone = drop.querySelector('[data-album-drop-zone]');
  const preview = zone.querySelector('img[data-album-upload-preview]');
  const name = zone.querySelector('[data-album-drop-name]');
  let current;

  drop.classList.add('site-album-drop--enhanced');
  zone.hidden = false;

  const show = () => {
    if (current) {
      URL.revokeObjectURL(current);
      current = undefined;
    }
    const file = input.files[0];
    const image = Boolean(file?.type.startsWith('image/'));
    zone.classList.toggle('site-album-drop__zone--filled', Boolean(file));
    preview.hidden = !image;
    if (image) {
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
  if (row.scrollWidth > row.clientWidth) {
    row.scrollLeft = currentCollection.offsetLeft - row.offsetLeft - (row.clientWidth - currentCollection.offsetWidth) / 2;
  }
}
