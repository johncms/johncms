<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Sections;

/**
 * Every section of the library as one read saw it: who holds whom, what each one holds, and where
 * the contents of a section may go. Worked out in memory, so a page asks the database once.
 */
final readonly class LibrarySectionTree
{
    /** @var array<int, array{id: int, parent: int, name: string, slug: string, description: string, dir: bool, user_add: bool}> */
    private array $sections;

    /** @var array<int, list<int>> The sections right under each one, 0 for the top. */
    private array $childrenOf;

    /**
     * @param list<array{id: int, parent: int, name: string, slug: string, description: string, dir: bool, user_add: bool}> $rows In the order of the listing.
     * @param array<int, array{all: int, published: int}>                       $articles The articles of each section that holds any.
     */
    public function __construct(array $rows, private array $articles = [])
    {
        $sections = [];
        $childrenOf = [];
        foreach ($rows as $row) {
            $sections[$row['id']] = $row;
            $childrenOf[$row['parent']][] = $row['id'];
        }
        $this->sections = $sections;
        $this->childrenOf = $childrenOf;
    }

    public function has(int $id): bool
    {
        return isset($this->sections[$id]);
    }

    /**
     * Every section, in the order of the listing.
     *
     * @return list<array{id: int, parent: int, name: string, slug: string, description: string, dir: bool, user_add: bool}>
     */
    public function all(): array
    {
        return array_values($this->sections);
    }

    /**
     * One section as it was read.
     *
     * @return array{id: int, parent: int, name: string, slug: string, description: string, dir: bool, user_add: bool}|null
     */
    public function get(int $id): ?array
    {
        return $this->sections[$id] ?? null;
    }

    /** Address of the section, from the slugs of it and of those above it. */
    public function url(int $id): string
    {
        $slugs = [];
        $seen = [];
        while (isset($this->sections[$id]) && ! isset($seen[$id])) {
            $seen[$id] = true;
            array_unshift($slugs, $this->sections[$id]['slug']);
            $id = $this->sections[$id]['parent'];
        }

        return '/library/' . implode('/', $slugs) . '/';
    }

    /** Published articles of the section and of every section under it. */
    public function articlesWithin(int $id): int
    {
        $total = $this->articleCount($id);
        foreach ($this->descendants($id) as $descendant) {
            $total += $this->articleCount($descendant);
        }

        return $total;
    }

    /**
     * The sections right under the given one, 0 for the top of the library, in their order.
     *
     * @return list<int>
     */
    public function children(int $id): array
    {
        return $this->childrenOf[$id] ?? [];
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
            foreach ($this->children(array_shift($queue)) as $child) {
                if (! isset($found[$child])) {
                    $found[$child] = $child;
                    $queue[] = $child;
                }
            }
        }

        return array_values($found);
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
