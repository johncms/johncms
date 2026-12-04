<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\UseCases;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Modules\Forum\Application\Services\ForumPermissions;
use Johncms\Modules\Guestbook\Application\Services\GuestbookPermissions;
use Johncms\Modules\Profile\Domain\Enums\ActivityType;
use Johncms\Modules\Profile\Domain\Repository\ProfileActivityRepositoryInterface;
use Johncms\Users\User;

final readonly class GetProfileStatisticsUseCase
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private GetActivityUseCase $activity,
        private ProfileActivityRepositoryInterface $activityRepository,
    ) {
    }

    /** @return array{forum: ?int, guestbook: ?int, comments: int} */
    public function visibleActivity(User $profileUser): array
    {
        return [
            'forum' => $this->activity->canView(ActivityType::Messages)
                ? $this->activityRepository->countForumMessages($profileUser->id, $this->accessChecker->allows(ForumPermissions::DELETED_VIEW))
                : null,
            'guestbook' => $this->activity->canView(ActivityType::Comments)
                ? $this->activityRepository->countGuestbookEntries($profileUser->id, $this->accessChecker->allows(GuestbookPermissions::ADMIN_CLUB_VIEW))
                : null,
            'comments' => $profileUser->komm,
        ];
    }
}
