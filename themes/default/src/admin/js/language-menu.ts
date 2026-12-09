/**
 * The language menu of the top bar. Its links are ?setlng=<code>, which drops the rest of the
 * query of the page; here they keep it — the filters of a list, the page of it. The server keeps
 * the language and sends the visitor back to the address without setlng.
 */
document.addEventListener('click', function (event) {
  const link = (event.target as Element).closest('[data-language-link]');
  if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
    return;
  }

  event.preventDefault();
  const url = new URL(window.location.href);
  url.searchParams.set('setlng', link.dataset.languageLink ?? '');
  window.location.assign(url.toString());
});
