---
source: 87b1e9cb7e
---

# Routing

Routing in JohnCMS is built on `Johncms\Router\RouteCollection` and `Symfony Routing`.

This page describes the current approach: declaring routes, adding middleware, supported handlers and dispatch.

## Where routes are described

Routes are loaded in this order:

1. `config/routes.php` — global/system routes (reserved for the core)
2. `modules/{vendor}/{name}/config/routes.php` — routes for each module (loaded automatically)

Each module registers its routes in `config/routes.php` inside the module folder. The file is loaded automatically; you do not need to include it manually.

## Basic route example

The `modules/{vendor}/{name}/config/routes.php` file must return a callable:

```php
<?php

declare(strict_types=1);

use Johncms\Router\RouteCollection;
use Mysite\Partners\Application\Controllers\PartnersController;

return static function (RouteCollection $router): void {
    $router->get('/partners', PartnersController::class)->name('partners.index');
    $router->map(['GET', 'POST'], '/feedback', FeedbackController::class)->name('feedback');
};
```

::: warning
**Changed in 10.0.** The file used to receive `Johncms\System\Users\User` as its second argument, and staff routes were declared inside `if ($user->rights >= 7)`. There is now one argument: the route collection is the same for all visitors, and middleware decides who can access it (see “Route access”). Third-party modules must remove the second parameter from the signature and replace the conditions with `permission()` / `RequireAuthMiddleware`.
:::

## Route access

Always declare the route; describe access restrictions next to it.

### Permission for a route

```php
use Mysite\Partners\Application\Services\PartnersPermissions;

$router->get('/admin/partners', PartnersAdminController::class)
    ->name('partners.admin')
    ->permission(PartnersPermissions::MANAGE);
```

`permission()` puts the permission key in the route attribute; the core adds `RequirePermissionMiddleware`, which reads it. A visitor without permission gets **403**; a guest is redirected to `/login`. If hiding the route's existence matters more than an explicit response, use `->permission('...', hidden: true)` to return 404 instead of 403.

The permission must be declared by a module provider (a class implementing `PermissionProviderInterface`), otherwise it cannot be granted in the role editor.

The same setting can be applied to a group. All its routes receive the permission unless they declare their own:

```php
$admin = $router->group('', static function (RouteCollection $router): void {
    $router->get('/admin/partners', PartnersAdminController::class)->name('partners.admin');
    $router->post('/admin/partners', [PartnersAdminController::class, 'save'])->name('partners.admin.save');
});
$admin->permission(PartnersPermissions::MANAGE);
```

### Route for signed-in users only

When no permission is needed, but a session is:

```php
use Johncms\Http\Middleware\RequireAuthMiddleware;

$router->post('/partners/subscribe', SubscribeController::class)
    ->name('partners.subscribe')
    ->addMiddleware(RequireAuthMiddleware::class);
```

### Admin panel section

Declare admin section routes with `->adminArea()` on a group or individual route:

```php
$admin = $router->group('', static function (RouteCollection $router): void {
    $router->get('/admin/partners', PartnersAdminController::class)->name('partners.admin');
});
$admin->permission(PartnersPermissions::MANAGE)->adminArea();
```

This provides the translations used by the admin layout and menu, as well as the first breadcrumb. Without `adminArea()`, the page renders, but the surrounding menu remains in English.

`adminArea()` also puts the page behind the entrance of the panel: the core requires `admin.access` on top of the route's permission and sends a guest to `/admin/login`. `admin.access` itself opens only the dashboard, the visitor's own notifications and signing out — every screen asks for a permission of its own, like `PartnersPermissions::MANAGE` above. So the entrance can be given to the moderator of a single module: the menu shows them only the lines whose screens they may open. The one page of the panel without this check is the sign-in screen, declared with `->withoutAdminAccess()`.

::: warning
Group settings — middleware, `permission()`, `adminArea()` — are **not** passed to a nested group. A group inside another group declares them again.
:::

