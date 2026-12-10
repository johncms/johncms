<?php

declare(strict_types=1);

namespace Tests\Functional\News;

use Dom\HTMLDocument;
use Johncms\Modules\Collections\Application\Api\CollectionsApiInterface;
use Johncms\Modules\Collections\Application\DTO\CollectionItemFormDTO;
use Johncms\Modules\Collections\Application\Services\CollectionDeclarationsSynchronizer;
use Johncms\Modules\News\Application\Collections\NewsReadServiceInterface;
use Tests\Functional\FunctionalTestCase;

/**
 * A news article is described to search engines as a NewsArticle and previewed as an article.
 */
final class NewsArticleStructuredDataTest extends FunctionalTestCase
{
    public function testAnArticleIsANewsArticle(): void
    {
        $this->container()->get(CollectionDeclarationsSynchronizer::class)->synchronize();
        $collection = $this->container()->get(NewsReadServiceInterface::class)->collection()->id;
        $this->container()->get(CollectionsApiInterface::class)->addItem(
            new CollectionItemFormDTO(
                collectionId: $collection,
                sectionId:    null,
                code:         'release',
                name:         'A new release',
                active:       true,
                activeFrom:   '2026-11-01 10:00:00',
                activeTo:     null,
                sort:         100,
                previewText:  'What is new',
                detailText:   '<p>What is new in the release.</p>',
                values:       [],
            ),
        );

        $response = $this->handleRequest('/news/release.html');
        self::assertSame(200, $response->getStatusCode());
        $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
        $graph = json_decode((string) $page->querySelector('script[type="application/ld+json"]')?->textContent, true, flags: JSON_THROW_ON_ERROR)['@graph'];
        $article = array_values(array_filter($graph, static fn (array $node): bool => $node['@type'] === 'NewsArticle'))[0] ?? null;

        self::assertSame('article', $page->querySelector('meta[property="og:type"]')?->getAttribute('content'));
        self::assertNotNull($article);
        self::assertSame('A new release', $article['headline']);
        self::assertStringEndsWith('/news/release.html', $article['url']);
        self::assertStringStartsWith('2026-11-01T', $article['datePublished']);
    }
}
