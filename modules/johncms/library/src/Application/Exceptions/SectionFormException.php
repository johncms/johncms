<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Exceptions;

use RuntimeException;

final class SectionFormException extends RuntimeException
{
    /** @param array<string, list<string>> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('The form of the section is not valid.');
    }
}
