---
source: 42603dd685
description: How a module provides its visitors' comments to the administration dashboard feed
---

---
description: How a module provides its visitors' comments to the administration dashboard feed
---

# Comment feed

Visitors leave comments on files, articles, photos, and news. Each module has its own comments. The dashboard collects them in one feed: `/admin/comments` shows all comments from newest to oldest, and the “Latest comments” block on the dashboard shows a few recent ones. Each comment links to its place on the site, where it can be answered or deleted.

## How it works

The system collects registered sources, asks each for its latest comments, merges them by time, and paginates the result. The total count is the sum of the counts reported by each source. A disabled module has no source, so its comments do not appear in the feed.

A source returns comments only to users who moderate them; for everyone else, it returns nothing. A comment under a photo in a private album is not visible to everyone with dashboard access.

## Source

Implement the `Johncms\View\CommentFeed\CommentFeedSourceInterface` interface:

```php
<?php

declare(strict_types=1);

namespace Mysite\Blog\Application\CommentFeed;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\View\CommentFeed\CommentFeedSourceInterface;
use Johncms\View\CommentFeed\FeedComment;
use Mysite\Blog\Domain\Models\Comment;
use Mysite\Blog\Domain\Repository\CommentRepositoryInterface;

final readonly class BlogCommentFeedSource implements CommentFeedSourceInterface
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private CommentRepositoryInterface $comments,
    ) {
    }

    public function latestComments(int $limit): array
    {
        if (! $this->moderates()) {
            return [];
        }

        return array_values($this->comments->getLatest($limit)->map($this->toFeed(...))->all());
    }

    public function countComments(): int
    {
        return $this->moderates() ? $this->comments->countAll() : 0;
    }

    private function moderates(): bool
    {
        return $this->accessChecker->allows('blog.moderate');
    }

    private function toFeed(Comment $comment): FeedComment
    {
        return new FeedComment(
            d__('blog', 'Blog'),
            $comment->post->title,
            $comment->post->url . '#comments',
            $comment->user_id,
            $comment->user?->name ?? '',
            $comment->text,
            $comment->created_at,
        );
    }
}
```

| Method | Returns |
|---|---|
| `latestComments(int $limit)` | Up to `$limit` latest comments, newest first |
| `countComments()` | The total number of comments from the source |

`FeedComment` fields:

| Field | Description |
|---|---|
| `section` | Site section, shown as a label on the comment: “Blog”, “Downloads” |
| `subject` | What the comment is about: a post, file, or article title |
| `url` | Where the material's comments are on the site: the page where they can be answered and deleted |
| `authorId` | Author; `0` for a deleted account |
| `authorName` | Author's name as it was when the comment was written, if the module stores it |
| `text` | Text as stored in the database: HTML; do not escape it |
| `time` | When it was written, as a Unix timestamp |

Important points:

* **The source checks permissions** in both `latestComments()` and `countComments()`. Otherwise, the feed would contain no comments, but would still show page counts.
* **`url` is a page for a person.** If a script loads comments on the site, do not provide the URL that returns its JSON. Link to the material page, preferably to the comment block (`#…`).
* **Do not escape or truncate the text.** The feed strips markup, joins the text into one line, and truncates it to 300 characters. It is escaped on output like any other text.
* **Order matters.** The feed merges sources, assuming each returns its comments from newest to oldest. Sort by `id` as well as time so comments from the same second do not change places.
* **For each feed page, the source returns all comments up to its end.** For page five with 20 comments per page, that is up to 100 comments. The query should use the time index.

## Registration

You do not need to register the source separately. The system automatically adds the `johncms.comment_feed_source` tag based on the implemented interface, if the class is declared with `autoconfigure()`. If the class is declared with a separate `set()` call without `autoconfigure()`, specify the tag explicitly:

```php
$services->set(BlogCommentFeedSource::class)->autowire()->tag('johncms.comment_feed_source');
```

Examples in the code are in `src/Application/CommentFeed/` in the `downloads`, `library`, `album`, and `news` modules. The news source links to the article page, not to the URL from which its comments are loaded by a script.

## See also

* [Administration dashboard](admin-dashboard.md)
* [Permissions](permissions.md)
