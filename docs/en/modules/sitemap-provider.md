---
source: c51fe6c85b
description: How to add a module's URLs to the automatically generated sitemap
---

# Sitemap provider

JohnCMS automatically generates an XML sitemap (`sitemap.xml`) on a schedule. Each module can add its URLs to the sitemap by implementing `SitemapUrlProviderInterface` and registering the provider in the container.

## How it works

When generating the sitemap, the system collects all registered providers (tagged `johncms.sitemap_provider`), calls each provider's `getEntries()` method and writes the result to a separate file named `sitemap-{groupName}-1.xml`. The final `sitemap.xml` is an index file with links to all chunks.

## Creating a provider

Implement the `Johncms\Sitemap\SitemapUrlProviderInterface` interface:

```php
<?php

declare(strict_types=1);

namespace Mysite\MyModule\Application\Sitemap;

use Johncms\Sitemap\SitemapUrlEntry;
use Johncms\Sitemap\SitemapUrlProviderInterface;
use Mysite\MyModule\Domain\Models\MyModel;

final class MyModuleUrlsProvider implements SitemapUrlProviderInterface
{
    public function groupName(): string
    {
        // Unique group name; it determines the file name: sitemap-my-module-1.xml
        return 'my-module';
    }

    /**
     * @return iterable<SitemapUrlEntry>
     */
    public function getEntries(string $homeUrl): iterable
    {
        $items = MyModel::query()
            ->select(['id', 'slug', 'updated_at'])
            ->orderBy('id')
            ->cursor(); // cursor() saves memory on large tables, unlike get()

        foreach ($items as $item) {
            yield new SitemapUrlEntry(
                loc: $homeUrl . '/my-module/' . $item->slug . '/',
                lastmod: $item->updated_at?->format('c'),
            );
        }
    }
}
```

### SitemapUrlEntry

The constructor accepts two parameters:

| Parameter | Type | Description |
| --- | --- | --- |
| `loc` | `string` | Full page URL, including the domain |
| `lastmod` | `string\|null` | Last modified date in ISO 8601 format (optional) |

## Registering the provider

You do not need to register the provider separately. It is added to the container with the rest of the module's application layer, and the system adds the `johncms.sitemap_provider` tag automatically based on the implemented interface. The class only needs to be in a directory loaded by the module's `config/services.php`:

```php
<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->load(
        'Mysite\\MyModule\\Application\\',
        dirname(__DIR__) . '/src/Application'
    )
        ->autowire()
        ->autoconfigure()
        ->public();
};
```

The key is `autoconfigure()`: it allows the system to tag the provider. If you declare a class with a separate `set()` call, remember to add `->autoconfigure()` to it. Otherwise, the tag will not be added and the provider will silently be left out of the sitemap.

The provider is picked up automatically the next time the scheduler runs, and its URLs are added to the sitemap.

## Important points

* `groupName()` must be unique across all providers. The system throws an exception if it is duplicated.
* Use `cursor()` instead of `get()` to select a large number of records; this does not load all records into memory at once.
* The URL limit for one file is 45,000. If the limit is exceeded, the system automatically creates additional chunks (`sitemap-my-module-2.xml`, etc.).
