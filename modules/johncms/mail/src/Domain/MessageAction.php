<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Domain;

/** A change a participant makes to a conversation. */
enum MessageAction: string
{
    /** Hides a message from the one who does it; the other participant keeps it. */
    case Hide = 'hide';

    /** Replaces the text of a message; only the author, within the edit window. */
    case Edit = 'edit';

    /** Replaces a message with a mark for both participants; only the author, within the edit window. */
    case Delete = 'delete';

    /** Hides the whole current history from the one who does it. */
    case Clear = 'clear';
}
