<?php

declare(strict_types=1);

namespace Johncms\Smilies\Application\Exceptions;

use RuntimeException;

/**
 * The form of a set of smilies was not accepted: what is wrong with the name, by the code of the language.
 */
final class SmileySetFormException extends RuntimeException
{
    /** @param array<string, list<string>> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('The form of the set of smilies is not valid.');
    }
}
