<?php

declare(strict_types=1);

namespace Johncms\Reactions\Application\Exceptions;

use RuntimeException;

/** Too many reactions in a short time; the message is meant for the visitor. */
final class ReactionRateLimitException extends RuntimeException
{
}
