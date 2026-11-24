<?php

declare(strict_types=1);

namespace Johncms\Modules\Online\Application\UseCases;

use Johncms\Auth\Authorization\StaffTitles;
use Johncms\Auth\Authorization\UserOriginVisibility;
use Johncms\Modules\Online\Application\DTO\OnlineItemDTO;
use Johncms\Modules\Online\Domain\Repository\OnlineUserRepositoryInterface;
use Johncms\Users\ProfileLinksInterface;
use Johncms\Users\User;
use Johncms\Users\UserPlaceFormatterInterface;
use Johncms\Utils\DateFormatterInterface;

final readonly class GetUsersHistoryUseCase
{
    public function __construct(
        private OnlineUserRepositoryInterface $repository,
        private DateFormatterInterface $dateFormatter,
        private UserPlaceFormatterInterface $userPlaceFormatter,
        private ProfileLinksInterface $profileLinks,
        private UserOriginVisibility $originVisibility,
        private StaffTitles $staffTitles,
    ) {
    }

    public function count(): int
    {
        return $this->repository->countHistory();
    }

    /**
     * @return list<OnlineItemDTO>
     */
    public function getPage(int $limit, int $offset): array
    {
        $users = $this->repository->getHistory($limit, $offset);
        $ids = $users->modelKeys();
        $visible = $this->originVisibility->visibleAccounts($ids);
        $this->staffTitles->preload($ids);

        return $users->map(
            fn (User $user): OnlineItemDTO => new OnlineItemDTO(
                id:              $user->id,
                name:            $user->name,
                isOnline:        $user->is_online,
                profileUrl:      $this->profileLinks->urlOf($user->id) ?? '',
                role:            $this->staffTitles->titleFor($user->id),
                lastVisit:       $this->dateFormatter->format($user->lastdate),
                pageChanges:     null,
                sessionDuration: '',
                placeName:       $this->userPlaceFormatter->format((string) $user->place),
                ip:              isset($visible[$user->id]) ? $user->ip : '',
                ipViaProxy:      isset($visible[$user->id]) ? $user->ip_via_proxy : '',
                browser:         isset($visible[$user->id]) ? $user->browser : '',
            )
        )->all();
    }
}
