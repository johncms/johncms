<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Modules\Mail\Application\DTO\BlockedUserDTO;
use Johncms\Modules\Mail\Domain\Repository\BlocklistRepositoryInterface;
use Johncms\Utils\DateFormatterInterface;

final readonly class GetBlocklistUseCase
{
    /** A user seen within this many seconds counts as online, as everywhere on the site. */
    private const int ONLINE_WINDOW = 300;

    public function __construct(
        private BlocklistRepositoryInterface $blocklist,
        private CurrentUser $currentUser,
        private DateFormatterInterface $dates,
    ) {
    }

    /** @return list<BlockedUserDTO> */
    public function execute(): array
    {
        $items = [];
        foreach ($this->blocklist->getList($this->currentUser->id()) as $row) {
            $user = $row->blockedUser;
            if ($user === null) {
                continue;
            }

            $items[] = new BlockedUserDTO(
                id: $user->id,
                name: $user->name,
                online: $user->lastdate > time() - self::ONLINE_WINDOW,
                since: $this->dates->day($row->time),
            );
        }

        return $items;
    }
}
