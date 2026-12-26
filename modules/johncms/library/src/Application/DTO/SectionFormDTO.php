<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\DTO;

use Johncms\Seo\MetaTags;

/**
 * What the form of a section of the library sends. The address follows the title while it is
 * linked to it, otherwise it is what was typed.
 */
final readonly class SectionFormDTO
{
    /**
     * @param int  $parentId      0 for the top of the library.
     * @param bool $holdsSections The section holds other sections, not articles.
     * @param bool $openToMembers The members write articles in it.
     */
    public function __construct(
        public int $parentId,
        public string $title = '',
        public string $description = '',
        public bool $holdsSections = false,
        public bool $openToMembers = false,
        public string $slug = '',
        public bool $slugLinked = true,
        public MetaTags $meta = new MetaTags(),
    ) {
    }
}
