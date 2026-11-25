<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Services;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\CurrentUser;
use Johncms\Modules\Album\Application\Exceptions\AlbumEditForbiddenException;

final readonly class AlbumManagement
{
    public const int MAX_ALBUMS = 20;

    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private CurrentUser $currentUser,
    ) {
    }

    public function allows(int $ownerId): bool
    {
        return ($ownerId === $this->currentUser->id() && ! isset($this->currentUser->user()->ban['1']))
            || $this->accessChecker->allows(AlbumPermissions::MODERATE);
    }

    public function ensureAllowed(int $ownerId): void
    {
        if (! $this->allows($ownerId)) {
            throw new AlbumEditForbiddenException();
        }
    }
}
