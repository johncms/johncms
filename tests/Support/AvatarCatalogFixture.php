<?php

declare(strict_types=1);

namespace Tests\Support;

use Johncms\Modules\Help\Domain\Models\Avatar;
use Johncms\Modules\Help\Domain\Models\AvatarSet;
use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;
use Johncms\Modules\Help\Domain\Storage\AvatarFilesInterface;
use Psr\Container\ContainerInterface;

/**
 * Sets of avatars with real pictures on the disk of the site; cleanUp() removes the pictures.
 */
final readonly class AvatarCatalogFixture
{
    public AvatarCatalogRepositoryInterface $catalog;

    public AvatarFilesInterface $files;

    public function __construct(ContainerInterface $container)
    {
        $this->catalog = $container->get(AvatarCatalogRepositoryInterface::class);
        $this->files = $container->get(AvatarFilesInterface::class);
    }

    public function set(string $name, int $avatars = 0, bool $active = true): AvatarSet
    {
        $set = $this->catalog->createSet(['en' => $name], $active);
        for ($i = 0; $i < $avatars; $i++) {
            $this->catalog->addAvatar($set->id, $this->files->add(self::shippedPicture()));
        }

        return $set;
    }

    /**
     * The English names of every set, in the order they stand.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_values($this->catalog->getSets()->map(static fn (AvatarSet $set): string => $set->names['en'] ?? '')->all());
    }

    /** Has to run before the transaction of the test is rolled back: the rows say what to remove. */
    public function cleanUp(): void
    {
        $this->files->delete(Avatar::query()->get()->map(static fn (Avatar $avatar): string => $avatar->path)->all());
    }

    public static function shippedPicture(): string
    {
        return ROOT_PATH . 'modules/johncms/help/resources/avatars/cats/01.webp';
    }
}
