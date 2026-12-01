<?php

declare(strict_types=1);

namespace Johncms\Modules\Online\Application\UseCases;

use Johncms\Modules\Online\Application\DTO\OnlineItemDTO;
use Johncms\Modules\Online\Domain\Repository\OnlineGuestRepositoryInterface;
use Johncms\Users\GuestSession;
use Johncms\Users\UserPlaceFormatterInterface;
use Johncms\Utils\DurationFormatter;

final readonly class GetOnlineGuestsUseCase
{
    public function __construct(
        private OnlineGuestRepositoryInterface $repository,
        private UserPlaceFormatterInterface $userPlaceFormatter,
    ) {
    }

    public function count(): int
    {
        return $this->repository->countOnline();
    }

    /**
     * @return list<OnlineItemDTO>
     */
    public function getPage(int $limit, int $offset): array
    {
        $guests = $this->repository->getOnline($limit, $offset);
        $ips = $guests->map(static fn (GuestSession $guest): string => $guest->ip)->unique()->values()->all();
        $userAgentCounts = $this->repository->countUserAgentsByIp($ips);
        $now = time();

        return $guests->map(
            fn (GuestSession $guest): OnlineItemDTO => new OnlineItemDTO(
                id:                   0,
                name:                 __('Guest'),
                isOnline:             $guest->is_online,
                profileUrl:           '',
                role:                 '',
                lastVisit:            '',
                pageChanges:          $guest->movings,
                sessionDuration:      DurationFormatter::format($now - $guest->sestime),
                placeName:            $this->userPlaceFormatter->format((string) $guest->place),
                ip:                   $guest->ip,
                ipViaProxy:           $guest->ip_via_proxy,
                browser:              $guest->browser,
                userAgentCount:       $userAgentCounts[$guest->ip] ?? 0,
                secondsSinceActivity: max(0, $now - $guest->lastdate),
            )
        )->all();
    }
}
