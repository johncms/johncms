<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Domain\Storage;

use Throwable;

/** The pictures on the covers of the articles. */
interface ArticleCoversInterface
{
    /** The address of the cover the page of the article shows; empty when the article has none. */
    public function pageCoverUrl(int $articleId): string;

    /**
     * Makes the picture the cover of the article, in place of the one it had.
     *
     * @param string $path The picture on the disk of the server.
     * @throws Throwable When it is not a picture or cannot be stored.
     */
    public function replace(int $articleId, string $path): void;

    /** Removes the cover in every size it is kept in. */
    public function delete(int $articleId): void;
}
