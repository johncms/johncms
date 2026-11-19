<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\View;

use Johncms\Modules\Library\Application\Sections\LibrarySectionTree;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;
use Johncms\Utils\DateFormatterInterface;

/**
 * Articles as the listings of the library show them (components/article-card.twig): one query for
 * the ratings of the whole page, the sections from the tree already read.
 */
final readonly class LibraryArticleCards
{
    public function __construct(
        private LibraryTextRepositoryInterface $articles,
        private DateFormatterInterface $dateFormatter,
    ) {
    }

    /**
     * @param iterable<LibraryText> $articles
     * @param LibrarySectionTree|null $tree The sections, when the card names the one of the article.
     * @return list<array<string, mixed>>
     */
    public function present(iterable $articles, ?LibrarySectionTree $tree = null): array
    {
        $list = [];
        foreach ($articles as $article) {
            $list[] = $article;
        }
        $ratings = $this->articles->ratings(array_map(static fn (LibraryText $article): int => (int) $article->getKey(), $list));

        $cards = [];
        foreach ($list as $article) {
            $id = (int) $article->getKey();
            $sectionId = (int) $article->getAttribute('cat_id');
            $section = $tree?->get($sectionId);
            $uploaderId = (int) $article->getAttribute('uploader_id');

            $cards[] = [
                'id'          => $id,
                'url'         => $article->getAttribute('url'),
                'name'        => (string) $article->getAttribute('name'),
                'announce'    => (string) $article->getAttribute('announce'),
                'author_id'   => $uploaderId > 0 ? $uploaderId : null,
                'author'      => (string) $article->getAttribute('uploader'),
                'date'        => $this->dateFormatter->format((int) $article->getAttribute('time')),
                'rate'        => $ratings[$id]['rate'] ?? 0.0,
                'votes'       => $ratings[$id]['votes'] ?? 0,
                'views'       => (int) $article->getAttribute('count_views'),
                'comments'    => (int) $article->getAttribute('comm_count'),
                'section'     => $section !== null && $tree !== null ? ['name' => $section['name'], 'url' => $tree->url($sectionId)] : null,
            ];
        }

        return $cards;
    }
}
