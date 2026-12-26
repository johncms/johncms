# Pagination, Page Meta & Canonical URLs

## Page Title and Description with Pagination

Use `Johncms\Http\PageMeta` to build the document `title` and meta `description` for paginated pages. It appends the page suffix automatically from page 2 onward.

```php
use Johncms\Http\PageMeta;

$meta = new PageMeta($documentTitle, $page);
// or with explicit description:
$meta = new PageMeta($documentTitle, $page, $description);

$this->render->addData([
    'title'       => $meta->title,
    'page_title'  => __('Page Heading'),
    'description' => $meta->description,
]);
```

Rules:

* Page 1 receives no suffix — `title` and `description` stay unchanged.
* If `description` is omitted, empty, or the same as `title`, the page gets **no** description:
  one that repeats the title tells a search engine nothing, and without one it builds the snippet
  from the text of the page. Do not pass the title in its place.
* A description taken from what a user wrote (a post, an article, the description of a file) goes
  through `Johncms\Content\DescriptionExcerpt` first: it keeps the words, drops code, quotes,
  video and links, and cuts at a word.
* A title and a description an administrator writes by hand are `Johncms\Seo\MetaTags`: nullable
  columns `meta_title` and `meta_description`, checked by `MetaTagsValidator`, edited with
  `@admin/components/ui/meta-tags.twig`. They stand in for the arguments of `PageMeta` only; the
  heading, the breadcrumbs and JSON-LD keep the name and the text of the page.
* The separator is ` — ` (em dash with spaces), followed by the translated word "Page" from `d__('system', 'Page')`.

## Canonical URL

Every public page that a guest can open and a search engine can index passes an absolute
`canonical` to its template; `@theme/layouts/base.twig` prints the `<link rel="canonical">`.
Build it with `Johncms\Http\CanonicalUrlBuilder` (DI service), never by gluing
`config('johncms.homeurl')` or `SiteBaseUrl` to a path by hand: the builder takes the site address
from `SiteBaseUrl`, so every page agrees on the scheme and host.

```php
use Johncms\Http\CanonicalUrlBuilder;

// in constructor: CanonicalUrlBuilder $canonicalUrls

// A page without pagination.
'canonical' => $this->canonicalUrls->build($request, '/help/smilies/'),

// A paginated list: page 1 has no `page` parameter, a later page puts it after the filters.
'canonical' => $this->canonicalUrls->buildPaginated(
    $request,
    '/downloads/search/',
    $pagination->getCurrentPage(),
    ['search' => $query],
),
```

Rules:

* **Path form.** A page path ends with `/`: `/library/`, `/library/new/`, `/downloads/top/commented/`.
  The router accepts a path with or without the slash (routes are declared without it, see
  `RequestPathNormalizer`), so the canonical is what tells search engines which one counts. A GET
  of a page without the slash its canonical has is answered with a 301 to the address with it,
  query kept (`CanonicalSlashRedirect`, run by the kernel): name the canonical and the redirect
  comes with it. Links to the page in templates, redirects and requests in tests use the same
  form. Endpoints that are not pages (POST actions, file downloads, JSON) are out of this rule.
* **Query parameters are explicit.** Pass only the parameters that select different content (a
  search query, a filter, a non-default sort). Never copy `$request->query`: tracking tags,
  junk and default values must not make a second address of the same page. Leave a default out
  (`sort=time&order=desc` in downloads, `sort=read` in the library top) — the address without it
  is the canonical one. Keep the order of the parameters stable.
* **The page parameter.** Use `buildPaginated()` with the current page from `Pagination`, not the
  raw query value. A list whose pagination uses another parameter name (a discussion under a text)
  passes it as `pageParam:`.
