<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Domain;

use Johncms\Modules\Mail\Domain\DTO\DialogMessageDTO;

/** The limits a personal message is held to. */
final class MessagePolicy
{
    /** The longest text of a message, in characters of its stored markup. */
    public const int MAX_LENGTH = 10000;

    /** How long the author may edit a message or delete it for both participants, in seconds. */
    public const int EDIT_WINDOW = 86400;

    /** Whether the user may still edit the message or delete it for both participants. */
    public static function canChange(DialogMessageDTO $message, int $userId, int $now): bool
    {
        return self::isAuthor($message, $userId) && self::withinEditWindow($message, $now);
    }

    /** Whether the user wrote the message and it is still there to change. */
    public static function isAuthor(DialogMessageDTO $message, int $userId): bool
    {
        return $message->authorId === $userId && ! $message->isDeleted();
    }

    public static function withinEditWindow(DialogMessageDTO $message, int $now): bool
    {
        return $now < $message->sentAt + self::EDIT_WINDOW;
    }
}
