<?php

declare(strict_types=1);

namespace Tests\Support;

use Johncms\Smilies\Domain\Smiley;
use Johncms\Smilies\Domain\SmileyFilesInterface;
use Johncms\Smilies\Domain\SmileyRepositoryInterface;
use Johncms\Smilies\Domain\SmileySet;
use Johncms\Smilies\SmiliesMap;
use Psr\Container\ContainerInterface;

/**
 * Smilies in the database of a functional test, where none are imported. Their pictures are only
 * named, unless the test stores one itself: cleanUp() removes those.
 */
final readonly class SmileyFixture
{
    public SmileyRepositoryInterface $repository;

    public SmileyFilesInterface $files;

    private SmiliesMap $map;

    public function __construct(ContainerInterface $container)
    {
        $this->repository = $container->get(SmileyRepositoryInterface::class);
        $this->files = $container->get(SmileyFilesInterface::class);
        $this->map = $container->get(SmiliesMap::class);
    }

    /** The simple signs, a category and the smilies of the staff. */
    public static function standard(ContainerInterface $container): self
    {
        $fixture = new self($container);
        $fixture->set('Simple', [':D', ':P', ':)', ':(']);
        $fixture->set('Emotions', [':aaa:', ':ah:', ':lol:']);
        $fixture->set('Staff', [':ban:'], staff: true);

        return $fixture;
    }

    /** @param list<string> $codes A smiley for each. */
    public function set(string $name, array $codes = [], bool $staff = false, bool $active = true): SmileySet
    {
        $set = $this->repository->createSet(['en' => $name], $staff, $active);
        foreach ($codes as $code) {
            $this->repository->addSmiley($set->id, 'smilies/test-' . bin2hex(random_bytes(6)) . '.gif', $code);
        }
        $this->map->refresh();

        return $set;
    }

    public function smiley(string $code): Smiley
    {
        return Smiley::query()->with('codes')
            ->whereHas('codes', static fn ($query) => $query->where('hash', sha1($code)))
            ->sole();
    }

    /** Has to run before the transaction of the test is rolled back: the rows say what to remove. */
    public function cleanUp(): void
    {
        $this->files->delete(array_filter([...Smiley::query()->pluck('path'), ...Smiley::query()->pluck('still')]));
        $this->map->refresh();
    }
}
