---
source: 7b2bfcf681
description: How a module displays its block on the homepage
---

# Homepage block

The homepage does not know which modules are installed. Modules provide their own blocks for anything they add to it, such as the latest news. A block consists of a module template and its data.

## How it works

The system collects registered providers, asks each for its blocks, and displays them in order: a block with a lower weight appears higher. A disabled module has no provider, so its block is not displayed.

## Provider

Implement the `Johncms\View\Homepage\HomepageBlockProviderInterface` interface. The `homepageBlocks()` method returns `Johncms\View\Homepage\HomepageBlock` objects, or nothing if there is nothing to show:

```php
<?php

declare(strict_types=1);

namespace Mysite\Blog\Application\Homepage;

use Johncms\View\Homepage\HomepageBlock;
use Johncms\View\Homepage\HomepageBlockProviderInterface;
use Mysite\Blog\Domain\Repository\PostRepositoryInterface;

final readonly class LatestPostsBlockProvider implements HomepageBlockProviderInterface
{
    public function __construct(private PostRepositoryInterface $posts)
    {
    }

    public function homepageBlocks(): iterable
    {
        $posts = $this->posts->getLatest(5);

        if ($posts !== []) {
            yield new HomepageBlock('@blog/homepage/latest.twig', ['posts' => $posts], weight: 20);
        }
    }
}
```

| Field | Description |
|---|---|
| `template` | A template in the module's namespace: `@blog/homepage/latest.twig` |
| `data` | Template variables; the template can also see only the global variables (`app`) |
| `weight` | A lower value places the block higher on the page; blocks with the same weight follow module order. The news block has weight 10. |

Important points:

* **Do not create a block when there is nothing to show.** An empty heading without homepage content is not needed.
* **Template strings belong to the module's domain**, for example `d__('blog', …)`. The page belongs to the homepage module, and the regular `__()` would look for a translation in its domain. The module dictionary is loaded automatically.
* **The block is built every time the homepage is opened.** Cache the query if it is expensive.

## Homepage title and description

The homepage title and description come from the site settings; they are the same text in every language. A module that takes over the entire homepage (a landing page instead of the welcome message) and translates it can set the page metadata itself, in the language in which it is shown. To do this, it implements `Johncms\View\Homepage\HomepageMetaProviderInterface`:

```php
<?php

declare(strict_types=1);

namespace Mysite\Landing\Application\Homepage;

use Johncms\View\Homepage\HomepageMeta;
use Johncms\View\Homepage\HomepageMetaProviderInterface;

final readonly class LandingMetaProvider implements HomepageMetaProviderInterface
{
    public function homepageMeta(): ?HomepageMeta
    {
        return new HomepageMeta(
            title:       d__('landing', 'A free CMS for a site with a forum'),
            description: d__('landing', 'Forum, news, downloads and a library in one installation.'),
        );
    }
}
```

Returning `null` instead of an object, or for one of its fields, keeps the value from the settings. If several modules respond, the first one in module order wins. The `johncms.homepage_meta_provider` tag is added automatically, just as it is for block providers.

The canonical address of the homepage is the address at which it was opened: `/`, or `/uk/` if the module serves it through a route with [language in the address](routing.md#language-in-the-address).

## Registration

You do not need to register the provider separately. The system automatically adds the `johncms.homepage_block_provider` tag based on the implemented interface, if the class is declared with `autoconfigure()`. If the class is declared with a separate `set()` call without `autoconfigure()`, specify the tag explicitly:

```php
$services->set(LatestPostsBlockProvider::class)->autowire()->tag('johncms.homepage_block_provider');
```

Code example: `modules/johncms/news/src/Application/Homepage/LatestNewsBlockProvider.php` and the `modules/johncms/news/templates/homepage/latest.twig` template.

## See also

* [Publishing a module](publishing.md) — menu item and homepage tile
* [System notification provider](system-notification-provider.md)
