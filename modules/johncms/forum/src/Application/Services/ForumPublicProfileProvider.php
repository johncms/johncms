<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\Services;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Content\DescriptionExcerpt;
use Johncms\Modules\Forum\Domain\Repository\ForumMessageRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumTopicRepositoryInterface;
use Johncms\Utils\DateFormatterInterface;
use Johncms\View\Profile\PublicProfileBlock;
use Johncms\View\Profile\PublicProfileList;
use Johncms\View\Profile\PublicProfileProviderInterface;

/**
 * The latest posts and the curated topics of a member in the card guests see.
 */
final readonly class ForumPublicProfileProvider implements PublicProfileProviderInterface
{
    private const int ROWS = 10;

    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private ForumMessageRepositoryInterface $messages,
        private ForumTopicRepositoryInterface $topics,
        private ForumTopicPathService $paths,
        private DateFormatterInterface $dates,
        private DescriptionExcerpt $excerpt,
    ) {
    }

    public function publicProfile(int $userId): ?PublicProfileBlock
    {
        if (! $this->accessChecker->allows(ForumPermissions::VIEW)) {
            return null;
        }

        $count = $this->messages->countVisibleByAuthor($userId);
        if ($count === 0) {
            return null;
        }

        $topics = $this->topics->countVisibleByAuthor($userId);
        $figures = [
            [
                'label' => dn__('forum', 'forum post', 'forum posts', $count),
                'short' => dn__('forum', 'post', 'posts', $count),
                'count' => $count,
            ],
        ];
        if ($topics > 0) {
            $figures[] = [
                'label' => dn__('forum', 'forum topic', 'forum topics', $topics),
                'short' => dn__('forum', 'topic', 'topics', $topics),
                'count' => $topics,
            ];
        }

        return new PublicProfileBlock(
            written: $count,
            figures: $figures,
            lists:   array_values(array_filter([$this->posts($userId), $this->curatedTopics($userId)])),
            weight:  10,
        );
    }

    /** One row per topic: a lively discussion would otherwise take the whole list. */
    private function posts(int $userId): ?PublicProfileList
    {
        $links = [];
        foreach ($this->messages->getLatestVisibleByAuthor($userId, self::ROWS) as $post) {
            $links[] = [
                'title' => (string) $post->topic?->name,
                'url'   => '/forum/post/' . $post->id . '/',
                'date'  => $this->dates->day((int) $post->getRawOriginal('date')),
                'text'  => $this->excerpt->of((string) $post->text),
            ];
        }

        return $links === [] ? null : new PublicProfileList(title: d__('forum', 'Posts on the forum'), icon: 'messages-square', links: $links);
    }

    private function curatedTopics(int $userId): ?PublicProfileList
    {
        $links = [];
        foreach ($this->topics->getLatestVisibleByCurator($userId, self::ROWS) as $topic) {
            $links[] = [
                'title' => (string) $topic->name,
                'url'   => $this->paths->getTopicUrl($topic),
                'date'  => $this->dates->day((int) $topic->last_post_date),
            ];
        }

        return $links === [] ? null : new PublicProfileList(title: d__('forum', 'Curator of the topics'), icon: 'eye', links: $links);
    }
}
