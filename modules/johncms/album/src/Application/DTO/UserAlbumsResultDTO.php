<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\DTO;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Modules\Album\Domain\Models\Album;
use Johncms\Users\User;

final readonly class UserAlbumsResultDTO
{
    /**
     * @param Collection<int, Album> $albums
     * @param array<int, list<int>> $coverIds The latest photos of each album open to the viewer, the newest first.
     * @param array<int, true> $lockedCovers
     */
    public function __construct(
        public User $owner,
        public Collection $albums,
        public bool $canCreate,
        public bool $canManage,
        public array $coverIds,
        public array $lockedCovers,
    ) {
    }
}
