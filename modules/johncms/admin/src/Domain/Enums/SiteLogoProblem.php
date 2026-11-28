<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Domain\Enums;

/**
 * Why an uploaded logo was refused; the controller turns it into a message.
 */
enum SiteLogoProblem
{
    case NotUploaded;
    case TooLarge;
    case NotAPicture;
    case NotProcessed;
}
