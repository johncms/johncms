// The pictures of the site open in a lightbox: galleries and single pictures in a text.
// Magnific Popup expects HTML for a caption, loading state and error.
/** What Magnific Popup hands the caption: the link it opened the picture from. */
interface LightboxItem {
  el: JQuery;
}

function textHtml(value: string): string {
  const container = document.createElement('div');
  container.textContent = value;
  return container.innerHTML;
}

function caption(item: LightboxItem, downloadLabel: string): string {
  const title = document.createElement('span');
  title.textContent = item.el.attr('title') || '';
  const source = item.el.attr('data-source');
  if (!source) {
    return title.innerHTML;
  }

  let url;
  try {
    url = new URL(source, window.location.href);
  } catch {
    return title.innerHTML;
  }
  if (!['http:', 'https:'].includes(url.protocol)) {
    return title.innerHTML;
  }

  const link = document.createElement('a');
  link.href = url.href;
  link.target = '_blank';
  link.rel = 'noopener';
  link.className = 'image-source-link';
  link.textContent = downloadLabel;
  title.append(title.textContent ? ' · ' : '', link);
  return title.innerHTML;
}

$(function () {
  const {lightboxDownload, lightboxLoading, lightboxError} = document.body.dataset;
  const image = {
    verticalFit: true,
    tError: textHtml(lightboxError || 'The image could not be loaded.'),
    titleSrc: (item: LightboxItem) => caption(item, lightboxDownload || 'Download')
  };
  const zoom = {
    enabled: true,
    duration: 300,
    opener: (element: JQuery) => element.find('img')
  };

  // A gallery is set up once; the posts and comments a live list brings hold new ones.
  const setUpGalleries = (root: Element | Document) => $(root).find('.image-gallery').not('[data-lightbox-ready]').each(function () {
    this.dataset.lightboxReady = '1';
    $(this).magnificPopup({
      delegate: '.gallery-item',
      type: 'image',
      tLoading: textHtml(lightboxLoading || 'Loading image…'),
      mainClass: 'mfp-img-mobile',
      gallery: {
        enabled: true,
        navigateByImgClick: true,
        preload: [0, 1]
      },
      image,
      zoom
    });
  });
  setUpGalleries(document);
  document.addEventListener('live-list:update', event => {
    if (event.target instanceof Element) setUpGalleries(event.target);
  });

  // A single picture that arrives later in a live comment uses the same options.
  $(document.body).magnificPopup({
    delegate: '.image-preview',
    type: 'image',
    tLoading: textHtml(lightboxLoading || 'Loading image…'),
    image,
    zoom
  });
});
