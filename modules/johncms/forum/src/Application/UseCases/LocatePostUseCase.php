<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Modules\Forum\Application\DTO\PostPlaceDTO;
use Johncms\Modules\Forum\Application\Exceptions\ForumNotFoundException;
use Johncms\Modules\Forum\Application\Services\ForumTopicPathService;
use Johncms\Modules\Forum\Application\Services\ForumUserSettings;
use Johncms\Modules\Forum\Domain\Models\ForumMessage;
use Johncms\Modules\Forum\Domain\Repository\ForumMessageRepositoryInterface;

/**
 * Finds the page of its topic a post is on for the visitor who asked: the number of posts on a
 * page and their order are settings of the visitor, so the same post is on different pages for
 * different people.
 */
final readonly class LocatePostUseCase
{
    public function __construct(
        private ForumMessageRepositoryInterface $messageRepository,
        private ForumTopicPathService $topicPathService,
        private CurrentUser $currentUser,
        private ForumUserSettings $userSettings,
    ) {
    }

    /**
     * @throws ForumNotFoundException when there is no such post, or it is hidden from the visitor:
     *     a hidden post is not admitted to exist.
     */
    public function execute(int $postId): PostPlaceDTO
    {
        // The access scope of the model leaves out a hidden post for whoever may not see it.
        $message = $this->messageRepository->findById($postId);
        if ($message === null || $message->topic === null) {
            throw new ForumNotFoundException(sprintf('Message with id "%s" could not be found.', $postId));
        }

        $topic = $message->topic;

        return new PostPlaceDTO(
            topicId: $topic->id,
            url: $this->topicPathService->getTopicUrl($topic, $this->getMessagePage($message)) . '#post-' . $message->id,
        );
    }

    private function getMessagePage(ForumMessage $message): int
    {
        $countQuery = ForumMessage::query()->where('topic_id', $message->topic_id);
        if ($this->userSettings->newestFirst()) {
            $countQuery->where('id', '>=', $message->id);
        } else {
            $countQuery->where('id', '<=', $message->id);
        }

        $total = (int) $countQuery->count();
        $page = (int) ceil($total / $this->currentUser->user()->config->kmess);

        return max(1, $page);
    }
}
