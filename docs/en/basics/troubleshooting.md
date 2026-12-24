---
source: 917cc6cb30
---

# Troubleshooting

Sometimes, after moving a site to another hosting or after some changes in the code, you may run into errors. Here are the common problems and how to solve them.

### Error 500

This error has many causes, and each one has to be looked at on its own. To know where to start, turn on the output of errors.

Open **config/constants.php** and find these lines:

```php
// Debug mode
const DEBUG = false;
```

Replace false with true:

```php
const DEBUG = true;
```

The text of the error is now shown to those who have the permission to view debug information, such as the supervisor. Other visitors do not see the details.

If there is no text, look at the log in the **data/logs** folder, and then at the error log of the server.

Set it back to `false` when you are done.

### How to look at the value of a variable

The functions `dump()` and `dd()` are available in the PHP code of a module. They come with the CMS, so there is nothing to install:

```php
dump($user);        // print the value and go on
dd($user, $rights); // print the values and stop
```

::: warning
`dump()` and `dd()` do not depend on `DEBUG`: every visitor sees their output. Remove the calls before the code goes to a live site.
:::

Twig templates have a `dump` function of their own:

```twig
{{ dump(user) }}
{{ dump() }} {# every variable of the template #}
```

It works only with `DEBUG = true`. On a site with debugging off, a page with such a call ends in an error, so do not leave it in a finished template.
