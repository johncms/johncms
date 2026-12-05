<?php

declare(strict_types=1);

namespace Johncms\Reactions\Application\Exceptions;

use RuntimeException;

/** The reaction cannot be put: not allowed, or a new kind past the limit; the message is meant for the visitor. */
final class ReactionRejectedException extends RuntimeException
{
}
