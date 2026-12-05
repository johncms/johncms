<?php

declare(strict_types=1);

namespace Johncms\Reactions\Application\Exceptions;

use RuntimeException;

/** The object does not exist, the visitor may not see it, or the reactions are switched off. */
final class ReactionSubjectNotFoundException extends RuntimeException
{
}
