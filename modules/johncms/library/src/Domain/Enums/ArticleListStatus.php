<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Domain\Enums;

/** Which articles the list of the panel shows by whether the readers see them. */
enum ArticleListStatus: string
{
    case ANY = '';
    case PUBLISHED = 'published';
    case AWAITING = 'awaiting';
    case HIDDEN = 'hidden';
}
