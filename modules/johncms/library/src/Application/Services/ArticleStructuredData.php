<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Services;

use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\Seo\StructuredData;

/**
 * An article of the library as an Article of schema.org, as a guest sees it: an article waiting
 * for moderation is seen by the moderators alone and is not described.
 *
 * The address is the one of the first part of the article, whatever part is open. The author is
 * named without a link: the profiles are closed to guests.
 */
final readonly class ArticleStructuredData
{
    public function __construct(
        private StructuredData $structuredData,
    ) {
    }

    /**
     * @param string $url         Absolute address of the article without a part.
     * @param string $description What the article says first, as its meta description.
     * @param string $cover       Absolute address of its cover; empty when it has none.
     */
    public function describe(LibraryText $article, string $url, string $description, string $cover): void
    {
        if (! (bool) $article->getAttribute('premod')) {
            return;
        }

        $node = [
            '@type'         => 'Article',
            'url'           => $url,
            'headline'      => (string) $article->getAttribute('name'),
            'datePublished' => date(DATE_ATOM, (int) $article->getAttribute('time')),
        ];

        if ($description !== '') {
            $node['description'] = $description;
        }

        $author = trim((string) $article->getAttribute('uploader'));
        if ($author !== '') {
            $node['author'] = ['@type' => 'Person', 'name' => $author];
        }

        if ($cover !== '') {
            $node['image'] = $cover;
        }

        $this->structuredData->add($node);
    }
}
