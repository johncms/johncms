<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\Services;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Modules\Forum\Domain\Models\ForumTopic;
use Johncms\Modules\Forum\Domain\Repository\ForumMessageRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumTopicRepositoryInterface;
use Johncms\Utils\DateFormatterInterface;
use Johncms\View\Profile\PublicProfileBlock;
use Johncms\View\Profile\PublicProfileList;
use Johncms\View\Profile\PublicProfileProviderInterface;

/**
 * The posts and the topics of a member in the card guests see.
 */
final readonly class ForumPublicProfileProvider implements PublicProfileProviderInterface
{
    private const int TOPICS = 10;

    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private ForumMessageRepositoryInterface $messages,
        private ForumTopicRepositoryInterface $topics,
        private ForumTopicPathService $paths,
        private DateFormatterInterface $dates,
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
        $figures = [['label' => dn__('forum', 'forum post', 'forum posts', $count), 'count' => $count]];
        if ($topics > 0) {
            $figures[] = ['label' => dn__('forum', 'forum topic', 'forum topics', $topics), 'count' => $topics];
        }

        return new PublicProfileBlock(
            written: $count,
            figures: $figures,
            lists:   array_values(array_filter([
                $this->list(d__('forum', 'Latest topics on the forum'), 'messages-square', $this->topics->getLatestVisibleByAuthor($userId, self::TOPICS)),
                $this->list(d__('forum', 'Curator of the topics'), 'eye', $this->topics->getLatestVisibleByCurator($userId, self::TOPICS)),
            ])),
        );
    }

    /** @param iterable<ForumTopic> $topics */
    private function list(string $title, string $icon, iterable $topics): ?PublicProfileList
    {
        $links = [];
        foreach ($topics as $topic) {
            $links[] = [
                'title' => (string) $topic->name,
                'url'   => $this->paths->getTopicUrl($topic),
                'date'  => $this->dates->format((int) $topic->last_post_date),
            ];
        }

        return $links === [] ? null : new PublicProfileList(title: $title, icon: $icon, links: $links);
    }

    public function publicAuthorIds(): iterable
    {
        return $this->accessChecker->allows(ForumPermissions::VIEW) ? $this->messages->getVisibleAuthorIds() : [];
    }
}
