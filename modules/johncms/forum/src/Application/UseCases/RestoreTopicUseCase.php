<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\UseCases;

use Johncms\Modules\Forum\Application\Services\ForumAuthorPostCounter;
use Johncms\Modules\Forum\Domain\Repository\ForumFileRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumMessageRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumTopicRepositoryInterface;

/**
 * Brings a hidden topic back into sight with the files of its posts; posts hidden on their own stay
 * hidden, and so do their files.
 */
final readonly class RestoreTopicUseCase
{
    public function __construct(
        private ForumTopicRepositoryInterface $topicRepository,
        private ForumFileRepositoryInterface $fileRepository,
        private ForumMessageRepositoryInterface $messageRepository,
        private ForumAuthorPostCounter $authorPosts,
    ) {
    }

    public function execute(int $topicId, string $restoredBy): void
    {
        $this->topicRepository->restoreById($topicId, $restoredBy);
        $this->fileRepository->restoreOfVisiblePostsByTopicId($topicId);
        $this->authorPosts->recalculate($this->messageRepository->getAuthorIdsByTopicIds([$topicId]));
    }
}
