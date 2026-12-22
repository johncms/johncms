---
source: af6778a4f3
description: How user text becomes rendered page markup
---

# Rendering user content

A forum post, comment, article, or file description is text written by a visitor. Before it reaches the page, several things must happen: clean the markup, turn an embedded video link into a player, and render smilies. The **content pipeline** does this through `Johncms\Content\ContentRendererInterface`.

## The main rule

**Use one call instead of a chain.** Do not manually combine “sanitizer → media → smilies.” The pipeline puts these steps in one place.

::: warning
This chain used to be written in ten places, and each step parsed and rebuilt all the text, on top of the parsing already done by the sanitizer. A post with two steps before output was parsed four times. Now the text is parsed once, and all steps use the same tree.
:::

## How to use it

Inject the interface through the constructor and pass text to `render()`:

```php
<?php

declare(strict_types=1);

namespace Johncms\Modules\MyModule\Application\Services;

use Johncms\Content\ContentContext;
use Johncms\Content\ContentRendererInterface;
use Twig\Markup;

final readonly class ReviewTextFormatter
{
    public function __construct(
        private ContentRendererInterface $content,
    ) {
    }

    public function format(Review $review): Markup
    {
        return $this->content->render(
            $review->text,
            new ContentContext(adminSmilies: $review->authorIsStaff),
        );
    }
}
```

The result is `Twig\Markup`, which represents ready markup by convention. The template prints it normally, without `|raw`:

```twig
{{ review.formatted_text }}
```

### Three methods

| Method | What it returns |
| --- | --- |
| `render()` | Always markup; empty text produces an empty `Markup` |
| `renderOrNull()` | The same, but returns `null` if there is nothing to display |
| `toPlainText()` | The same content without markup, for list previews, page titles, and notifications |

::: info
`Markup` is an object, and an object is truthy even when it is empty. Therefore `{% if text %}` always succeeds for an empty `Markup`. If the source text may be absent, use `renderOrNull()`.
:::

```php
public function formatReply(GuestbookEntry $entry): ?Markup
{
    return $this->content->renderOrNull((string) $entry->otvet, new ContentContext(adminSmilies: true));
}
```

`toPlainText()` renders media and smilies before removing tags. This prevents the content of a removed element from appearing as visible text:

```php
$preview = mb_strimwidth($this->content->toPlainText($message->text), 0, 300, '...');
```

### Context

`ContentContext` contains information the pipeline needs about the text. All fields are optional:

| Field | Value |
| --- | --- |
| `policy` | Sanitization policy: an `HtmlPolicy` enum value or a policy name declared by a module. Defaults to `HtmlPolicy::RichContent`; see [HTML sanitization](html-sanitizer.md) |
| `adminSmilies` | Whether to render smilies available only to staff. Defaults to `false` |
| `editorial` | The site's editors wrote the text (a news article, a page), not a visitor: its external links do not get `rel="ugc nofollow"`. Defaults to `false` |

Each pipeline step receives the same context. A module that adds its own step does not need to invent a separate way to pass rendering conditions.

## When not to use the pipeline

The pipeline is for **content** displayed on a page as markup. The `HtmlSanitizerInterface` is still used separately for values that are cleaned but not displayed as content, such as a `<title>` value, a caption, or text for search. Use the sanitizer's `sanitize()` or `toPlainText()` methods for these, not the pipeline.

## Pipeline steps

A step is a service that implements `Johncms\Content\Transformer\ContentTransformerInterface`. The built-in steps are:

| Step | Priority | What it does |
| --- | --- | --- |
| `OembedTransformer` | 100 | Turns editor `<oembed url="…">` elements into players |
| `ImagePopupTransformer` | 50 | Wraps an image in a link that opens a viewer |
| `ExternalLinkTransformer` | 20 | Gives external links `rel="ugc nofollow noopener"` unless the text is editorial, and turns old links through `/redirect/?url=` into direct ones |
| `SmiliesTransformer` | −100 | Renders smilies in the final text |

Priority sets the order: a higher number runs first.

### Custom step

There is no need to change the core. The container tags a service because it implements the interface. The service only needs to enter the container in the usual way (`load()` with `autoconfigure()`).