::: info
**Trailing slash convention.** Routes are usually registered **without** a trailing slash (`/partners`), while links in templates and controllers use one (`/partners/`). Before matching, the request path is normalized (`Johncms\Http\RequestPathNormalizer`): it is decoded and its trailing slash removed, so both forms work.
:::

## Named routes

You can give a route a name with `name()`. The name is used as the route's internal identifier in the system.

```php
$router->map(['GET', 'POST'], '/guestbook', GuestbookController::class)->name('guestbook.index');
```

Use the `module.action` pattern for route names (for example, `guestbook.index`, `guestbook.edit`, `admin.contacts.save`). All built-in modules follow this convention. You can combine `name()` with other methods (`requirements()`, `addMiddleware()`, etc.) in a call chain.

## Parameters and requirements

A route can contain parameters and constraints set with `requirements()`:

```php
$router
    ->map(['GET', 'POST'], '/contacts/{city}/{id}/{street}', ContactsController::class)
    ->defaults([
        'city' => null,
        'id' => null,
        'street' => null,
    ])
    ->requirements([
        'id' => '\\d+',
    ]);
```

Path presets are also supported:

* `{id:number}`
* `{article_code:slug}`
* `{category:path}`

See `modules/*/*/config/routes.php` for examples.

## Language in the address

Usually, visitors choose the page language in the language menu (the `?setlng=` parameter), in their profile, or through their browser settings. The page has one address for all languages. If the page text is translated and each translation needs its own address so search engines can index every language, you can specify the language in the path with the `{_locale}` parameter (the `Route::LOCALE_PARAMETER` constant):

```php
use Johncms\Router\Route;

$router->get('/{_locale}/about', AboutController::class)
    ->requirements([Route::LOCALE_PARAMETER => 'en|ru|uk'])
    ->name('about.localized');
```

A page at this address opens in the language from the path, regardless of the visitor's previous choice, and that language is remembered for subsequent pages, just as after `?setlng=`. A language that is not enabled on the site returns 404. `requirements()` limits the address to languages the page has been translated into; without it, the route will match any one-segment path.

To let search engines associate translations and make the language menu link to them, the page lists them through `Johncms\Seo\AlternateLinks`: the template outputs `<link rel="alternate" hreflang>`, and the language menu links to the translation instead of switching the language of the current address:

```php
use Johncms\Seo\AlternateLinks;

// In the constructor: AlternateLinks $alternateLinks, CanonicalUrlBuilder $canonicalUrls

foreach (['en', 'ru', 'uk'] as $language) {
    $this->alternateLinks->add($language, $this->canonicalUrls->build($request, '/' . $language . '/about/'));
}
// The page for visitors whose language is not among the translations.
$this->alternateLinks->add(AlternateLinks::DEFAULT, $this->canonicalUrls->build($request, '/about/'));
```

For a language the page is not translated into, the menu has a form button rather than a link: search engines would crawl a `?setlng=` link on every page. The form opens the `AlternateLinks::DEFAULT` page with `?setlng=`: on a translated address, the language in the path would override the visitor's choice. Therefore, `DEFAULT` is always needed; without it, the menu switches the language of the current address.

::: warning
Each translation lists the same set of addresses, including its own: a search engine considers the association only when both pages confirm it. Do not create separate addresses for pages where only the interface is translated and the text is the same in all languages; search engines will consider them duplicates.
:::

## Middleware on routes

Middleware is an intermediate handler between a matched route and its handler. It receives `Request`, can check or prepare something, and pass control on with `$next($request)`.

Middleware is commonly used for:

* access checks (permissions, authentication, resource ownership)
* validating required conditions before an action
* logging and other cross-cutting tasks

### Middleware for a specific route

Add middleware to one route:

```php
use Johncms\Modules\Guestbook\Application\Controllers\ClearGuestbookController;
use Johncms\Modules\Guestbook\Application\Middlewares\GuestbookCleanAccessMiddleware;

$router
    ->map(['GET', 'POST'], '/guestbook/clean', ClearGuestbookController::class)
    ->addMiddleware(GuestbookCleanAccessMiddleware::class);
```

