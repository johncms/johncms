<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Domain\Enums;

/**
 * Why an uploaded picture of the link previews was refused; the controller turns it into a message.
 */
enum SitePreviewProblem
{
    case NotUploaded;
    case TooLarge;
    case NotAPicture;
    case TooSmall;
    case NotProcessed;
}
