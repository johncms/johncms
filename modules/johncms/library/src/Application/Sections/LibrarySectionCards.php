<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Sections;

use Johncms\Modules\Library\Application\View\ArticleFormLinks;

/**
 * The cards of the sections right under one section, or under the top of the library, as the
 * listing of the sections shows them.
 */
final readonly class LibrarySectionCards
{
    public function __construct(
        private ArticleFormLinks $formLinks,
    ) {
    }

    /**
     * @param list<int>|null $only The sections of this page, when the listing is paged.
     * @return list<array<string, mixed>>
     */
    public function under(LibrarySectionTree $tree, int $parent, ?array $only = null): array
    {
        $cards = [];
        foreach ($tree->children($parent) as $id) {
            if ($only !== null && ! in_array($id, $only, true)) {
                continue;
            }

            $section = $tree->get($id);
            if ($section === null) {
                continue;
            }

            // Members write into a section of articles the moderators opened to them.
            $writeUrl = ! $section['dir'] && $section['user_add'] ? $this->formLinks->create($id, true) : '';
            $cards[] = [
                'id'             => $id,
                'name'           => $section['name'],
                'url'            => $tree->url($id),
                'description'    => $section['description'],
                'holds_sections' => $section['dir'],
                'articles'       => $tree->articlesWithin($id),
                'sections'       => count($tree->children($id)),
                'write_url'      => $writeUrl,
            ];
        }

        return $cards;
    }
}
