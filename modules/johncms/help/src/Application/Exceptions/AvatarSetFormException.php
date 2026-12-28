<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\Exceptions;

use RuntimeException;

/**
 * The form of a set of avatars was not accepted: what is wrong with the name, by the code of the language.
 */
final class AvatarSetFormException extends RuntimeException
{
    /** @param array<string, list<string>> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('The form of the set of avatars is not valid.');
    }
}
