<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\Services;

use Johncms\Content\DescriptionExcerpt;
use Johncms\Content\RenderedText;
use Johncms\Modules\Forum\Application\DTO\ForumPostDTO;
use Johncms\Modules\Forum\Domain\Models\ForumMessage;
use Johncms\Modules\Forum\Domain\Models\ForumTopic;
use Johncms\Seo\PersonSchema;
use Johncms\Seo\StructuredData;

/**
 * A topic as a DiscussionForumPosting of schema.org: the discussion a search engine may show as
 * a forum result.
 *
 * It is the topic as a guest sees it, on whatever page is open: the first post that is not
 * deleted, the number of the answers a guest counts, the address of the topic without a page.
 * A deleted topic and one whose first post holds no text (only quotes or video) are not
 * described: a posting needs a text, and a guess would be a lie in the markup.
 *
 * The answers are those of the open page, in its order and with their whole text. The first post
 * is given whole on the page that shows it; the other pages carry the start of it.
 *
 * The authors are linked when their profiles are open to guests (PersonSchema).
 */
final readonly class TopicStructuredData
{
    private const int TEXT_LENGTH = 500;

    public function __construct(
        private StructuredData $structuredData,
        private DescriptionExcerpt $excerpt,
        private RenderedText $renderedText,
        private PersonSchema $persons,
    ) {
    }

    /**
     * @param string             $url     The absolute address of the topic without a page.
     * @param string             $pageUrl The absolute address of the open page.
     * @param list<ForumPostDTO> $posts   The posts of the open page, as shown.
     */
    public function describe(ForumTopic $topic, ?ForumMessage $firstPost, string $url, string $pageUrl, array $posts): void
    {
        if ($firstPost === null || $topic->deleted) {
            return;
        }

        $text = $this->textOf($firstPost, $posts);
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
            $posting['author'] = $this->persons->of($author, (int) $firstPost->user_id);
        }

        $lastPost = (int) $topic->last_post_date;
        if ($lastPost > (int) $firstPost->date) {
            $posting['dateModified'] = date(DATE_ATOM, $lastPost);
        }

        $answers = max(0, (int) $topic->post_count - 1);
        $posting['commentCount'] = $answers;
        $posting['interactionStatistic'] = [
            '@type'                => 'InteractionCounter',
            'interactionType'      => 'https://schema.org/CommentAction',
            'userInteractionCount' => $answers,
        ];

        $comments = $this->comments($firstPost->id, $pageUrl, $posts);
        if ($comments !== []) {
            $posting['comment'] = $comments;
        }

        $this->structuredData->add($posting);
    }

    /** @param list<ForumPostDTO> $posts */
    private function textOf(ForumMessage $firstPost, array $posts): string
    {
        foreach ($posts as $post) {
            if ($post->id === $firstPost->id) {
                return $this->renderedText->of($post->body);
            }
        }

        return $this->excerpt->of((string) $firstPost->text, self::TEXT_LENGTH);
    }

    /**
     * The answers a guest sees. One without a text or an author is left out: a comment needs both.
     *
     * @param list<ForumPostDTO> $posts
     * @return list<array<string, mixed>>
     */
    private function comments(int $firstPostId, string $pageUrl, array $posts): array
    {
        $comments = [];
        foreach ($posts as $post) {
            $author = trim($post->author->name);
            if ($post->id === $firstPostId || $post->isDeleted || $author === '') {
                continue;
            }

            $text = $this->renderedText->of($post->body);
            if ($text === '') {
                continue;
            }

            $comments[] = [
                '@type'         => 'Comment',
                // The place on the page rather than /forum/post/: that one only redirects here.
                'url'           => $pageUrl . '#post-' . $post->id,
                'text'          => $text,
                'datePublished' => $post->createdAtIso,
                'author'        => $this->persons->of($author, $post->author->id),
            ];
        }

        return $comments;
    }
}
