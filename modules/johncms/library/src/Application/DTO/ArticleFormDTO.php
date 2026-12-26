<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\DTO;

use Johncms\Seo\MetaTags;

/**
 * What an article is saved with, whichever form sent it: the one of its author on the site or the
 * one of the panel. The address follows the title while it is linked to it, otherwise it is what
 * was typed.
 */
final readonly class ArticleFormDTO
{
    /**
     * @param string|null $text      Null leaves the text of a saved article as it is.
     * @param string      $tags      Separated by commas.
     * @param bool|null   $published Null leaves a saved article as it is and puts a new one into the queue of
     *                               the moderators; false hides the article from the readers.
     * @param int|null    $views     Null leaves the readings as they are.
     * @param string|null $coverPath A new picture sent for the cover; empty when it did not arrive whole.
     * @param MetaTags|null $meta    Null leaves them as they are: the author does not set them.
     */
    public function __construct(
        public int $sectionId,
        public string $name = '',
        public string $announce = '',
        public ?string $text = '',
        public string $tags = '',
        public bool $comments = true,
        public ?bool $published = null,
        public ?int $views = null,
        public string $slug = '',
        public bool $slugLinked = true,
        public ?string $coverPath = null,
        public ?MetaTags $meta = null,
    ) {
    }
}