* **Where it is not set.** A page only a signed-in user opens (personal lists, staff areas,
  confirmation screens of an action) needs no canonical: no search engine sees it. Leave it out
  when the page is a controller of its own; when one controller serves a public page and a closed
  one alike (the guestbook and the club of the staff), keep the canonical for both rather than add
  a condition — on a closed page it does no harm. A page
  of search results gets `<meta name="robots" content="noindex,follow">` in its `meta` block and a
  canonical with the search query; the empty form points to the path without parameters.
* **A feed with the newest first and no stable pages** (the guestbook) keeps only its first page in
  the index: every new entry moves the older ones on, so what a search engine found on `?page=7` is
  soon on another page. The later pages get `noindex,follow` and keep a canonical of their own — not
  one to page 1, which they are no copies of. Do not close them in `robots.txt` as well: a page that
  is not crawled never shows its `noindex`.
* An error page (404, access denied) gets no canonical.

## Pagination

Use `Johncms\Http\Pagination` for all paginated lists in new and refactored code. **Do not use** the legacy fork `johncms/johncms-pagination` (Laravel `LengthAwarePaginator` / `->paginate()`) — it is being removed.

Components:

* `PaginationFactory` (DI service) — builds a `Pagination` from a total count. Inject it into controllers.
* `Pagination` — immutable, no service-locator: holds page math (`getOffset()`, `getPerPage()`, `getCurrentPage()`, `getTotalPages()`, `hasPages()`), builds URLs (`getUrl()`), exposes items (`getItems()`), and renders the template (`render()`).
* `PaginationGuard` (DI service) — returns a `PaginationRedirect` (URL and status) for non-canonical pages; it does **not** redirect itself (keeps it testable). The controller calls `redirect()` explicitly and passes the status on.

### Controller flow

```php
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;

// in constructor: PaginationFactory $paginationFactory, PaginationGuard $paginationGuard

// 1. Build pagination from the total count (a cheap COUNT query in the use case/repository).
$pagination = $this->paginationFactory->create($this->listUseCase->count());

// 2. Canonical-page guard — only on the GET/render branch, never after a POST action.
if ($this->request->getMethod() !== 'POST') {
    $pageRedirect = $this->paginationGuard->redirect($pagination);
    if ($pageRedirect !== null) {
        redirect($pageRedirect->url, $pageRedirect->status);
    }
}

// 3. Fetch the page slice with offset/limit from pagination.
$items = $this->listUseCase->getPage($pagination->getPerPage(), $pagination->getOffset());

// 4. Build meta from the resolved current page and render the HTML pagination.
$meta = new PageMeta($pageTitle, $pagination->getCurrentPage());
return $this->render->render('module::index', [
    'items'      => $items,
    'pagination' => $pagination->render(),
    // ...
]);
```

`PaginationFactory::create(int $total, ?int $perPage = null, string $pageParamName = 'page', ?int $currentPage = null)`:

* `perPage` defaults to the current user's `config->kmess`. Pass an explicit value only when the list has its own page size.
* `currentPage` defaults to the `page` query parameter; pass it explicitly only in non-HTTP contexts.

### Repository / use case split

The use case must **not** know about HTML rendering or the Laravel paginator. Split data access into two methods so the controller controls slicing:

* `count(): int` → repository `count*(...)` (a `COUNT` query).
* `getPage(int $limit, int $offset): array` → repository `get*(..., int $limit, int $offset): Collection`, mapped to DTOs.

Repositories take explicit `limit`/`offset` and return `Collection`; never call `->paginate()`.

### Rules

* Page 1 is canonical without a `page` query parameter; `getUrl(1)` strips the parameter (handled by `PaginationGuard`: `?page=1`, junk, or `page < 1` → URL without `page`; `page > totalPages` → last page).
* Escape on output: `Pagination` items carry raw `type`/`page`/`url`/`active`, and
  `@theme/components/pagination.twig` prints them — autoescape does the rest. Do not pre-escape in PHP.
* `render()` returns `Twig\Markup`, so a template prints it with `{{ pagination }}` and needs no
  `|raw`. Render in the controller/template (or use `getItems()` for custom markup / JSON
  endpoints), never inside the use case.
