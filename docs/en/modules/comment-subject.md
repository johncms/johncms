---
source: e12449d43b
description: How a module connects core comments to its objects and tells the system who can read a discussion
---

# Comments on module objects

Downloads files, library articles, album photos, news and guestbook entries all use the same comments: core comments. A module does not need its own table, forms, moderation, replies or notifications. It describes its object, and the core handles the rest.

## Discussion subject

Implement the `Johncms\Comments\CommentSubjectInterface` interface. The container finds these classes by interface, so you do not need to register them separately.

| Method | What it does |
|---|---|
| `type()` | Object type key, stored with each comment: up to 32 characters and must never be renamed |
| `find(int $id)` | Object as a `CommentSubjectDTO`, or `null` if it does not exist or the **current** visitor cannot see it |
| `hiddenIds()` | Objects the current visitor cannot see; their comments are excluded from recent comment feeds. Returns `null` if none are hidden |
| `commentsChanged(int $id, int $delta)` | The object's comment count changed by `$delta`; called inside a transaction |
| `discussionViewed(CommentSubjectDTO $subject)` | The visitor opened the discussion; new comments can be marked as read |

In `CommentSubjectDTO`, the module describes the object's title (`title`), its URL (`url`) and discussion URL (`discussionUrl`), its owner (`ownerId`), whether the discussion is open (`open`), whether the owner can delete and edit comments, and which breadcrumbs to show.

The module declares discussion routes under its own URL:

```php
CommentRoutes::register($router, '/blog/post/{id:number}/comments', BlogCommentSubject::TYPE, 'blog.comments');
```

When a module deletes its objects, it also deletes their comments in the same transaction:

```php
$this->comments->deleteForSubjects(BlogCommentSubject::TYPE, $postIds);
```

## Who can read the discussion

`find()` and `hiddenIds()` apply to the **current** visitor. Sometimes the core needs to know the same information about someone else. For example, when a comment mentions `@login`, a notification can be sent only if that member can read the discussion. Otherwise, the notification would reveal something hidden from them, such as a photo caption in a private album or an article awaiting moderation.

For this, the object implements a second interface, `Johncms\Comments\CommentAudienceInterface`:

```php
public function visibleTo(Identity $identity, int $id): bool;
```

`$identity` is the member being checked, not the current visitor. Check permissions with `allowsFor($identity, ...)`, not `allows(...)`, and do not use `CurrentUser` here.

```php
<?php

declare(strict_types=1);

namespace Mysite\Blog\Application\Comments;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Identity;
use Johncms\Comments\CommentAudienceInterface;
use Johncms\Comments\CommentSubjectInterface;
use Mysite\Blog\Application\Services\BlogPermissions;
use Mysite\Blog\Domain\Repository\PostRepositoryInterface;

final readonly class BlogCommentSubject implements CommentSubjectInterface, CommentAudienceInterface
{
    public const string TYPE = 'blog';

    public function __construct(
        private PostRepositoryInterface $posts,
        private AccessCheckerInterface $access,
    ) {
    }

    // type(), find(), hiddenIds(), commentsChanged(), discussionViewed() ...

    /** Everyone can read a published post; only its author and moderators can read a draft. */
    public function visibleTo(Identity $identity, int $id): bool
    {
        $post = $this->posts->findById($id);
        if ($post === null) {
            return false;
        }

        return $post->published
            || $post->user_id === $identity->userId
            || $this->access->allowsFor($identity, BlogPermissions::MODERATE);
    }
}
```

The rules in `visibleTo()` must match those in `find()`: anyone who can open the discussion on the site can receive a notification about it.

This interface is optional. If the object does not implement it, the core assumes that no one can be notified about its discussion. Mentions in such comments remain in the text, but no one is notified. This prevents a module that was not designed with visibility in mind from revealing anything.

The method is called for each mentioned member. There are usually few in one comment (no more than five by default), so a simple database query is acceptable here.

## Mentions

A member writes `@login` in a comment. For signed-in users, it becomes a link to the profile, and the mentioned member receives a notification. The module needs no extra work beyond `CommentAudienceInterface`: the core handles the mention limit, notifications, revoking them when a comment is deleted, and spam protection.

Limits are configured under the `mentions` key in `config/autoload/system.global.php`:

| Key | Default | What it limits |
|---|---|---|
| `max_per_text` | 5 | Number of members that can be mentioned in one text; the form returns an error if this is exceeded |
| `per_hour` | 30 | Number of mention notifications an author can send per hour |
| `min_account_age_hours` | 24 | Minimum account age in hours for mentions to send notifications |

`0` disables a limit. Staff with the `system.mentions.unlimited` permission are not subject to the hourly or account age limits.
