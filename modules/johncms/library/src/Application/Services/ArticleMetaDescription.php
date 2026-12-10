<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Services;

use Johncms\Content\DescriptionExcerpt;
use Johncms\Modules\Library\Domain\Models\LibraryText;

/**
 * The meta description of an article: the start of its text.
 *
 * The text comes before the announcement on purpose. The announcements of the existing
 * articles are mostly a tagline of a few words or the first hundred characters of the text cut
 * in the middle of a word, and the start of the text says more in a search snippet. The
 * announcement is what is left when the text holds nothing but code or video, and the name of
 * the article when the announcement is empty too.
 *
 * Only the start of the text is read: the caller passes the first page of it, already split,
 * since cleaning the whole of a long article for a line of 160 characters would slow every view.
 */
final readonly class ArticleMetaDescription
{
    public function __construct(
        private DescriptionExcerpt $excerpt,
    ) {
    }

    public function of(LibraryText $article, string $firstPage): string
    {
        $text = $this->excerpt->of($firstPage);
        if ($text !== '') {
            return $text;
        }

        $announce = $this->excerpt->of((string) $article->getAttribute('announce'));

        return $announce !== '' ? $announce : (string) $article->getAttribute('name');
    }
}