* `render(withRange: true)` also says which records the page shows out of how many ("Showing 21–40
  of 151") beside the links. Use it for a long list whose total is not in sight at its end (the news
  of a section); a short list or one that shows its total next to the links leaves it off.
* Redirect statuses differ by how long the answer holds. `?page=1` and a malformed value never
  become a page of their own, so they move with 301. A page past the end may appear once the list
  grows, so it moves with 302: a browser keeps a 301 in its cache and would go on redirecting after
  the page exists.

## Link previews and structured data

* **Open Graph is printed by the layout**, from what the page already passes: `og:url` is the
  `canonical`, `og:title` the `title`, `og:description` the `description`. A page without a
  canonical gets no Open Graph tags. A controller adds only what the layout cannot know:
  `og_type` (`article` for a text; `website` when left out) and `og_image` (a picture of the
  page, a path or a URL; without it — `johncms.og_image`, then the logo of the site, then the
  icon of the theme).
* **JSON-LD goes through `Johncms\Seo\StructuredData`** (DI service, cleared after each request):
  the controller adds schema.org nodes as arrays without `@context`, and the layout prints them as
  one `@graph`. Do not write `<script type="application/ld+json">` in a template: the runtime
  encodes the graph so that the text of a user cannot close the script.
* **An author is `Johncms\Seo\PersonSchema::of($name, $userId)`**: it adds the address of the profile
  when a guest may open it (`johncms.public_profiles`, the choice of the member) and only then.
* Put in a node only what the page shows, and the text of a user only as plain text through
  `DescriptionExcerpt`, or `Johncms\Content\RenderedText` where the whole text is asked for (the
  posts of a topic): it takes the markup already rendered. Use absolute URLs (`CanonicalUrlBuilder`).
* The breadcrumbs are added to the graph by the layout itself, from `NavChain`, on every page with
  a canonical: a `BreadcrumbList` in JSON-LD, the only form Yandex builds them from. Do not add one
  in a controller, and do not put RDFa or microdata of it back into `components/breadcrumbs.twig`.
* A file of the downloads is a neutral `CreativeWork`: the downloads cannot tell a program from a
  song. A module that knows what some files are implements
  `Johncms\Modules\Downloads\Application\StructuredData\FileSchemaExtensionInterface` and tags it
  `johncms.downloads.file_schema`.

## Translations of a page

* **One address per page is the rule.** The language a visitor picks (`?setlng=`, the profile,
  the browser) changes the interface, not the address. A page whose interface alone is
  translated never gets an address per language: a search engine takes those for copies.
* **A page whose text is translated** may serve each translation at an address of its own: the
  route names the language with `{_locale}` (`Route::LOCALE_PARAMETER`) and limits it in
  `requirements()`. The kernel opens the page in that language, keeps it as the choice of the
  visitor and answers 404 for a language the site does not offer.
* **Such a page lists its translations through `Johncms\Seo\AlternateLinks`** (DI service, cleared
  after each request): absolute addresses by language, plus `AlternateLinks::DEFAULT` for the page
  of a visitor whose language none of them is. The layout prints `<link rel="alternate" hreflang>`
  and `og:locale:alternate` on a page with a canonical, and the language menu leads to a
  translation; a language without one is a button of a GET form that opens the `DEFAULT` page with
  `?setlng=`, since a translated address would override the choice. Never print a link with
  `?setlng=` on a public page: a search engine crawls it on every page of the site. Every translation lists the
  same set, itself included, `DEFAULT` too. The menu turns an address of the site into its path,
  so the visitor keeps the host and the port they opened the site at; `hreflang` stays absolute.
* The sitemap names them too: `SitemapUrlEntry::$alternates`, the same set on every translation.
* The home page takes its canonical from the address it is served at, and its title and
  description from the first `HomepageMetaProviderInterface` that answers, before the settings.
