const navigation = document.querySelector('[data-album-navigation]');
if (navigation) {
  const preload = () => {
    if (navigator.connection?.saveData) {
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
    const link = relation && navigation.querySelector('[rel="' + relation + '"]');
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

for (const form of document.querySelectorAll('[data-album-upload]')) {
  const input = form.querySelector('input[type="file"]');
  const preview = form.querySelector('[data-album-upload-preview]');
  let current;
  input.addEventListener('change', () => {
    if (current) {
      URL.revokeObjectURL(current);
    }
    const file = input.files[0];
    preview.hidden = !file?.type.startsWith('image/');
    if (preview.hidden) {
      preview.removeAttribute('src');
      current = undefined;
    } else {
      current = URL.createObjectURL(file);
      preview.src = current;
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
