<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Domain\Enums;

/**
 * Why an uploaded icon was refused; the controller turns it into a message.
 */
enum SiteIconProblem
{
    case NotUploaded;
    case TooLarge;
    case NotAPicture;
    case TooSmall;
    case NotProcessed;
    case NotSvg;
    case SvgTooLarge;
    /** An SVG alone: the phones and Google need the raster icon. */
    case SvgWithoutPicture;
}
