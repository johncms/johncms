<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Sections;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Modules\Library\Application\Access\LibraryAccess;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;

/**
 * The cards of the sections right under one section, or under the top of the library, as the
 * listing of the sections shows them.
 */
final readonly class LibrarySectionCards
{
    public function __construct(
        private AccessCheckerInterface $access,
        private LibraryAccess $libraryAccess,
    ) {
    }

    /**
     * @param list<int>|null $only The sections of this page, when the listing is paged.
     * @return list<array<string, mixed>>
     */
    public function under(LibrarySectionTree $tree, int $parent, ?array $only = null): array
    {
        $moderator = $this->access->allows(LibraryPermissions::MODERATE);
        $mayWrite = $this->libraryAccess->mayWrite();
        $siblings = $tree->children($parent);
        $last = count($siblings) - 1;

        $cards = [];
        foreach ($siblings as $index => $id) {
            if ($only !== null && ! in_array($id, $only, true)) {
                continue;
            }

            $section = $tree->get($id);
            if ($section === null) {
                continue;
            }

            $cards[] = [
                'id'             => $id,
                'name'           => $section['name'],
                'url'            => $tree->url($id),
                'description'    => $section['description'],
                'holds_sections' => $section['dir'],
                'articles'       => $tree->articlesWithin($id),
                'sections'       => count($tree->children($id)),
                // Members write into a section of articles the moderators opened to them.
                'can_write'      => ! $section['dir'] && $section['user_add'] && $mayWrite && ! $moderator,
                'write_url'      => '/library/article/create?id=' . $id,
                'moderator'      => $moderator,
                'is_first'       => $index === 0,
                'is_last'        => $index === $last,
                'edit_url'       => '/library/section/' . $id . '/edit',
                'deletion'       => $moderator ? $tree->deletion($id) : null,
            ];
        }

        return $cards;
    }
}
