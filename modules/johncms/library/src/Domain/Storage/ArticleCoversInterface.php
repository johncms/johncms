<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Domain\Storage;

/** The pictures on the covers of the articles. */
interface ArticleCoversInterface
{
    /** The address of the cover the page of the article shows; empty when the article has none. */
    public function pageCoverUrl(int $articleId): string;

    /** Removes the cover in every size it is kept in. */
    public function delete(int $articleId): void;
}
