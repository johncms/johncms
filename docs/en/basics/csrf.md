---
source: 6011d26b55
---

# CSRF protection

CSRF (Cross-Site Request Forgery) is an attack in which another site makes the browser of a visitor send a request to your site on their behalf. The browser attaches the session cookies to it, and to your site it looks like an action of a signed-in user: deleting a post, changing the password, submitting a form.

The protection rests on a token that only your page knows: the form sends it along with the data, and the site compares it with the value of the session. Another site cannot get the token, so its request is rejected.

## How it works in JohnCMS

The check is done by middleware built into the request handling pipeline. It runs before the request reaches the controller and covers all requests with unsafe methods: `POST`, `PUT`, `PATCH`, `DELETE`. `GET` and `HEAD` requests are not checked — they must not change the state of the site.

::: info
Before 10.0 the token was checked by the `Csrf` validation rule, which every controller added itself. Now the check is shared and the rule is removed: there is no need, and no point, to write it in a controller.
:::

The token is accepted in two ways:

* the `csrf_token` form field;
* the `X-CSRF-Token` header — for requests without a form (AJAX with a JSON body, file uploads from the editor).

## The token in a form

Add a hidden field to every form sent with POST:

```twig
<form action="{{ url }}" method="post">
    <input type="hidden" name="csrf_token" value="{{ app.csrf_token }}">
    ...
</form>
```

`app.csrf_token` is available in any template of the site. If there is no form — the action is done by a link, for example — make a small form with a button: a request that changes data must not be done with `GET`.

## The token in JavaScript requests

The layouts of the theme print the token in a meta tag:

```html
<meta name="csrf-token" content="…">
```

In the default theme axios is set up to add the header to all requests by itself — nothing to write. If you send requests another way, take the token from the meta tag yourself:

```javascript
const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

fetch('/my-module/action', {
    method: 'POST',
    headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': token,
    },
    body: JSON.stringify({ id: 42 }),
});
```

A case of its own is file uploads of the CKEditor editor: it sends a request of its own, so the token goes into its settings:

```javascript
simpleUpload: {
    uploadUrl: uploadUrl,
    headers: { 'X-CSRF-Token': token },
}
```

## What happens with a wrong token

The request does not reach the controller and gets a `403` response. Its form depends on who asks:

* an ordinary request of a browser — an error page saying the session has expired and the page needs to be reloaded;
* an AJAX request (`X-Requested-With: XMLHttpRequest`) or a request with `Accept: application/json` — a JSON response like `{"message": "…"}` that the script can show to the user.

Every rejected request is logged with the URL, the method and the `Referer` header — the log makes it easy to find forms that forgot the token.

## Exceptions

Sometimes the check has to be switched off: for example, an endpoint takes requests from an external service that has no token and cannot have one.

### On the route

The main way. The exception is declared next to the route, so it is visible when you read the configuration of the module:

```php
$router->post('/my-module/webhook', WebhookController::class)
    ->name('my-module.webhook')
    ->withoutCsrf();
```

A group of routes has the method too; then it applies to all the routes inside, nested groups included:

```php
$router->group('/api', static function (RouteCollection $group): void {
    $group->post('/items', CreateItemController::class);
})->withoutCsrf();
```

### In the configuration

For entry points whose routes you do not edit, there is a list of paths in `config/csrf.php`:

```php
return [
    'except' => [
        '/legacy/endpoint',
        '/api/*',
    ],
];
```

The paths are compared with the normalized path of the request (without a trailing slash); shell-style masks are allowed.

::: warning
Every exception is protection taken off. Before you add one, make sure the request is protected otherwise: by a signature, an access key, a restriction by address. Requests of your own interface need no exception — passing the header is enough.
:::

## Session and anonymous visitors

The token is created with the session, so a page with a form opens a session even for an anonymous visitor. Keep this in mind when you set up caching on the server side.
