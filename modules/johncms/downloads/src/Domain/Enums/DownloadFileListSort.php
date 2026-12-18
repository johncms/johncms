<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Domain\Enums;

use Johncms\Modules\Admin\Domain\Enums\SortDirection;

/**
 * What the list of the files in the panel can be ordered by. The query maps every case to its
 * column, so a value from the address never reaches the SQL itself.
 */
enum DownloadFileListSort: string
{
    case DATE = 'date';
    case TITLE = 'title';
    case DOWNLOADS = 'downloads';

    /** The direction the list takes when the column is first clicked: titles from A, the rest from the most. */
    public function defaultDirection(): SortDirection
    {
        return $this === self::TITLE ? SortDirection::ASC : SortDirection::DESC;
    }
}
