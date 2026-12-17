---
source: 190c6e4ce5
description: How to cache data, tag it, and clear it in groups
---

# Caching

Use a cache where data is expensive to retrieve and changes rarely: a section tree, counters, a URL map, or a list of settings. Instead of querying the database on every page view, the result is calculated once and then served from storage.

In JohnCMS, the cache is the `Johncms\Cache\CacheInterface` service. It uses [symfony/cache](https://symfony.com/doc/current/components/cache.html) internally, but a module should not need to know about that: configuration determines which storage the site uses, and the code stays the same.

The contract is based on [PSR-16](https://www.php-fig.org/psr/psr-16/) and adds three methods: `remember()`, `rememberForever()`, and `invalidateTags()`.

## Quick start

Inject `CacheInterface` through the constructor:

```php
<?php

declare(strict_types=1);

namespace Johncms\Modules\MyModule\Application\Services;

use Johncms\Cache\CacheInterface;
use Johncms\Modules\MyModule\Domain\Repository\ArticleRepositoryInterface;

final readonly class PopularArticles
{
    /** Tag for everything cached by this service */
    private const CACHE_TAG = 'my-module';

    public function __construct(
        private CacheInterface $cache,
        private ArticleRepositoryInterface $repository,
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function titles(): array
    {
        return $this->cache->remember(
            'my_module_popular',
            600,
            fn (): array => $this->repository->getPopularTitles(),
            [self::CACHE_TAG]
        );
    }
}
```

`remember()` is the main method. If the value is in the cache, it is returned at once. Otherwise, the closure runs, its result is saved, and the result is returned. The database is not queried again until the entry expires or is invalidated by its tag.

::: info
Do not manually check, calculate, and store a value with `has()` and `set()`. The entry can disappear between the check and the read, so the code may get `null` where it expects an array. `remember()` handles this case.
:::

## Methods

| Method                                                 | What it does                                                                      |
|--------------------------------------------------------|-----------------------------------------------------------------------------------|
| `remember($key, $ttl, $callback, $tags)`               | Returns the cached value; on a miss, calculates it with the closure and saves it  |
| `rememberForever($key, $callback, $tags)`              | The same, but without an expiry: the entry lives until its tag or the cache is cleared |
| `invalidateTags(...$tags)`                             | Marks all entries with these tags as expired                                      |
| `get($key, $default)`                                  | Returns the value or `$default` if there is no entry                              |
| `set($key, $value, $ttl)`                              | Stores a value                                                                    |
| `delete($key)`                                         | Deletes one entry                                                                 |
| `has($key)`                                            | Checks whether an entry exists                                                   |
| `clear()`                                              | Clears the entire application cache                                              |
| `getMultiple()` / `setMultiple()` / `deleteMultiple()` | The same operations for multiple entries                                         |

Everything except the first three rows is part of PSR-16.

::: warning
There are no `put()` or `forget()` methods. Use `set()` to store a value and `delete()` to remove one. When migrating code from older JohnCMS versions, where the cache was built on Laravel, replace them. The contract has exactly one name for each operation.
:::

### Lifetime

The third argument of `remember()` is the lifetime in seconds or a `DateInterval`. `null` means “no expiry” and is equivalent to `rememberForever()`.

```php
$this->cache->remember('key', 600, $callback);                     // 10 minutes
$this->cache->remember('key', new DateInterval('PT1H'), $callback); // one hour
$this->cache->rememberForever('key', $callback);                    // until cleared
```

Choose a lifetime based on how stale the page data can be. The online visitor counter lives for ten seconds; the forum post counter lives for ten minutes. Data that changes only through an administrator action is usually stored without an expiry and cleared by a tag.

## Tags: clearing groups

A tag is a label on an entry. An entry can have several tags. Clearing a tag invalidates every entry with that tag, regardless of how many there are.

```php
// when storing
$this->cache->rememberForever('news_subsections', $callback, ['news']);
$this->cache->rememberForever('news_section_paths', $callback, ['news']);

// when a section changes — one line instead of listing keys
$this->cache->invalidateTags('news');
```

Without tags, you would have to keep a list of all keys somewhere and remember to update it when adding a new one. With tags, just tag the new entry; the invalidation method does not need to change.

Rules:

* Name a tag after **what** the data is, not where it comes from: `news`, `counters`, `collections`, `my-module`.
* Keep the tag as a constant next to the keys it covers.
* Invalidate tags where the data changes — in the save and delete use cases, not in the controller.

::: warning
Invalidating a tag does not delete entries. They are read as cache misses at once, but the `cache:pool:prune` command frees the disk space. This is normal cache behavior, but keep it in mind when checking the size of `data/cache`.
:::

## Keys and tags

Keys and tags follow the PSR-16 restrictions: the characters `{}()/\@:` are forbidden and cause a `Psr\SimpleCache\InvalidArgumentException`. Letters, digits, periods, hyphens, and underscores are allowed.

Start a key with the module name: `news_subsections`, `collections_code_map`, `my_module_popular`. The cache is shared across the whole site, and identical keys from two modules overwrite each other.

::: danger
Never put visitor input in a key, such as a login, search query, or page address. With filesystem storage, the key becomes a file name and is visible in a directory listing. If a key must depend on input, hash it:

```php
$key = 'my_module_search_' . hash('xxh128', $query);
```
:::

## What can be cached

Arrays, scalars, and simple DTO objects.

::: danger
Do not cache Eloquent models. A model is serialized with its relations and state, and after a CMS update the entry will be read into a changed class. Convert the data to an array or DTO before caching it.

```php
// bad
$this->cache->rememberForever('key', fn () => Article::query()->get());

// good
$this->cache->rememberForever('key', fn () => Article::query()->get()
    ->map(fn (Article $article): array => ['id' => $article->id, 'name' => $article->name])
    ->all());
```
:::

The closure must always return a value, including when there is no data. An empty array is cached and avoids repeated queries. `null` is also allowed, but then `remember()` recalculates the value on every call.

## Configuration

The cache is configured in `config/autoload/cache.global.php` and can be overridden on a specific server with `cache.local.php` (see [Configuration files](configuration.md)).

```php
return [
    'cache' => [
        'driver'           => 'filesystem',
        'namespace'        => null,
        'default_lifetime' => 0,
        'directory'        => null,
        'tags_storage'     => 'auto',
        'redis'            => [
            'dsn' => 'redis://127.0.0.1:6379',
        ],
    ],
];
```

### Drivers

| Driver       | When to use                                                                        |
|--------------|------------------------------------------------------------------------------------|
| `filesystem` | Default. Files in `data/cache/app`; works on any hosting                           |
| `apcu`       | Faster than filesystem, but memory belongs to one web server. Requires APCu        |
| `redis`      | Installation on several servers. Requires the `redis` extension or `predis/predis` |
| `array`      | Only for one request. Intended for tests                                           |
| `null`       | Stores nothing; every read is a miss. Useful for debugging                        |

Tags work with every driver. Even stores that do not support tags natively are wrapped so that `invalidateTags()` works.

::: warning
For `redis`, the eviction policy must be `noeviction` or `volatile-*`. With `allkeys-*`, Redis may evict the tag's service entry, leaving all entries under that tag valid. The driver refuses to work with this setting and reports an error instead of failing silently.
:::

### Other options

* `namespace` — a prefix that separates this site from others in a shared store. By default, it uses the CMS version, so after an update the cache starts fresh and old entries are not read.
* `default_lifetime` — lifetime for entries that do not specify one. `0` means no limit.
* `directory` — where the `filesystem` driver stores files. `null` means `data/cache/app`.
* `tags_storage` — how the filesystem driver associates tags with entries: `auto` (default), `symlink`, or `files`. In `auto` mode, the system checks once whether the hosting allows symbolic links and remembers the result. Change this only if the check was wrong, for example on hosting where symlinks can be created but do not work.

## Console commands

| Command                          | What it does                                                                                   |
|----------------------------------|-----------------------------------------------------------------------------------------------|
| `cache:pool:clear`               | Clears the application cache — values cached by modules                                        |
| `cache:pool:clear news counters` | Clears only entries with the specified tags                                                   |
| `cache:pool:prune`               | Frees space occupied by expired and invalidated entries                                        |
| `cache:clear`                    | Clears all of `data/cache`: application cache, compiled container, routes, and templates       |

```bash
php system/bin/console cache:pool:clear
php system/bin/console cache:pool:clear news
php system/bin/console cache:pool:prune
```

`cache:pool:prune` is already in the [scheduler](../console/scheduler.md) and runs at night. If the scheduler is not configured on the site, run it manually; otherwise, the `data/cache` directory will grow.

Both commands are also available through [maintenance tasks in the admin panel](../console/maintenance-tasks.md), without console access.

::: info
After updating the CMS, use `cache:clear`. It also clears the compiled container and templates. For the everyday task of clearing module data, `cache:pool:clear` is enough; it does not touch those files.
:::

## Tests

Tests have a real in-memory cache, `Tests\Support\InMemoryCache`:

```php
use Tests\Support\InMemoryCache;

$cache = InMemoryCache::create();
$service = new PopularArticles($cache, $repository);
```

Do not replace `CacheInterface` with a mock. A mock of `remember()` only confirms that the method was called, not that the entry got a tag and will be invalidated with the others. A real cache lets you test the behavior: it was stored, cleared, and calculated again.

## What not to do

* **List keys in a clearing method.** That is what tags are for: just tag each new key.
* **Cache data that depends on the current visitor** — permissions, cart contents, personal lists — without including the identifier in the key. The cache is shared across the whole site, so one visitor could see another visitor's data.
* **Create your own file cache** (`file_put_contents` in `data/cache`). It is not included in clearing or tag invalidation and is invisible to all cache commands.
* **Cache a cheap query.** Reading a record by its primary key costs less than reading a cache file and unpacking its value.
