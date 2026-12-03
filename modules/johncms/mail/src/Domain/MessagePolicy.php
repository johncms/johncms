<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Domain;

/** The limits a personal message is held to. */
final class MessagePolicy
{
    /** The longest text of a message, in characters of its stored markup. */
    public const int MAX_LENGTH = 10000;

    /** How long the author may edit a message or delete it for both participants, in seconds. */
    public const int EDIT_WINDOW = 86400;

    public static function canChange(int $sentAt, int $now): bool
    {
        return $now < $sentAt + self::EDIT_WINDOW;
    }
}
