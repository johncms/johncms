<?php

declare(strict_types=1);

namespace Johncms\Modules\News\Application\Services;

use Johncms\Modules\News\Application\DTO\NewsArticleViewDTO;
use Johncms\Seo\PersonSchema;
use Johncms\Seo\StructuredData;

/**
 * A news article as a NewsArticle of schema.org: what a search engine shows of a story.
 *
 * The address is the one of the article without a page of its discussion. The author is
 * linked when their profile is open to guests (PersonSchema).
 */
final readonly class NewsArticleStructuredData
{
    public function __construct(
        private StructuredData $structuredData,
        private PersonSchema $persons,
    ) {
    }

    /**
     * @param string $url         Absolute address of the article.
     * @param string $description Its meta description.
     */
    public function describe(NewsArticleViewDTO $article, string $url, string $description): void
    {
        $node = [
            '@type'    => 'NewsArticle',
            'url'      => $url,
            'headline' => $article->record->name,
        ];

        $published = $article->record->publishedAt;
        if ($published !== null) {
            $node['datePublished'] = $published->format(DATE_ATOM);
        }

        $updated = $article->record->updatedAt;
        if ($updated !== null && ($published === null || $updated > $published)) {
            $node['dateModified'] = $updated->format(DATE_ATOM);
        }

        if ($description !== '') {
            $node['description'] = $description;
        }

        $author = trim($article->author->name ?? '');
        if ($author !== '') {
            $node['author'] = $this->persons->of($author, $article->author->id ?? null);
        }

        $this->structuredData->add($node);
    }
}
