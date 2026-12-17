---
source: dd68aaa2cc
---

# System notifications

When something is waiting for a user — unread messages, a moderation queue they manage, a ban — it appears in two places: as a row on the notifications page linking to it, and as a number on the badge in the site header. Each row is provided by the module that owns the pending item.

## How it works

The system collects all registered providers and asks each what is waiting for the current user. The notifications page displays everything they return; the header badge adds their counts to the unread personal notifications. The system asks guests for nothing.

A disabled module has no provider, so its rows simply do not appear. The notifications module does not need to know about mail or the forum.

## Provider

Implement `Johncms\Notifications\SystemNotificationProviderInterface`. The `notifications()` method returns rows — `Johncms\Notifications\SystemNotification` objects — or nothing when there is nothing waiting:

```php
<?php

declare(strict_types=1);

namespace Mysite\Blog\Application\Notifications;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Notifications\SystemNotification;
use Johncms\Notifications\SystemNotificationProviderInterface;
use Mysite\Blog\Domain\Repository\CommentRepositoryInterface;

final readonly class ModerationNotificationProvider implements SystemNotificationProviderInterface
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private CommentRepositoryInterface $comments,
    ) {
    }

    public function notifications(): iterable
    {
        if (! $this->accessChecker->allows('blog.moderate')) {
            return;
        }

        $count = $this->comments->countAwaitingModeration();

        if ($count > 0) {
            yield new SystemNotification('blog_mod', d__('blog', 'Comments awaiting moderation'), '/blog/moderation', $count);
        }
    }
}
```

Row fields:

| Field | Description |
|---|---|
| `key` | name of the count returned to the theme by the templates' `notifications()` function: `notifications().blog_mod` |
| `name` | row text on the notifications page |
| `url` | row destination |
| `count` | count; included in the header badge total |
| `countShown` | `false` — show the row without a number, as for a ban; the count is still included in the total |

What matters:

* **The provider checks permissions.** The moderation queue is visible to the person managing it, not to every signed-in user.
* **Return nothing when nothing is waiting.** There is no need for a row with zero on the page.
* **The provider runs on every page** where the header badge is shown. Keep the count lightweight: one indexed `COUNT`, without fetching rows.
* **Use strings from the module's domain**, `d__('blog', …)`: the module dictionary is loaded automatically.

## Registration

There is no need to register the provider separately: the system adds the `johncms.system_notification_provider` tag automatically based on the implemented interface, if the class is declared with `autoconfigure()`. For a class declared with a separate `set()` call without `autoconfigure()`, specify the tag explicitly:

```php
$services->set(ModerationNotificationProvider::class)->autowire()->tag('johncms.system_notification_provider');
```

Examples in the code are in `src/Application/Notifications/` of the `mail`, `forum`, `library`, `downloads`, `album`, `profile` and `admin` modules.

It is usually worth showing the moderation queue as a “Needs attention” row on the admin dashboard as well: users see the notification in the header on every page, while staff see the row when they open the dashboard. These are separate extension points; see [Admin dashboard](admin-dashboard.md).

## See also

* [Admin dashboard](admin-dashboard.md)
* [Visitor place](visitor-place-provider.md)
* [Access permissions](permissions.md)
