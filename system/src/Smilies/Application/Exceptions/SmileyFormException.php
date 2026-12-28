<?php

declare(strict_types=1);

namespace Johncms\Smilies\Application\Exceptions;

use RuntimeException;

/**
 * The form of a smiley was not accepted: what is wrong, by the field (code, other_codes, picture).
 */
final class SmileyFormException extends RuntimeException
{
    /** @param array<string, list<string>> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('The form of the smiley is not valid.');
    }
}
