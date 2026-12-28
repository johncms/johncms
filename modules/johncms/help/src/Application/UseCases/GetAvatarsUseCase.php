<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Modules\Help\Domain\Models\Avatar;
use Johncms\Modules\Help\Domain\Models\AvatarSet;
use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;
use Johncms\Modules\Help\Domain\Storage\AvatarFilesInterface;
use Johncms\System\i18n\LocalizedText;

final readonly class GetAvatarsUseCase
{
    public const int PER_PAGE = 50;

    private const int PREVIEWS = 5;

    public function __construct(
        private CurrentUser $currentUser,
        private AvatarCatalogRepositoryInterface $catalog,
        private AvatarFilesInterface $files,
        private LocalizedText $localizedText,
    ) {
    }

    /**
     * The sets of the catalogue, each with a few of its avatars to show what it holds.
     *
     * @return list<array{url: string, name: string, count: int, previews: list<string>}>
     */
    public function sets(): array
    {
        $sets = [];
        foreach ($this->catalog->getVisibleSets() as $set) {
            $sets[] = [
                'url'      => '/help/avatars/' . $set->id . '/',
                'name'     => $this->localizedText->pick($set->names),
                'count'    => (int) $set->avatars_count,
                'previews' => $this->previews($set->id),
            ];
        }

        return $sets;
    }

    /** @return list<string> */
    public function previews(int $setId): array
    {
        return array_values(
            $this->catalog->getAvatars($setId, self::PREVIEWS)->map(fn (Avatar $avatar): string => $this->files->url($avatar->path))->all()
        );
    }

    /** How many avatars the members can choose from. */
    public function total(): int
    {
        return (int) $this->catalog->getVisibleSets()->sum('avatars_count');
    }

    public function findSet(int $id): ?AvatarSet
    {
        return $this->catalog->findVisibleSet($id);
    }

    public function count(int $setId): int
    {
        return $this->catalog->countAvatars($setId);
    }

    /**
     * @return list<array{picture: string, set_url: string}>
     */
    public function getPage(int $setId, int $limit, int $offset): array
    {
        $items = [];
        foreach ($this->catalog->getAvatars($setId, $limit, $offset) as $avatar) {
            $items[] = [
                'picture' => $this->files->url($avatar->path),
                'set_url' => $this->currentUser->isValid() ? '/help/avatars/' . $setId . '/set/' . $avatar->id . '/' : '',
            ];
        }

        return $items;
    }
}
