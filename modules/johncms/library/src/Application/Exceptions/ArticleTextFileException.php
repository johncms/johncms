<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Exceptions;

use RuntimeException;

/** The text file of an article cannot be taken; the message is for whoever sent it. */
final class ArticleTextFileException extends RuntimeException
{
}
