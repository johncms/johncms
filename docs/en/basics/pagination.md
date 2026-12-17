---
source: f400e1dc31
---

# Pagination

Since 9.9 JohnCMS has its own pagination component, **\Johncms\Http\Pagination**. It replaced the outdated fork `johncms/johncms-pagination` (Laravel `LengthAwarePaginator` / the `->paginate()` method) and the `Tools::displayPagination()` method — both were **removed** in 9.9. All code must use the new component only.

> Upgrading from 9.8, and your modules have `->paginate()`, `LengthAwarePaginator` or `Tools::displayPagination()`? The move to the new component is described in the guide to upgrading from 9.8. It stayed in the [documentation of the 9.9 branch](https://github.com/johncms/documentation/blob/9.9/nachalo-raboty/obnovlenie-s-versii-9.8.md) (in Russian), since 10.0 is reached through 9.9.

## The parts of the component

* **`PaginationFactory`** — a service of the DI container that creates a `Pagination` object from the total number of records. It is injected into controllers through the constructor.
* **`Pagination`** — an immutable object that does not touch the container. It holds the maths of pages (`getOffset()`, `getPerPage()`, `getCurrentPage()`, `getTotalPages()`, `getTotal()`, `hasPages()`), builds the URLs of pages (`getUrl()`), gives the items for a template (`getItems()`) and renders ready HTML (`render()`).
* **`PaginationGuard`** — a service of the DI container that returns the URL to redirect a non-canonical page to. It does not redirect itself (which makes testing easier): the controller calls `redirect()` explicitly.

## In a controller

```php
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;

// In the constructor of the controller: PaginationFactory $paginationFactory, PaginationGuard $paginationGuard

// 1. Build the pagination from the total number of records (a cheap COUNT query).
$pagination = $this->paginationFactory->create($this->listUseCase->count());

// 2. Redirect from non-canonical pages.
$redirectUrl = $this->paginationGuard->redirectUrl($pagination);
if ($redirectUrl !== null) {
    redirect($redirectUrl);
}

// 3. Get the slice of data by the limit/offset of the pagination.
$items = $this->listUseCase->getPage($pagination->getPerPage(), $pagination->getOffset());

// 4. Build the meta data of the page and hand it to the template with the pagination.
$meta = new PageMeta($pageTitle, $pagination->getCurrentPage());
return new ViewResponse('@module/public/index.twig', [
    'title'       => $meta->title,
    'description' => $meta->description,
    'items'       => $items,
    'pagination'  => $pagination->render(),
]);
```

`render()` returns ready markup (`Twig\Markup`), so the template prints it as an ordinary
variable — no `|raw` filter needed:

```twig
{{ pagination }}
```

### The parameters of `PaginationFactory::create()`

```php
create(int $total, ?int $perPage = null, string $pageParamName = 'page', ?int $currentPage = null): Pagination
```

* `total` — the total number of records.
* `perPage` — the size of a page. By default it comes from the settings of the current user (`config->kmess`). Pass it only if the list has a page size of its own.
* `pageParamName` — the name of the GET parameter of the page, `page` by default.
* `currentPage` — the number of the current page. By default it comes from the GET parameter; pass it only outside the HTTP context (in console commands, for example).

## Canonical page URLs

The first page is canonical **without** the `page` parameter: `getUrl(1)` returns a URL without it. `PaginationGuard` brings the other cases to the canonical form:

* `?page=1`, a junk value (`?page=abc`) or `page < 1` → the URL without the `page` parameter;
* `page > totalPages` → the URL of the last page.

If the page is canonical already, `redirectUrl()` returns `null`. Redirects use status 302.

## Use case / repository split

A use case must know neither about rendering HTML nor about the paginator. Access to the data is split into two methods, and the controller controls the slice:

* `count(): int` → a `count*(...)` method of the repository (a `COUNT` query);
* `getPage(int $limit, int $offset): array` → a `get*(..., int $limit, int $offset): Collection` method of the repository, its result mapped to DTOs.

Repositories take explicit `limit`/`offset` and return a `Collection`. The `->paginate()` method must not be used.

## Rendering

* In the usual case call `$pagination->render()` in the controller: the HTML is built from the `system::app/pagination` template (the `default` and `admin` themes).
* For markup of your own or JSON endpoints use `$pagination->getItems()`, an array of items with the raw fields `type`/`page`/`url`/`active`.
* Escaping happens on output: the template escapes the URL itself with `$this->e(...)`. Do not escape the data beforehand in PHP.

## Title and description of the page (PageMeta)

To build the `title` and the meta `description` of paginated pages, use `Johncms\Http\PageMeta`: from the 2nd page on it adds a suffix with the number of the page (the ` — ` separator and the translated word "Page"):

```php
use Johncms\Http\PageMeta;

$meta = new PageMeta($documentTitle, $pagination->getCurrentPage());
// or with a description of its own:
$meta = new PageMeta($documentTitle, $pagination->getCurrentPage(), $description);
```

* The first page stays without the suffix: `title` and `description` do not change.
* If `description` is not passed or is empty, `title` is its base.
