<?php

declare(strict_types=1);

namespace Johncms\Smilies\Domain;

use RuntimeException;

/** The file cannot be a picture of a smiley. */
final class SmileyPictureException extends RuntimeException
{
}
