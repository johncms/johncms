<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\DTO;

use Johncms\Modules\Library\Domain\Models\LibraryText;

/** An article as it was saved. A cover that could not be stored does not undo the rest. */
final readonly class SavedArticleDTO
{
    public function __construct(
        public LibraryText $article,
        public bool $coverSaved,
    ) {
    }
}
