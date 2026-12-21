<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Sections;

use Johncms\Modules\Library\Domain\Models\LibraryCategory;
use Johncms\Modules\Library\Domain\Models\LibraryText;

/**
 * Reads every section of the library and the number of articles of each: two queries whatever the
 * size of the library.
 */
final readonly class LibrarySectionTreeReader
{
    public function read(): LibrarySectionTree
    {
        $rows = [];
        $sections = LibraryCategory::query()
            ->select(['id', 'parent', 'name', 'slug', 'description', 'dir', 'user_add'])
            ->orderBy('pos')
            ->orderBy('id')
            ->get();
        foreach ($sections as $section) {
            $rows[] = [
                'id'          => (int) $section->getAttribute('id'),
                'parent'      => (int) $section->getAttribute('parent'),
                'name'        => (string) $section->getAttribute('name'),
                'slug'        => trim((string) $section->getAttribute('slug')),
                'description' => (string) $section->getAttribute('description'),
                'dir'         => (bool) $section->getAttribute('dir'),
                'user_add'    => (bool) $section->getAttribute('user_add'),
            ];
        }

        $articles = [];
        $counts = LibraryText::query()
            ->selectRaw('`cat_id`, COUNT(*) AS `total`, SUM(CASE WHEN `premod` = 1 AND `active` = 1 THEN 1 ELSE 0 END) AS `published`')
            ->groupBy('cat_id')
            ->toBase()
            ->get();
        foreach ($counts as $count) {
            $articles[(int) $count->cat_id] = ['all' => (int) $count->total, 'published' => (int) $count->published];
        }

        return new LibrarySectionTree($rows, $articles);
    }
}
