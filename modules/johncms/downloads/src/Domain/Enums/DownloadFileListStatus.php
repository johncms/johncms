<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Domain\Enums;

/** Which files the list of the panel shows by their moderation. */
enum DownloadFileListStatus: string
{
    case ANY = '';
    case PUBLISHED = 'published';
    case AWAITING = 'awaiting';
    case HIDDEN = 'hidden';
}
