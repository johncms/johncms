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
