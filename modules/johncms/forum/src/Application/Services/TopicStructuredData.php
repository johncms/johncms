<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\Services;

use Johncms\Content\DescriptionExcerpt;
use Johncms\Modules\Forum\Domain\Models\ForumMessage;
use Johncms\Modules\Forum\Domain\Models\ForumTopic;
use Johncms\Seo\StructuredData;

/**
 * A topic as a DiscussionForumPosting of schema.org: the discussion a search engine may show as
 * a forum result.
 *
 * It is the topic as a guest sees it, on whatever page is open: the first post that is not
 * deleted, the number of the answers a guest counts, the address of the topic without a page.
 * A deleted topic and one whose first post holds no words (only code, quotes or video) are not
 * described: a posting needs a text, and a guess would be a lie in the markup.
 *
 * The author is named without a link: the profiles are closed to guests.
 */
final readonly class TopicStructuredData
{
    private const int TEXT_LENGTH = 500;

    public function __construct(
        private StructuredData $structuredData,
        private DescriptionExcerpt $excerpt,
    ) {
    }

    public function describe(ForumTopic $topic, ?ForumMessage $firstPost, string $url): void
    {
        if ($firstPost === null || $topic->deleted) {
            return;
        }

        $text = $this->excerpt->of((string) $firstPost->text, self::TEXT_LENGTH);
        if ($text === '') {
            return;
        }

        $posting = [
            '@type'         => 'DiscussionForumPosting',
            'url'           => $url,
            'headline'      => (string) $topic->name,
            'text'          => $text,
            'datePublished' => date(DATE_ATOM, (int) $firstPost->date),
        ];

        $author = trim((string) $firstPost->user_name);
        if ($author !== '') {
            $posting['author'] = ['@type' => 'Person', 'name' => $author];
        }

        $lastPost = (int) $topic->last_post_date;
        if ($lastPost > (int) $firstPost->date) {
            $posting['dateModified'] = date(DATE_ATOM, $lastPost);
        }

        $posting['interactionStatistic'] = [
            '@type'                => 'InteractionCounter',
            'interactionType'      => 'https://schema.org/CommentAction',
            'userInteractionCount' => max(0, (int) $topic->post_count - 1),
        ];

        $this->structuredData->add($posting);
    }
}
