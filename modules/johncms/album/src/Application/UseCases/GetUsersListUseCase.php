<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\StaffTitles;
use Johncms\Auth\CurrentUser;
use Johncms\Modules\Album\Application\Services\AlbumImages;
use Johncms\Modules\Album\Application\Services\AlbumPermissions;
use Johncms\Modules\Album\Domain\Enums\AlbumImageVariant;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;
use Johncms\Modules\Album\Domain\Repository\AlbumRepositoryInterface;
use Johncms\Users\Gender;
use Johncms\Users\User;

final readonly class GetUsersListUseCase
{
    /** How many of an owner's latest open photos the catalog shows. */
    private const int PREVIEWS = 3;

    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private AlbumRepositoryInterface $albumRepository,
        private AlbumPhotoRepositoryInterface $albumPhotoRepository,
        private CurrentUser $currentUser,
        private StaffTitles $staffTitles,
    ) {
    }

    public function count(?Gender $gender): int
    {
        return $this->albumRepository->countOwners($gender, $this->restrictForUser());
    }

    /**
     * @return list<array{id: int, name: string, online: bool, role: string, albums: int, photos: int, url: string, previews: list<string>}>
     */
    public function getPage(?Gender $gender, int $limit, int $offset): array
    {
        $restrictForUser = $this->restrictForUser();

        $users = $this->albumRepository->getOwners($gender, $restrictForUser, $limit, $offset);

        $userIds = $users->map(static fn (User $user): int => $user->id)->all();
        $photoCounts = $this->albumPhotoRepository->countByUsers($userIds, $restrictForUser);
        $previews = $this->albumPhotoRepository->latestPublicIdsByOwners($userIds, self::PREVIEWS);
        $this->staffTitles->preload($userIds);

        return $users->map(fn (User $user): array => [
            'id'     => $user->id,
            'name'   => $user->name,
            'online' => $user->is_online,
            'role'   => $this->staffTitles->titleFor($user->id),
            'albums' => $user->count_albums ?? 0,
            'photos' => $photoCounts[$user->id] ?? 0,
            'url'    => '/album/user/' . $user->id,
            'previews' => array_map(
                static fn (int $photoId): string => AlbumImages::url($photoId, AlbumImageVariant::Tile),
                $previews[$user->id] ?? [],
            ),
        ])->values()->all();
    }

    /**
     * Moderators see all albums; regular users only see non-private albums and their own.
     */
    private function restrictForUser(): ?int
    {
        return $this->accessChecker->allows(AlbumPermissions::MODERATE)
            ? null
            : $this->currentUser->id();
    }
}
