---
source: 76c057ad00
description: How a module names its pages where the site shows where visitors are
---

# Visitor place

The site shows where a visitor is: in the “Who is online” list, visit history and profile. A place is the address of the last page the visitor opened. Permanent addresses are listed in `config/places.global.php`. Only the module itself can name pages it builds from its data, such as a forum topic, blog post or album.

## How it works

The system first asks the modules. Each receives the address and responds whether the page belongs to it. The first response other than `null` is shown. If no module claims the address, the system looks it up in the places list; if it is not there either, it displays “Somewhere on the site”.

When a provider module is disabled, its provider is unavailable and its addresses fall back to the places list. The module that displays the place does not need to know which module owns it.

## Provider

Implement the `Johncms\Users\VisitorPlaceProviderInterface` interface:

```php
<?php

declare(strict_types=1);

namespace Mysite\Blog\Application\Services;

use Johncms\Users\VisitorPlaceProviderInterface;
use Johncms\Utils\PlainTextFormatter;
use Mysite\Blog\Domain\Repository\PostRepositoryInterface;
use Twig\Markup;

final readonly class BlogPlaceProvider implements VisitorPlaceProviderInterface
{
    public function __construct(private PostRepositoryInterface $posts)
    {
    }

    public function describe(string $place): ?Markup
    {
        if (! str_starts_with($place, '/blog')) {
            return null;
        }

        $post = preg_match('~^/blog/post/(\d+)~', $place, $matches) === 1
            ? $this->posts->findById((int) $matches[1])
            : null;

        if ($post === null) {
            return new Markup('<a href="/blog/">' . d__('blog', 'In the blog') . '</a>', 'UTF-8');
        }

        return new Markup(
            d__('blog', 'Reading a post') . ' <a href="/blog/post/' . $post->id . '">'
            . PlainTextFormatter::escape($post->title) . '</a>',
            'UTF-8'
        );
    }
}
```

Keep these points in mind:

* **Return `null` for an address that belongs elsewhere.** A provider that responds to every address will claim pages from other modules.
* **The response is markup and is output as is.** Escape anything that comes from data, such as titles and names.
* **The provider is called for every row in the list.** If getting a title is expensive, keep the query light or cache the result.
* **Strings belong to the module's domain**, `d__('blog', …)`. The module's translation catalog is loaded automatically, regardless of which page shows the place.

## Registration

You do not need to register the provider separately. The system adds the `johncms.visitor_place_provider` tag automatically based on the implemented interface, if the class is declared with `autoconfigure()`. The module's `config/services.php` `load()` block does this. For a class declared with a separate `set()` call without `autoconfigure()`, add the tag explicitly:

```php
$services->set(BlogPlaceProvider::class)->autowire()->tag('johncms.visitor_place_provider');
```

Code example: `modules/johncms/forum/src/Application/Services/ForumVisitorPlaceFormatter.php` — the forum names its sections and topics.

## See also

* [Sitemap provider](sitemap-provider.md)
* [Creating a module](creating-a-module.md)
