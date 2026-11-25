<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Auth\Password\PasswordHasherInterface;
use Johncms\Modules\Album\Application\DTO\EditAlbumContextDTO;
use Johncms\Modules\Album\Application\DTO\SaveAlbumCommand;
use Johncms\Modules\Album\Application\Exceptions\AlbumValidationException;
use Johncms\Modules\Album\Application\Services\RecentPublicPhotos;
use Johncms\Modules\Album\Domain\Enums\AlbumAccess;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;
use Johncms\Modules\Album\Domain\Repository\AlbumRepositoryInterface;

final readonly class SaveAlbumUseCase
{
    public function __construct(
        private AlbumRepositoryInterface $albumRepository,
        private AlbumPhotoRepositoryInterface $photoRepository,
        private RecentPublicPhotos $recentPhotos,
        private PasswordHasherInterface $hasher,
    ) {
    }

    public function execute(SaveAlbumCommand $command, EditAlbumContextDTO $context): void
    {
        $name = trim($command->name);
        $description = mb_substr(trim($command->description), 0, 500);
        $password = trim($command->password);
        $access = $command->access;
        $savedHash = $context->album?->access === AlbumAccess::Password->value ? $context->album->password : null;

        $errors = [];

        $nameLength = mb_strlen($name);
        if ($nameLength < 2 || $nameLength > 150) {
            $errors[] = __('Title') . ': ' . __('Invalid length');
        }

        if ($access === AlbumAccess::Password->value) {
            if ($password === '' && ($savedHash === null || $savedHash === '')) {
                $errors[] = __('You have not entered password');
            } elseif ($password !== '' && (mb_strlen($password) < 3 || mb_strlen($password) > 15 || str_contains($password, "\0"))) {
                $errors[] = __('Password') . ': ' . __('Invalid length');
            }
        }

        if (AlbumAccess::tryFrom($access) === null) {
            $errors[] = __('Wrong data');
        }

        // The album name must be unique within the owner's albums (only checked on create).
        if (! $context->isEdit() && $this->albumRepository->existsByNameForUser($context->ownerId, $name)) {
            $errors[] = __('The album already exists');
        }

        if ($errors !== []) {
            throw new AlbumValidationException($errors);
        }

        $hash = $access === AlbumAccess::Password->value
            ? ($password === '' ? $savedHash : $this->hasher->hash($password))
            : null;

        if ($context->isEdit()) {
            $album = $context->album;
            $publicAccessChanged = ($album->access === AlbumAccess::Public->value) !== ($access === AlbumAccess::Public->value);
            // Cascade the album access level to all of its photos.
            $this->photoRepository->setAccessForAlbum($album->id, $access);
            $this->albumRepository->update($album, $name, $description, $hash, $access);
            if ($publicAccessChanged) {
                $this->recentPhotos->invalidate();
            }

            return;
        }

        $this->albumRepository->create($context->ownerId, $name, $description, $hash, $access);
    }
}
