<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Sections;

/**
 * The tree of the sections of the library for the panel: each section under its parent, with how
 * deep it stands, what it holds and what can be done to it.
 */
final readonly class LibrarySectionRows
{
    /** @return list<array<string, mixed>> */
    public function map(LibrarySectionTree $tree): array
    {
        return $this->branch($tree, 0, 0);
    }

    /** @return list<array<string, mixed>> */
    private function branch(LibrarySectionTree $tree, int $parent, int $depth): array
    {
        $rows = [];

        foreach ($tree->children($parent) as $id) {
            $section = $tree->get($id);
            if ($section === null) {
                continue;
            }

            $rows[] = $this->row($tree, $section, $depth);
            array_push($rows, ...$this->branch($tree, $id, $depth + 1));
        }

        return $rows;
    }

    /**
     * @param array{id: int, parent: int, name: string, slug: string, description: string, dir: bool, user_add: bool} $section
     * @return array<string, mixed>
     */
    private function row(LibrarySectionTree $tree, array $section, int $depth): array
    {
        $id = $section['id'];

        return [
            'id'             => $id,
            'title'          => $section['name'],
            'description'    => $section['description'],
            'depth'          => $depth,
            'holds_sections' => $section['dir'],
            'open_to_write'  => ! $section['dir'] && $section['user_add'],
            // A section of sections holds no articles of its own: those under it are counted in their rows.
            'articles'       => $section['dir'] ? null : $tree->articleCount($id, true),
            'url'            => $tree->url($id),
        ];
    }
}