```php
<?php

declare(strict_types=1);

namespace Johncms\Modules\MyModule\Application\Content;

use Dom\HTMLDocument;
use Johncms\Content\ContentContext;
use Johncms\Content\Transformer\ContentTransformerInterface;

/**
 * Images load when the reader scrolls to them.
 */
final readonly class LazyImageTransformer implements ContentTransformerInterface
{
    public function priority(): int
    {
        return 60;
    }

    public function transform(HTMLDocument $document, ContentContext $context): void
    {
        foreach ($document->querySelectorAll('img') as $image) {
            $image->setAttribute('loading', 'lazy');
        }
    }
}
```

Rules for a step:

* **The document is parsed once and shared.** A step modifies the tree it receives and returns nothing. It does not parse or rebuild text itself and does not work with HTML as a string.
* **Markup enters the tree through the DOM.** `setAttribute()` and `createElement()` escape values automatically. For a fragment larger than one element, use `HtmlFragment::nodes()`.
* **The step runs on every piece of site text.** Use only the selector you actually need.

::: danger
Do not build tags by concatenating strings. The viewer link used to be built this way, and a quote in an image's `alt` attribute could escape the attribute — an XSS vulnerability. This is impossible through the DOM.
:::

## Media: add a video hosting site

The editor stores only what the author inserted: `<oembed url="…">`. Player markup is intentionally not stored in the database; otherwise, the appearance of every old post would be frozen. The player is built at output time, so changing the template also changes previously written posts.

A provider recognizes the URL and returns a template name. It does not work with the document; `OembedTransformer` walks `<oembed>` elements once for all providers:

```php
<?php

declare(strict_types=1);

namespace Johncms\Modules\MyModule\Application\Content;

use Johncms\Content\Embed\EmbeddedMedia;
use Johncms\Content\Embed\EmbedProviderInterface;

final readonly class RutubeEmbedProvider implements EmbedProviderInterface
{
    public function priority(): int
    {
        return 0;
    }

    public function embed(string $url): ?EmbeddedMedia
    {
        $parts = parse_url($url);
        if (($parts['host'] ?? '') !== 'rutube.ru') {
            return null; // not our URL; ask the next provider
        }

        // Validate the ID instead of trusting it: it will be used in the iframe URL.
        if (preg_match('~^/video/([0-9a-f]{32})/~', $parts['path'] ?? '', $matches) !== 1) {
            return null;
        }

        return new EmbeddedMedia('@mymodule/embeds/rutube.twig', ['id' => $matches[1]]);
    }
}
```

The player uses a regular template, so a theme can override its appearance by copying the same path (see [Creating a theme](../themes/creating-a-theme.md)). Built-in player templates are in `themes/default/templates/content/embeds/`:

```twig
{#
    Rutube player.

    @var id string
#}
<div class="ratio ratio-16x9 my-2">
    <iframe src="https://rutube.ru/play/embed/{{ id }}" allowfullscreen="allowfullscreen" loading="lazy"></iframe>
</div>
```

Providers are checked in descending priority order until one returns a non-`null` value. A module can replace a built-in provider by declaring the same URLs with a higher priority.

::: info
If no provider recognizes a URL, this is not an error. The element remains in the text, so the link is not lost, and a provider added later can handle posts that already exist.
:::

## Parsing HTML

`Johncms\Content\Html\HtmlFragment` is the only class that parses text. It uses the HTML5 parser included with PHP 8.4 in the `ext-dom` extension (`Dom\HTMLDocument`). JohnCMS does not use a separate DOM library.

A post is a page fragment, not a document, so it is parsed as the content of `body`, where HTML5 rules place a fragment. Only that content is returned.

::: warning
Do not parse content with `DOMDocument` or manually remove the `html/body` wrapper from a string. This is the old approach, and it caused the wrapper to appear in the page text.

There is another DOM rule that is easy to miss: a document can have only one child element. Therefore, a node can be replaced only **inside** `body`, not at the document level. `HtmlFragment` ensures this.
:::

## Testing your step

Test a step without the container or database: parse a fragment, run the step, then serialize it.

```php
$fragment = new HtmlFragment();
$document = $fragment->parse('<p><img src="/upload/cat.jpg"></p>');

(new LazyImageTransformer())->transform($document, new ContentContext());

self::assertStringContainsString('loading="lazy"', $fragment->serialize($document));
```

Ready-made pipeline tests are in `tests/Unit/Content/`; use them as examples.
