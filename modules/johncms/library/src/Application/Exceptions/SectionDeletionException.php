<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Exceptions;

use RuntimeException;

/** A section of the library was not deleted: it holds something, and it is not said where that goes. */
final class SectionDeletionException extends RuntimeException
{
}
