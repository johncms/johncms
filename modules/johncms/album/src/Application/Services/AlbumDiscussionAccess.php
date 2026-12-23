<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Services;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Identity;
use Johncms\Modules\Album\Domain\Repository\AlbumSettingsRepositoryInterface;

final readonly class AlbumDiscussionAccess
{
    public function __construct(
        private AccessCheckerInterface $access,
        private AlbumSettingsRepositoryInterface $settings,
    ) {
    }

    public function allowsReading(): bool
    {
        return $this->settings->commentsEnabled()
            || $this->access->allows(AlbumPermissions::COMMENTS_ALWAYS_VIEW);
    }

    public function allowsReadingFor(Identity $identity): bool
    {
        return $this->settings->commentsEnabled()
            || $this->access->allowsFor($identity, AlbumPermissions::COMMENTS_ALWAYS_VIEW);
    }
}
