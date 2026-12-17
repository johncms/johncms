---
source: 8125e89171
description: How to safely display HTML written by a user
---

# HTML sanitization (sanitizer)

If users can write formatted text — a forum post, article, or file description — do not display it as is. Along with formatting, it can contain things that run in another visitor's browser: `<script>`, event handlers such as `onerror`, or links with the `javascript:` scheme. The sanitizer removes these.

::: info
Text displayed as page content, such as a forum post, comment, or article, is cleaned by the [content pipeline](content-pipeline.md), not by a separate sanitizer call. The pipeline cleans the markup and renders media and smilies. This page covers other cases where a value is cleaned but not displayed as content.
:::

## The main rule

**Clean on output, not on save.** Store text in the database exactly as the author wrote it. This lets you change sanitization rules without rewriting saved data and does not break editing.

::: danger
Do not apply `htmlspecialchars()` to data on its way into the database or add a `SpecialChars` cast to a model. Escaping on save causes double escaping on the page: the visitor sees `&lt;b&gt;` instead of bold text.
:::

## How to use it

Inject `Johncms\Security\HtmlSanitizerInterface` through the constructor and pass text to `sanitize()`:

```php
<?php

declare(strict_types=1);

namespace Johncms\Modules\MyModule\Application\Services;

use Johncms\Security\HtmlSanitizerInterface;
use Twig\Markup;

final readonly class ArticleTextFormatter
{
    public function __construct(
        private HtmlSanitizerInterface $sanitizer,
    ) {
    }

    public function format(string $text): Markup
    {
        return new Markup($this->sanitizer->sanitize($text), 'UTF-8');
    }
}
```

Wrap the result in `Twig\Markup`, the JohnCMS convention for telling a template “this is ready markup.” The template prints this value normally, without `|raw`:

```twig
{{ article.formatted_text }}
```

::: info
Twig escapes everything printed with `{{ }}` (see [Creating a theme](../themes/creating-a-theme.md)). The exception is values that are markup by convention, such as `Markup`. Cleaned text does not need `|raw`; if it does, the service returned a string instead of `Markup`.
:::

If there is no text, `sanitize()` returns an empty string. In this case, it is usually more convenient to return `null` than an empty `Markup`: an object is always truthy, so a template check such as `{% if x %}` will not work as expected for an empty `Markup`.

```php
public function format(?string $text): ?Markup
{
    $clean = $this->sanitizer->sanitize((string) $text);

    return $clean === '' ? null : new Markup($clean, 'UTF-8');
}
```

## Policies

The caller states **what kind** of content it has, not how to clean it. Content type is described by the `Johncms\Security\HtmlPolicy` enum:

| Policy                       | Use                                                                  | What it allows                                                                                                              |
|------------------------------|----------------------------------------------------------------------|------------------------------------------------------------------------------------------------------------------------------|
| `RichContent` (default)      | Forum posts, comments, articles — content written in an editor       | Block elements, images, tables, embedded media, allowed CSS classes; plain URLs become clickable links                     |
| `Inline`                     | Short text inside a label or sentence                                | Inline formatting and links only — nothing can break the line it appears on                                                  |
| `InlineWithParagraphs`       | Short standalone text                                                | The same, plus `p` and `span`                                                                                                 |

Pass the policy as the second argument:

```php
$this->sanitizer->sanitize($title, HtmlPolicy::Inline);
```

For example, the consent module displays a consent title next to a form checkbox. A link is allowed there, but a paragraph is not, because it would break the form layout. Cookie banner text is a separate block, where paragraphs are appropriate.

## Plain text

`toPlainText()` returns the same content without markup: tags are removed, HTML entities are decoded, and repeated spaces are collapsed. Use it for list previews, page titles, breadcrumbs, and meta descriptions.

```php
$preview = $this->sanitizer->toPlainText($article->text);
```

::: warning
Do not replace this with `strip_tags()` on raw text. `strip_tags()` removes tags but leaves their contents, so the contents of `<script>` become visible page text. The sanitizer first removes dangerous elements and their contents, then removes the remaining tags.
:::

## Allowed CSS classes

The `RichContent` policy uses a class allowlist from `config/autoload/htmlpurifier.global.php`:

```php
return [
    'htmlpurifier' => [
        'allowed_classes' => [
            'alert',
            'alert-info',
            // ...
        ],
    ],
];
```

