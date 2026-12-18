<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Domain\Enums;

/** What can be done at once to the files chosen in the list of the panel. */
enum DownloadFileBulkAction: string
{
    case ACCEPT = 'accept';
    case MOVE = 'move';
    case DELETE = 'delete';
}