You can specify several middleware; they run in the order they were added.

### Middleware for a route group/collection

You can add middleware to a whole collection (for example, a group):

```php
$router->group('/guestbook', static function (\Johncms\Router\RouteCollection $group): void {
    $group->addMiddleware(GuestbookCommonAccessMiddleware::class);

    $group->get('/edit/{id:number}', EditEntryController::class);
    $group->post('/reply/{id:number}', ReplyController::class);
});
```

This middleware applies to every route in the collection.

### Supported middleware types

Middleware can be:

* a class obtained from the container and implementing `Johncms\Router\MiddlewareInterface`
* a callable

The class middleware contract is:

```php
public function handle(Request $request, callable $next): Response;
```

Example middleware class:

```php
<?php

declare(strict_types=1);

namespace Johncms\Modules\Guestbook\Application\Middlewares;

use Johncms\Http\Request;
use Johncms\Router\MiddlewareInterface;
use Symfony\Component\HttpFoundation\Response;

final class GuestbookCleanAccessMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, callable $next): Response
    {
        // Parameters of the matched route are available as request attributes
        $params = $request->attributes->all();

        // If a condition is not met, the chain can be stopped (throw/return)
        // throw new \Johncms\Exceptions\PageNotFoundException();

        return $next($request);
    }
}
```

Example callable middleware:

```php
$router
    ->get('/partners', Mysite\Partners\Application\Controllers\PartnersController::class)
    ->addMiddleware(static function (\Johncms\Http\Request $request, callable $next): \Symfony\Component\HttpFoundation\Response {
        return $next($request);
    });
```

### Execution order

When a matching route is handled, the chain runs in this order:

1. middleware for the collection/group
2. middleware for the route itself
3. route handler

If middleware does not call `$next($request)`, the chain stops and the handler is not called.

## Route cache

The route collection does not depend on the visitor, so it can be built once. In `config/constants.php`:

```php
const CACHE_ROUTES = true;
```

When caching is enabled, routes are exported once to `data/cache/routes.php` (a regular array stored in opcache), and `config/routes.php` files are no longer read on each request. After changing routes, delete the file or run `php system/bin/console cache:clear`.

::: info
The route handler and middleware must then be data: a class name string or an array `[Class::class, 'method']`. A closure cannot be exported; such a route breaks the cache, logs a warning, and the site continues without the cache.
:::

## Supported handlers

A route can specify:

1. An invokable controller (`SomeController::class` with an `__invoke()` method)
2. An array `[ControllerClass::class, 'method']`

In both cases the controller is obtained from the container, so it must be declared in the module's `config/services.php`. `ActionInvoker` and `MiddlewareDispatcher` inside `Johncms\Http\Kernel` invoke it.

## How dispatch works

`Johncms\Http\Kernel` handles the request; `public/index.php` only builds the request and passes it to the kernel.

1. `SymfonyRouteMatcher::dispatch()` normalizes the path and tries to match a route
2. On `FOUND`:
   * route params are added to the request
   * translations for the module that owns the route are loaded
   * the middleware chain runs
   * the handler is called
3. On `METHOD_NOT_ALLOWED`, `405 Method Not Allowed` is returned
4. On `NOT_FOUND`, `pageNotFound()` is called

## Common errors

### 404 Not Found

Causes:

* the path does not match the route pattern
* route params did not meet `requirements`
* the route is not registered in `modules/{vendor}/{name}/config/routes.php`

### 405 Method Not Allowed

Cause:

* the URL was found, but the HTTP method is not allowed for the route (for example, `POST` instead of `GET`).

### Middleware error

Causes:

* the middleware class is not registered in the module's container (`config/services.php`)
* the middleware is not callable and does not implement `MiddlewareInterface`

In this case, `MiddlewareDispatcher` throws `InvalidArgumentException`.

## See also

* [Creating a module](creating-a-module.md)
* [Module structure](structure.md)
* [Configuration files (configs)](../basics/configuration.md)
* [Troubleshooting](../basics/troubleshooting.md)
