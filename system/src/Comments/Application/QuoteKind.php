<?php

declare(strict_types=1);

namespace Johncms\Comments\Application;

/** What an answer quotes of the message it answers: how much of that message is left to recall above it. */
enum QuoteKind
{
    /** Nothing: the answer recalls the message, its author and its first words. */
    case None;

    /** Something, but not known whose words, as in the quotes made before they carried a link: the author alone is recalled. */
    case Unlinked;

    /** The message itself, with a link to it: there is nothing left to recall. */
    case Linked;
}
