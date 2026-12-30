<?php

declare(strict_types=1);

namespace Johncms\Smilies;

use Johncms\Cache\CacheInterface;
use Johncms\Database\TransactionManagerInterface;
use Johncms\Smilies\Domain\Smiley;
use Johncms\Smilies\Domain\SmileyFilesInterface;
use Johncms\Smilies\Domain\SmileyRepositoryInterface;
use Johncms\Smilies\Domain\SmileySet;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The smilies of the site as its pages need them: the picture of every code, and the sets that are
 * offered. Read from the database once and kept in the cache until a smiley or a set changes.
 *
 * The two parts differ on purpose. A hidden smiley, or one of a hidden set, is offered nowhere,
 * but it is still drawn in the texts that hold its code.
 *
 * @phpstan-type OfferedSet array{
 *     id: int,
 *     names: array<string, string>,
 *     staff: bool,
 *     smilies: list<array{code: string, path: string, still: string|null, aliases: list<string>}>,
 * }
 * @phpstan-type Pictures array{usr: array<string, string>, adm: array<string, string>}
 */
final class SmiliesMap implements ResetInterface
{
    private const string CACHE_KEY = 'smilies_map_2';
    private const string CACHE_TAG = 'smilies';

    /** @var array{pictures: Pictures, stills: array<string, string>, sets: list<OfferedSet>}|null */
    private ?array $map = null;

    /** @var Pictures|null */
    private ?array $urls = null;

    /** @var array<string, string>|null */
    private ?array $stills = null;

    public function __construct(
        private readonly SmileyRepositoryInterface $repository,
        private readonly SmileyFilesInterface $files,
        private readonly CacheInterface $cache,
        private readonly TransactionManagerInterface $transactions,
    ) {
    }

    /**
     * The codes everyone may use (`usr`) and those of the staff (`adm`), each to the address of
     * the picture.
     *
     * @return Pictures
     */
    public function get(): array
    {
        return $this->urls ??= array_map(
            fn (array $paths): array => array_map($this->files->url(...), $paths),
            $this->map()['pictures'],
        );
    }

    /**
     * The address of the picture without the motion, by the address of the animated one. A picture
     * that has none is not here.
     *
     * @return array<string, string>
     */
    public function stills(): array
    {
        if ($this->stills === null) {
            $this->stills = [];
            foreach ($this->map()['stills'] as $path => $still) {
                $this->stills[$this->files->url($path)] = $this->files->url($still);
            }
        }

        return $this->stills;
    }

    /**
     * The sets that are offered and hold something, in their order.
     *
     * @return list<OfferedSet>
     */
    public function sets(bool $withAdminSmilies): array
    {
        return array_values(array_filter(
            $this->map()['sets'],
            static fn (array $set): bool => $withAdminSmilies || ! $set['staff'],
        ));
    }

    public function url(string $path): string
    {
        return $this->files->url($path);
    }

    /** Whether the code draws a smiley other than the one with the given picture. */
    public function isTaken(string $code, string $exceptPath = ''): bool
    {
        $pictures = $this->map()['pictures'];
        $paths = array_filter([$pictures['usr'][$code] ?? null, $pictures['adm'][$code] ?? null]);

        return array_diff($paths, [$exceptPath]) !== [];
    }

    /**
     * To be called after every change of the smilies. Inside a transaction the map is dropped once
     * more when it commits: another request may have kept the old one in between.
     */
    public function refresh(): void
    {
        $this->forget();
        $this->transactions->afterCommit($this->forget(...));
    }

    public function reset(): void
    {
        $this->map = null;
        $this->urls = null;
        $this->stills = null;
    }

    private function forget(): void
    {
        $this->reset();
        $this->cache->invalidateTags(self::CACHE_TAG);
    }

    /** @return array{pictures: Pictures, stills: array<string, string>, sets: list<OfferedSet>} */
    private function map(): array
    {
        return $this->map ??= $this->cache->rememberForever(self::CACHE_KEY, $this->build(...), [self::CACHE_TAG]);
    }

    /** @return array{pictures: Pictures, stills: array<string, string>, sets: list<OfferedSet>} */
    private function build(): array
    {
        $sets = $this->repository->getSetsWithSmilies();
        $offered = [];
        $pictures = ['usr' => [], 'adm' => []];
        $stills = [];
        $cyrillic = ['usr' => [], 'adm' => []];

        foreach ($sets as $set) {
            $group = $set->staff ? 'adm' : 'usr';
            foreach ($set->smilies as $smiley) {
                if ($smiley->still !== null) {
                    $stills[$smiley->path] = $smiley->still;
                }
                foreach ($smiley->codes as $code) {
                    $pictures[$group][$code->code] = $smiley->path;
                    $spelling = SmileyCodeFormat::cyrillic($code->code);
                    if ($spelling !== null) {
                        $cyrillic[$group][$spelling] = $smiley->path;
                    }
                }
            }
            if ($set->active) {
                $offered[] = $this->offered($set);
            }
        }

        return [
            // A code that was given wins over the Cyrillic spelling of another one.
            'pictures' => ['usr' => $pictures['usr'] + $cyrillic['usr'], 'adm' => $pictures['adm'] + $cyrillic['adm']],
            'stills'   => $stills,
            'sets'     => array_values(array_filter($offered, static fn (array $set): bool => $set['smilies'] !== [])),
        ];
    }

    /** @return OfferedSet */
    private function offered(SmileySet $set): array
    {
        return [
            'id'      => $set->id,
            'names'   => $set->names,
            'staff'   => $set->staff,
            'smilies' => array_values(
                $set->smilies
                    ->filter(static fn (Smiley $smiley): bool => $smiley->active)
                    ->map(static fn (Smiley $smiley): array => [
                        'code'    => $smiley->mainCode(),
                        'path'    => $smiley->path,
                        'still'   => $smiley->still,
                        'aliases' => array_values(array_unique(array_filter([
                            SmileyCodeFormat::cyrillic($smiley->mainCode()),
                            ...$smiley->otherCodes(),
                        ]))),
                    ])
                    ->all()
            ),
        ];
    }
}
