<?php

declare(strict_types=1);

namespace Johncms\Mentions\Exceptions;

use RuntimeException;

/** A text mentions more people than one text may; the message is for the author. */
final class MentionLimitException extends RuntimeException
{
}
