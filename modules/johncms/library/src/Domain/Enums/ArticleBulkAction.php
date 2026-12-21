<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Domain\Enums;

/** What can be done at once to the articles chosen in the list of the panel. */
enum ArticleBulkAction: string
{
    case PUBLISH = 'publish';
    case UNPUBLISH = 'unpublish';
    case MOVE = 'move';
    case DELETE = 'delete';
}
