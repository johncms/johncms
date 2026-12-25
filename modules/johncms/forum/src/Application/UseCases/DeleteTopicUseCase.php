<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\UseCases;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Modules\Forum\Application\Reactions\ForumPostReactionSubject;
use Johncms\Modules\Forum\Application\Services\ForumAttachmentCleaner;
use Johncms\Modules\Forum\Application\Services\ForumAuthorPostCounter;
use Johncms\Modules\Forum\Application\Services\ForumMentions;
use Johncms\Modules\Forum\Application\Uploads\ForumMessagePictures;
use Johncms\Modules\Forum\Domain\Models\ForumFile;
use Johncms\Modules\Forum\Domain\Repository\ForumFileRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumMessageRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumTopicRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumUnreadRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumVoteRepositoryInterface;
use Johncms\Reactions\Application\ReactionsService;
use Throwable;

final readonly class DeleteTopicUseCase
{
    public function __construct(
        private ForumTopicRepositoryInterface $topicRepository,
        private ForumFileRepositoryInterface $fileRepository,
        private ForumMessageRepositoryInterface $messageRepository,
        private ForumVoteRepositoryInterface $voteRepository,
        private ForumUnreadRepositoryInterface $unreadRepository,
        private ForumMessagePictures $pictures,
        private ForumAttachmentCleaner $attachments,
        private ForumMentions $mentions,
        private ReactionsService $reactions,
        private ForumAuthorPostCounter $authorPosts,
    ) {
    }

    public function hideTopic(int $topicId, string $deletedBy): void
    {
        $this->topicRepository->markDeleted($topicId, $deletedBy);
        $this->fileRepository->markDeletedByTopicId($topicId);
        $this->mentions->topicDeleted($topicId);
        $this->authorPosts->recalculate($this->messageRepository->getAuthorIdsByTopicIds([$topicId]));
    }

    /**
     * @throws Throwable
     */
    public function deleteTopic(int $topicId): void
    {
        $filenames = array_map(
            static fn (ForumFile $file): string => (string) $file->filename,
            array_values($this->fileRepository->getByTopicId($topicId))
        );

        Capsule::connection()->transaction(function () use ($topicId): void {
            $postIds = $this->messageRepository->getIdsByTopicIds([$topicId]);
            $authorIds = $this->messageRepository->getAuthorIdsByTopicIds([$topicId]);
            $this->pictures->detach($postIds);
            $this->reactions->deleteForSubjects(ForumPostReactionSubject::TYPE, $postIds);
            $this->fileRepository->deleteByTopicId($topicId);
            $this->messageRepository->deleteByTopicId($topicId);
            $this->voteRepository->deleteVotesByTopic($topicId);
            $this->voteRepository->deleteVoteUsersByTopic($topicId);
            $this->unreadRepository->deleteByTopicId($topicId);
            $this->topicRepository->deleteById($topicId);
            $this->mentions->topicDeleted($topicId);
            $this->authorPosts->recalculate($authorIds);
        });

        $this->attachments->deleteUnused($filenames);
    }
}