A class that is not in the list is removed from the `class` attribute; the others remain. This prevents users from marking up their text with theme utility classes and breaking the page layout. Changes to the list take effect at once; there is no need to clear the cache.

::: warning
Do not override `allowed_classes` through `htmlpurifier.local.php`. Configs are merged with `array_replace_recursive`, and this is a list: elements are replaced by index, not appended:

```
global: ['alert', 'alert-info', 'media']
local:  ['my-class']
result: ['my-class', 'alert-info', 'media']   ← 'alert' was lost
```

If your module needs classes, do not change the shared list. Declare your own policy (see below); its classes are defined alongside it and do not conflict with others.
:::

## When not to use the sanitizer

It is intended for **markup**. Do not use it in these cases:

* **A URL.** Cleaning markup does not make a link safe; validating its scheme does. Allow `http` and `https` (or a local path) and build the link yourself. See `UserMutators::getWebsiteAttribute()` for an example.
* **A value displayed as text.** Names, cities, and phone numbers are printed through `{{ }}`, and Twig escapes them. There is no need to sanitize them.
* **Text written only by a developer.** Translation strings and template literals do not come from outside.

## A module-specific policy

If none of the three policies suits your content, declare a custom one. There is no need to change the core, where your changes would be overwritten by the next CMS update.

A module registers a service that implements `HtmlPolicyProviderInterface`:

```php
<?php

declare(strict_types=1);

namespace Johncms\Modules\MyModule\Application\Security;

use Johncms\Security\HtmlPolicyDefinition;
use Johncms\Security\HtmlPolicyProviderInterface;

final class MyModuleHtmlPolicies implements HtmlPolicyProviderInterface
{
    public function policies(): iterable
    {
        yield new HtmlPolicyDefinition(
            name: 'my-module.signature',
            elements: [
                'a'    => ['href', 'title', 'target', 'rel'],
                'b'    => [],
                'br'   => [],
                'span' => ['class'],
            ],
            allowedClasses: ['signature'],
        );
    }
}
```

You do not need to add a separate tag to the module's `config/services.php`; it is enough for the service to enter the container through the usual `load()` with `autoconfigure()`. Then request the policy by name:

```php
$this->sanitizer->sanitize($signature, 'my-module.signature');
```

### Definition fields

| Field | Value |
| --- | --- |
| `name` | Unique policy name. Convention: `<module>.<content>`, so module names do not collide |
| `elements` | Allowed elements and their attributes, for example `['a' => ['href'], 'b' => []]`. Anything not listed is removed |
| `allowedClasses` | Class names allowed in the `class` attribute. `null` allows any class; `[]` (default) allows none |
| `linkify` | Whether to turn plain URLs in text into clickable links |
| `linkSchemes` | Schemes allowed in links. Defaults to `http`, `https`, and `mailto` |
| `frameTargets` | Values allowed in the `target` attribute. Defaults to `_blank` only |

A definition is an **allowlist**: an empty definition removes all markup, and it cannot allow anything beyond what is listed.

::: info
Some things cannot be declared at all: elements that add behavior or load a resource (`script`, `iframe`, `object`, `form`, `style`, `base`, `meta`, `svg`, and similar elements); attributes starting with `on` (`onclick`, `onerror`); and schemes such as `javascript:`, `data:`, `vbscript:`, and `file:`. Trying to declare one throws `InvalidArgumentException` when the definition is created. The module author sees the error, not the person reporting a vulnerability.
:::

### What not to do

* **Create your own sanitizer.** This spreads cleaning rules across modules, where they cannot be compared or checked in one review.
* **Rely on a fallback policy.** Requesting a policy no one declared throws `UnknownHtmlPolicyException`. This is intentional: silently falling back to another policy would clean text under rules that belong to something else.
* **Refer to built-in policies by name.** The string `'RichContent'` does not work; the three built-in policies are available only through the `HtmlPolicy` enum. This prevents a module from taking over the name used to clean site-wide content.

## Cache

Cleaning rules are compiled once and cached in `data/cache/htmlpurifier`. The directory is created automatically and cleared with the rest of the cache:

```bash
php system/bin/console cache:clear
```

You do not need to clear it after changing the allowed classes list; the list is read on every check.

Module policies also need no extra cache clearing: change the definition and the new rules apply from the next request.

There is one special case, which applies only to the core: if you change the set of elements in the factory's `customizeDefinition()` method (`RichContent` policy), also increment the `DEFINITION_REV` constant there. Otherwise, the cached rules from the previous version will remain in use and the change will have no effect.
