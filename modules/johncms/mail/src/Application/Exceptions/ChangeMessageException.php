<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Exceptions;

use RuntimeException;

/** A change to a conversation that cannot be made; the message is for the user. */
final class ChangeMessageException extends RuntimeException
{
    public static function notFound(): self
    {
        return new self(d__('system', 'Wrong data'));
    }

    public static function expired(): self
    {
        return new self(__('A message can be changed only within a day after it was sent.'));
    }

    public static function invalidText(string $reason): self
    {
        return new self($reason);
    }
}
