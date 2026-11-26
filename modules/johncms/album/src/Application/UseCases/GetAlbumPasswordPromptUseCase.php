<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Modules\Album\Application\DTO\AlbumPasswordPromptDTO;
use Johncms\Modules\Album\Application\Exceptions\AlbumPasswordRequiredException;
use Johncms\Modules\Album\Domain\Repository\AlbumRepositoryInterface;

/**
 * The album behind a password prompt. Its name and owner are public anyway: the list of the
 * owner's albums shows them to everyone.
 */
final readonly class GetAlbumPasswordPromptUseCase
{
    public function __construct(
        private AlbumRepositoryInterface $albums,
    ) {
    }

    public function execute(AlbumPasswordRequiredException $required): AlbumPasswordPromptDTO
    {
        return new AlbumPasswordPromptDTO(
            albumId: $required->albumId,
            albumName: $this->albums->findById($required->albumId)->name ?? '',
            ownerId: $required->ownerId,
            ownerName: $this->albums->findUserById($required->ownerId)->name ?? '',
        );
    }
}
