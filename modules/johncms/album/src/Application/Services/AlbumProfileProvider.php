<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Services;

use Johncms\Auth\CurrentUser;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;
use Johncms\View\Profile\AccountRow;
use Johncms\View\Profile\AccountRowProviderInterface;
use Johncms\View\Profile\ProfileSection;
use Johncms\View\Profile\ProfileSectionProviderInterface;

final readonly class AlbumProfileProvider implements ProfileSectionProviderInterface, AccountRowProviderInterface
{
    public function __construct(
        private CurrentUser $currentUser,
        private AlbumPhotoRepositoryInterface $photos,
        private PhotoPresenter $presenter,
    ) {
    }

    public function profileSection(int $ownerId): ?ProfileSection
    {
        if (! $this->currentUser->isValid()) {
            return null;
        }

        $count = $this->photos->countPublicByOwner($ownerId);
        $thumbnails = [];
        if ($count > 0) {
            foreach ($this->photos->getPublicByOwner($ownerId, 4) as $photo) {
                $thumbnail = $this->presenter->thumbnail($photo);
                if ($thumbnail !== null) {
                    $thumbnails[] = $thumbnail;
                }
            }
        }

        return new ProfileSection(
            title: d__('album', 'Photo albums'),
            icon: 'images',
            url: '/album/user/' . $ownerId,
            counterLabel: sprintf(
                dn__('album', '%d photo in public albums', '%d photos in public albums', $count),
                $count,
            ),
            previewTemplate: $thumbnails === [] ? null : '@album/public/components/profile-preview.twig',
            previewData: [
                'photos' => $thumbnails,
                'more'   => max(0, $count - count($thumbnails)),
                'url'    => '/album/user/' . $ownerId,
            ],
            count: $count > 0 ? $count : null,
        );
    }

    public function accountRow(): ?AccountRow
    {
        if (! $this->currentUser->isValid()) {
            return null;
        }

        $id = $this->currentUser->id();

        return new AccountRow(
            title: d__('album', 'Photo albums'),
            url: '/album/user/' . $id,
            count: $this->photos->countByUsers([$id], null)[$id] ?? 0,
        );
    }
}
