<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Sections;

/**
 * Every section of the library as one read saw it: who holds whom, what each one holds, and where
 * the contents of a section may go. Worked out in memory, so a page asks the database once.
 */
final readonly class LibrarySectionTree
{
    /** @var array<int, array{id: int, parent: int, name: string, dir: bool}> */
    private array $sections;

    /**
     * @param list<array{id: int, parent: int, name: string, dir: bool, pos: int}> $rows In the order of the listing.
     * @param array<int, array{all: int, published: int}>                       $articles The articles of each section that holds any.
     */
    public function __construct(array $rows, private array $articles = [])
    {
        $sections = [];
        foreach ($rows as $row) {
            $sections[$row['id']] = ['id' => $row['id'], 'parent' => $row['parent'], 'name' => $row['name'], 'dir' => $row['dir']];
        }
        $this->sections = $sections;
    }

    public function has(int $id): bool
    {
        return isset($this->sections[$id]);
    }

    /**
     * The sections right under the given one, 0 for the top of the library, in their order.
     *
     * @return list<int>
     */
    public function children(int $id): array
    {
        $children = [];
        foreach ($this->sections as $section) {
            if ($section['parent'] === $id) {
                $children[] = $section['id'];
            }
        }

        return $children;
    }

    /** Articles of the section itself; those waiting for a moderator only when asked for. */
    public function articleCount(int $id, bool $withUnpublished = false): int
    {
        return $this->articles[$id][$withUnpublished ? 'all' : 'published'] ?? 0;
    }

    /** Neither sections nor articles, published or not, are under it. */
    public function isEmpty(int $id): bool
    {
        return $this->children($id) === [] && $this->articleCount($id, true) === 0;
    }

    /**
     * The sections under the given one at every depth, the given one excluded.
     *
     * @return list<int>
     */
    public function descendants(int $id): array
    {
        $found = [];
        $queue = [$id];
        while ($queue !== []) {
            $parent = array_shift($queue);
            foreach ($this->sections as $section) {
                if ($section['parent'] === $parent && ! in_array($section['id'], $found, true)) {
                    $found[] = $section['id'];
                    $queue[] = $section['id'];
                }
            }
        }

        return $found;
    }

    /**
     * Where the contents of a section may be moved before it is deleted: the sections of the same
     * kind, neither the section itself nor one under it, each named by its whole path.
     *
     * @return list<array{id: int, name: string}>
     */
    public function moveTargets(int $id): array
    {
        if (! $this->has($id)) {
            return [];
        }

        $excluded = [$id, ...$this->descendants($id)];
        $targets = [];
        foreach ($this->sections as $section) {
            if ($section['dir'] === $this->sections[$id]['dir'] && ! in_array($section['id'], $excluded, true)) {
                $targets[] = ['id' => $section['id'], 'name' => $this->pathName($section['id'])];
            }
        }
        usort($targets, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        return $targets;
    }

    public function mayMoveInto(int $id, int $target): bool
    {
        foreach ($this->moveTargets($id) as $candidate) {
            if ($candidate['id'] === $target) {
                return true;
            }
        }

        return false;
    }

    /**
     * What the question before deleting the section needs.
     *
     * @return array{id: int, name: string, empty: bool, targets: list<array{id: int, name: string}>}
     */
    public function deletion(int $id): array
    {
        return [
            'id'      => $id,
            'name'    => $this->sections[$id]['name'] ?? '',
            'empty'   => $this->isEmpty($id),
            'targets' => $this->moveTargets($id),
        ];
    }

    /** The names of the section and of those above it, from the top: "Programming / PHP". */
    public function pathName(int $id): string
    {
        $names = [];
        $seen = [];
        while (isset($this->sections[$id]) && ! isset($seen[$id])) {
            $seen[$id] = true;
            array_unshift($names, $this->sections[$id]['name']);
            $id = $this->sections[$id]['parent'];
        }

        return implode(' / ', $names);
    }
}
