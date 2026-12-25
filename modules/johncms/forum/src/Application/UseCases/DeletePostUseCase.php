<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\UseCases;

use Johncms\Modules\Forum\Application\Services\ForumAuthorPostCounter;
use Johncms\Modules\Forum\Application\Services\ForumUserSettings;
use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\CurrentUser;
use Johncms\Modules\Forum\Application\Reactions\ForumPostReactionSubject;
use Johncms\Modules\Forum\Application\Services\ForumMentions;
use Johncms\Modules\Forum\Application\Services\ForumPermissions;
use Johncms\Modules\Forum\Domain\Storage\ForumAttachmentStorageInterface;
use Johncms\Modules\Forum\Application\DTO\DeletePostOutcome;
use Johncms\Modules\Forum\Application\DTO\DeletePostResultDTO;
use Johncms\Modules\Forum\Application\DTO\EditPostContextDTO;
use Johncms\Modules\Forum\Application\Services\ForumSectionPathService;
use Johncms\Modules\Forum\Application\Services\ForumTopicPathService;
use Johncms\Modules\Forum\Application\Services\ForumTopicStatsRecalculator;
use Johncms\Modules\Forum\Application\Uploads\ForumMessagePictures;
use Johncms\Modules\Forum\Domain\Repository\ForumFileRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumMessageRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumTopicRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumUnreadRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumVoteRepositoryInterface;
use Johncms\Reactions\Application\ReactionsService;

final readonly class DeletePostUseCase
{
    public function __construct(
        private ForumMessageRepositoryInterface $messageRepository,
        private ForumTopicRepositoryInterface $topicRepository,
        private ForumTopicStatsRecalculator $topicStatsRecalculator,
        private ForumFileRepositoryInterface $fileRepository,
        private ForumVoteRepositoryInterface $voteRepository,
        private ForumUnreadRepositoryInterface $unreadRepository,
        private ForumSectionPathService $sectionPathService,
        private ForumTopicPathService $topicPathService,
        private CurrentUser $currentUser,
        private ForumMessagePictures $pictures,
        private AccessCheckerInterface $accessChecker,
        private ForumAttachmentStorageInterface $attachments,
        private ForumUserSettings $userSettings,
        private ForumMentions $mentions,
        private ReactionsService $reactions,
        private ForumAuthorPostCounter $authorPosts,
    ) {
    }

    public function execute(EditPostContextDTO $context, bool $hardDelete): DeletePostResultDTO
    {
        $message = $context->message;
        $topic = $context->topic;
        $shouldRecountTopic = true;

        // Its last post takes the topic with it, and what others wrote there is seen no more.
        $authorIds = $context->posts < 2
            ? $this->messageRepository->getAuthorIdsByTopicIds([$topic->id])
            : [(int) $message->user_id];

        $redirectUrl = $context->backUrl;
        if ($hardDelete && $this->accessChecker->allows(ForumPermissions::POST_DESTROY)) {
            $files = $this->fileRepository->getByPostId($message->id);
            foreach ($files as $file) {
                $this->attachments->delete((string) $file->filename);
            }

            $this->fileRepository->deleteByPostId($message->id);
            $this->pictures->detach([$message->id]);

            $strictPageCount = $this->messageRepository->countByTopicIdWithComparison(
                topicId: $topic->id,
                messageId: $message->id,
                upfp: $this->userSettings->newestFirst(),
                includeDeleted: true,
                strict: true,
            );

            $page = (int) ceil($strictPageCount / $this->currentUser->user()->config->kmess);
            $page = max(1, $page);

            $this->messageRepository->deleteById($message->id);
            $this->reactions->deleteForSubjects(ForumPostReactionSubject::TYPE, [$message->id]);

            if ($context->posts < 2) {
                $this->voteRepository->deleteVotesByTopic($topic->id);
                $this->voteRepository->deleteVoteUsersByTopic($topic->id);
                $this->unreadRepository->deleteByTopicId($topic->id);
                $this->topicRepository->deleteById($topic->id);

                $redirectUrl = $this->sectionPathService->getSectionUrlById($topic->section_id) ?? '/forum/';
                $shouldRecountTopic = false;
                $outcome = DeletePostOutcome::TopicDeleted;
            } else {
                $redirectUrl = $this->topicPathService->getTopicUrl($topic, $page > 1 ? $page : null);
                $outcome = DeletePostOutcome::PostDeleted;
            }
        } else {
            $this->fileRepository->markDeletedByPostId($message->id);

            if ($context->posts === 1) {
                $this->topicRepository->markDeleted($topic->id, $this->currentUser->user()->name);
                $redirectUrl = $this->sectionPathService->getSectionUrlById($topic->section_id) ?? '/forum/';
                $shouldRecountTopic = false;
                $outcome = DeletePostOutcome::TopicHidden;
            } else {
                $this->messageRepository->markDeletedById($message->id, $this->currentUser->user()->name);
                $redirectUrl = $this->topicPathService->getTopicUrl($topic, $context->page > 1 ? $context->page : null);
                $outcome = DeletePostOutcome::PostHidden;
            }
        }

        // Hidden or gone, the post no longer calls the people it named.
        $this->mentions->postsDeleted([$message->id]);

        if ($shouldRecountTopic) {
            $this->topicStatsRecalculator->recalculate($topic->id);
        }
        $this->authorPosts->recalculate($authorIds);

        return new DeletePostResultDTO($redirectUrl, $outcome);
    }
}
