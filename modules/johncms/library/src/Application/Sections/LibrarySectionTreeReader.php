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
        foreach (LibraryCategory::query()->select(['id', 'parent', 'name', 'dir', 'pos'])->orderBy('pos')->orderBy('id')->get() as $section) {
            $rows[] = [
                'id'     => (int) $section->getAttribute('id'),
                'parent' => (int) $section->getAttribute('parent'),
                'name'   => (string) $section->getAttribute('name'),
                'dir'    => (bool) $section->getAttribute('dir'),
                'pos'    => (int) $section->getAttribute('pos'),
            ];
        }

        $articles = [];
        $counts = LibraryText::query()
            ->selectRaw('`cat_id`, COUNT(*) AS `total`, SUM(CASE WHEN `premod` = 1 THEN 1 ELSE 0 END) AS `published`')
            ->groupBy('cat_id')
            ->toBase()
            ->get();
        foreach ($counts as $count) {
            $articles[(int) $count->cat_id] = ['all' => (int) $count->total, 'published' => (int) $count->published];
        }

        return new LibrarySectionTree($rows, $articles);
    }
}
