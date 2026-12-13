<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Services;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Identity;

final readonly class AlbumDiscussionAccess
{
    public function __construct(private AccessCheckerInterface $access)
    {
    }

    public function allowsReading(): bool
    {
        return (bool) config('johncms.mod_album_comm')
            || $this->access->allows(AlbumPermissions::COMMENTS_ALWAYS_VIEW);
    }

    public function allowsReadingFor(Identity $identity): bool
    {
        return (bool) config('johncms.mod_album_comm')
            || $this->access->allowsFor($identity, AlbumPermissions::COMMENTS_ALWAYS_VIEW);
    }
}
