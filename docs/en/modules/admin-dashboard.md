---
source: 7bd40fde05
description: How a module contributes attention items, metrics and quick actions to the admin dashboard
---

# Admin dashboard

The dashboard (`/admin`) does not know which modules are installed. A module reports everything it adds through one of three extension points:

| What | Where on the dashboard | Interface |
|---|---|---|
| “Needs attention” item | First block: moderation queues and problems | `Johncms\View\Dashboard\DashboardAttentionProviderInterface` |
| Metric | Cards with a daily number and a two-week chart | `Johncms\View\Dashboard\DashboardMetricProviderInterface` |
| Quick action | Buttons above all blocks | `Johncms\View\Menu\MenuItemProviderInterface`, area `MenuArea::AdminActions` |

Comments in the “Recent comments” block also come from modules through a separate extension point; see [Comment feed](comment-feed-source.md).

When a module is disabled, its providers are unavailable and its items, cards and buttons disappear.

## Needs attention

This block contains things the administrator needs to do or notice, such as a moderation queue they manage or a server problem. If there is nothing waiting, the block says “All clear”.

Implement `DashboardAttentionProviderInterface`. The `attentionItems()` method returns rows as `Johncms\View\Dashboard\AttentionItem` objects, or returns nothing:

```php
<?php

declare(strict_types=1);

namespace Mysite\Blog\Application\Dashboard;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\View\Dashboard\AttentionItem;
use Johncms\View\Dashboard\AttentionLevel;
use Johncms\View\Dashboard\DashboardAttentionProviderInterface;
use Mysite\Blog\Domain\Repository\CommentRepositoryInterface;

final readonly class ModerationAttentionProvider implements DashboardAttentionProviderInterface
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private CommentRepositoryInterface $comments,
    ) {
    }

    public function attentionItems(): iterable
    {
        if (! $this->accessChecker->allows('blog.moderate')) {
            return;
        }

        $count = $this->comments->countAwaitingModeration();

        if ($count > 0) {
            yield new AttentionItem(d__('blog', 'Comments awaiting moderation'), '/blog/moderation', AttentionLevel::Pending, $count, 'message-square');
        }
    }
}
```

| Field | Description |
|---|---|
| `name` | Row text |
| `url` | Destination where the item can be handled |
| `level` | Importance; see below. Items are ordered from problems to queues |
| `count` | Number shown in the row; `null` means no number |
| `icon` | Lucide icon name from the dashboard sprite (`themes/default/src/admin/icons/icons.json`); empty means use the level icon |

`AttentionLevel` levels:

| Level | When to use it | Appearance |
|---|---|---|
| `Danger` | Something is broken and the site will not work as expected until it is fixed | Red |
| `Warning` | Nothing is broken, but it costs the site speed or security | Yellow |
| `Pending` | Staff queue: something visitors submitted that someone needs to review | Green |

Keep these points in mind:

* **The provider checks permissions.** Anyone with access to the panel can open the dashboard; only the person managing the blog queue should see it.
* **Return nothing when there is nothing to handle.** A row with zero is unnecessary.
* **The provider runs on every dashboard visit.** Keep the count light: one indexed `COUNT` query.
* **Strings belong to the module's domain**, `d__('blog', …)`.

A module often reports the same issue as a [system notification](system-notification-provider.md): the user sees the notification in the site header, and staff see the “Needs attention” item on the dashboard.

## Metric

A card shows how many of something the site received in the last 24 hours, how that compares to the previous 24 hours, and a line for two weeks. “Day” here means the last 24 hours, not a calendar day.

Implement `DashboardMetricProviderInterface`. The `metrics()` method receives a period as a `Johncms\View\Dashboard\MetricPeriod` object and returns `Johncms\View\Dashboard\DashboardMetric` cards:

```php
<?php

declare(strict_types=1);

namespace Mysite\Blog\Application\Dashboard;

use Johncms\View\Dashboard\DashboardMetric;
use Johncms\View\Dashboard\DashboardMetricProviderInterface;
use Johncms\View\Dashboard\MetricPeriod;
use Mysite\Blog\Domain\Repository\PostRepositoryInterface;

final readonly class BlogMetricsProvider implements DashboardMetricProviderInterface
{
    public function __construct(
        private PostRepositoryInterface $posts,
    ) {
    }

    public function metrics(MetricPeriod $period): iterable
    {
        yield DashboardMetric::fromTrend(
            d__('blog', 'blog posts today'),
            $this->posts->countPublishedByDay($period->start, $period->days),
            '/blog',
            80
        );
    }
}
```

`DashboardMetric::fromTrend()` accepts a series with one number per day of the period, from oldest to newest, and takes the card value from the last entry. A number without history (for example, visitor count when only the last visit is stored) is created with the constructor and no series: `new DashboardMetric($label, $value)`. Such a card has no comparison or chart.

| Field | Description |
|---|---|
| `label` | Card label |
| `value` | Number for the last 24 hours |
| `trend` | Series for the period, from oldest to newest; empty means the card has no history |
| `url` | Card destination; empty means the card is not a link |
| `weight` | Lower values come first; users have 10 and 20, forum 30, guestbook 40, downloads 50, library 60 and albums 70 |

The `Johncms\Database\Query\DailyCounts` helper can calculate daily counts for a series in one query across MySQL, MariaDB and SQLite. The column must store Unix time:

```php
use Johncms\Database\Query\DailyCounts;

public function countPublishedByDay(int $start, int $days): array
{
    return DailyCounts::count(Post::query()->where('published', 1), 'created_at', $start, $days);
}
```

Keep these points in mind:

* **The card is visible to everyone who opens the dashboard.** If the number is not for everyone, check permissions in the provider and return nothing when access is denied.
* **The series must contain exactly `$period->days` days** from `MetricPeriod`, not a period of your own.
* **Cards are calculated on every dashboard visit.** The time column must be indexed.

## Quick action

Buttons above all dashboard blocks are for tasks staff do often, such as writing a news item or finding a user. This is a regular menu item in the `MenuArea::AdminActions` area. Declare it in the same provider as the module's other menu items (see “Menu item” in [Publishing a module](publishing.md)):

```php
new MenuItem(
    MenuArea::AdminActions,
    d__('blog', 'Write a post'),
    '/admin/blog/posts/new',
    icon: 'pencil',
    permission: 'blog.manage',
    weight: 40,
),
```

Visitors without the permission will not see the button. `icon` is a Lucide icon name from the dashboard sprite. Weight sets the order: user search is 10, IP search 20, news 30, ads 60 and settings 90.

## Registration

You do not need to register providers separately. The system adds the `johncms.dashboard_attention_provider` and `johncms.dashboard_metric_provider` tags automatically based on the implemented interface, if the class is declared with `autoconfigure()`. For a class declared with a separate `set()` call without `autoconfigure()`, add the tag explicitly:

```php
$services->set(BlogMetricsProvider::class)->autowire()->tag('johncms.dashboard_metric_provider');
```

Code examples:

* “Needs attention” items: `src/Application/Dashboard/*AttentionProvider.php` in the `admin`, `downloads` and `library` modules;
* metrics: `src/Application/Dashboard/*MetricsProvider.php` in the `admin`, `forum`, `guestbook`, `downloads`, `library` and `album` modules;
* quick actions: `modules/johncms/admin/src/Application/Menu/AdminPanelMenuItemProvider.php` and `modules/johncms/news/src/Application/Menu/NewsMenuItemProvider.php`.

## See also

* [Comment feed](comment-feed-source.md)
* [System notifications](system-notification-provider.md)
* [Permissions](permissions.md)
