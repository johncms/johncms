<?php

declare(strict_types=1);

namespace Johncms\Reactions\Application\Exceptions;

use RuntimeException;

/** The visitor may not react here; the message is meant for them. */
final class ReactionAccessDeniedException extends RuntimeException
{
}
