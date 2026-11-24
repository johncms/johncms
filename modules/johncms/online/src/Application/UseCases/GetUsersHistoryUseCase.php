<?php

declare(strict_types=1);

namespace Johncms\Modules\Online\Application\UseCases;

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
        $visible = $this->originVisibility->visibleAccounts($users->modelKeys());

        return $users->map(
            fn (User $user): OnlineItemDTO => new OnlineItemDTO(
                id:                  $user->id,
                name:                $user->name,
                isOnline:            $user->is_online,
                profileUrl:          $this->profileLinks->urlOf($user->id) ?? '',
                displayDate:         $this->dateFormatter->format($user->lastdate),
                placeName:           $this->userPlaceFormatter->format((string) $user->place),
                ip:                  isset($visible[$user->id]) ? $user->ip : '',
                searchIpUrl:         isset($visible[$user->id]) ? $user->search_ip_url : '',
                ipViaProxy:          isset($visible[$user->id]) ? $user->ip_via_proxy : '',
                searchIpViaProxyUrl: isset($visible[$user->id]) ? $user->search_ip_via_proxy_url : '',
                browser:             isset($visible[$user->id]) ? $user->browser : '',
            )
        )->all();
    }
}
