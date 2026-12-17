---
source: f4bbf0667f
---

# The request (Request)

The data of an HTTP request in JohnCMS is the **\Johncms\Http\Request** class. It is a thin wrapper over `Symfony\Component\HttpFoundation\Request`: all the methods of HttpFoundation are there (`getClientIp()`, `isSecure()`, `getPathInfo()`, the bags `query`, `request`, `cookies`, `files`, `headers`, `server`, `attributes`), and the wrapper adds a few short methods for the most common reads.

## How to get the request

A request belongs to one cycle of handling, so it is **not a service of the container**. There is exactly one way to get it: the request is passed to where it is needed.

### In a controller — an argument of the action

Declare a parameter of type `Request`, and the request is passed into it:

```php
<?php

declare(strict_types=1);

namespace Johncms\Modules\MyModule\Application\Controllers;

use Johncms\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class MyController
{
    public function view(Request $request, int $id): Response
    {
        $page = $request->queryInt('page', 1);

        // ...
    }
}
```

The request is matched by the type of the parameter and the route parameters by name, so the order of the arguments does not matter.

Only the actions that actually read the request declare it. An action that only shows a form needs no such parameter.

::: danger
Do not keep the request in the constructor or a property of a controller. Controllers are singletons of the container, so a kept request outlives the cycle it belongs to, and in worker mode the next visitors get an answer built from the data of the first one. For the same reason the private methods of a controller get the request as a parameter.
:::

### In middleware — an argument of `handle()`

```php
public function handle(Request $request, callable $next): Response
{
    // checks/preparation
    return $next($request);
}
```

### In a service that lives longer than a request

The options, in order of preference:

1. take the fact you need as a parameter (the address, the host — see `ClientInfoDTO`);
2. take `Request` as a parameter of the method that reads it, if you need a whole set of fields;
3. read the current request from `Symfony\Component\HttpFoundation\RequestStack`.

The stack is the last resort and is allowed only in `system/src/`; in the Application layer of a module it is the same hidden capture of the request in another form. It is justified when there are dozens of callers and nowhere to pass the request from (`PaginationFactory`, `Theme`, `Environment`).

### In a template — a fact, not the request

A template does not touch the request. The fact it needs comes from a thin service over the stack, and the template resolves that service:

```php
$currentPage = di(\Johncms\Http\CurrentPage::class);

if ($currentPage->isHomePage()) {
    // ...
}
```

::: warning
`di(\Johncms\Http\Request::class)` and `$container->get(Request::class)` throw an exception: there is no such service. If you meet this call in old code or a third-party module, replace it with an argument of the action.
:::

## Data of the query string ($\_GET)

The user opened `http://domain.com/?user_id=123&search=john`:

```php
$userId = $request->queryInt('user_id');          // 123, 0 by default
$page   = $request->queryInt('page', 1);          // 1 when there is no parameter
$search = $request->queryParam('search');         // 'john', '' by default
$ids    = $request->queryInts('ids');             // a list of numbers from ?ids[]=1&ids[]=2
```

The first argument is the name of the query parameter, the second the default value. There is no argument with a filter: the method itself sets the type.

## Data of the request body ($\_POST and JSON)

The `body*` methods read the body of the request whether it came as a form or as JSON:

```php
$name  = $request->body('name');                  // a string, '' by default
$type  = $request->body('type', 'default');
$id    = $request->bodyInt('user_id');            // a number, 0 by default
$files = $request->bodyInts('attached_files');    // a list of numbers
$users = $request->bodyList('users');             // a list without type casting
```

To check whether a key is there (a checkbox of a form, for example):

```php
if ($request->hasBody('subscribe')) {
    // the checkbox is checked
}
```

The method of the request is checked with `isPost()` or the general `isMethod()`:

```php
if ($request->isPost()) {
    // handle the submitted form
}
```

## Malformed data

`queryInt()` and `bodyInt()` are lenient with junk: `?id=abc` returns the default value, not an error. But an array in a scalar parameter (`?id[]=1`) is an attempt to swap the type; it is deliberately not suppressed and turns into a **400 Bad Request** response.

If you need strict semantics, use the bags of HttpFoundation directly — there a wrong value throws an exception:

```php
$id = $request->query->getInt('id');
```

## Strings come trimmed

All strings of the form body and the query string are trimmed (`trim`) by the global `TrimStringsMiddleware` before the controller runs. This holds for reading through the bags directly too. A JSON body is not trimmed.

## Route parameters

Route parameters are not data of the request: they are declared as arguments of the action by name and cast to the type of the argument:

```php
// route: /forum/{id}/page/{page}
public function topic(Request $request, int $id, int $page = 1): Response
```

If needed, all the parameters of the matched route are attributes of the request:

```php
$params = $request->attributes->all();
```

## Cookies, headers and server data

They use the standard bags of HttpFoundation:

```php
$theme     = $request->cookies->get('theme', 'default');
$userAgent = $request->headers->get('User-Agent', '');
$ip        = $request->getClientIp();
$isSecure  = $request->isSecure();
```

## Uploaded files ($\_FILES)

Uploaded files are in the `files` bag. For one field:

```php
$uploaded = $request->files->get('imagefile');
```

For all at once, `$request->files->all()`. A multiple field (`<input type="file" name="photos[]" multiple>`) comes back as a proper list of objects already; there is no need to rebuild the structure of `$_FILES` by hand.

An item of the bag is `Symfony\Component\HttpFoundation\File\UploadedFile`, an HTTP type. It must not leave the HTTP layer: the controller turns it into `\Johncms\Http\UploadedFileDTO` with `\Johncms\Http\UploadedFileMapper`, and from there on — to the use case, services, storage — the DTO is passed.

```php
use Johncms\Http\UploadedFileMapper;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class PhotoUploadController
{
    public function __construct(
        private readonly SavePhotoUseCase $savePhotoUseCase,
        private readonly UploadedFileMapper $uploadedFileMapper,
    ) {
    }

    public function upload(Request $request, int $albumId): Response
    {
        $uploaded = $request->files->get('imagefile');
        if (! $uploaded instanceof UploadedFile) {
            // no file came or the upload failed
        }

        $this->savePhotoUseCase->execute(
            $albumId,
            $this->uploadedFileMapper->fromUploadedFile($uploaded),
            $request->body('description'),
        );

        // ...
    }
}
```

The DTO itself can check that the upload succeeded and move the file, so the original HTTP object is not needed further:

```php
if (! $file->isValid()) {
    throw new RuntimeException('File upload error');
}

$file->moveTo(UPLOAD_PATH . 'photos/' . $newName);
```

The fields of the DTO: `clientName`, `mimeType`, `size`, `tmpPath`, `error`.

::: danger
The examples show a simple way of saving files, without checking the allowed types and sizes. Never use the name of the file sent by the client as its name on disk — generate your own.
:::
