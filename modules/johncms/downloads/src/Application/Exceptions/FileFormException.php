<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Exceptions;

use RuntimeException;

/** A form of a file in the panel that cannot be carried out as it was sent. */
final class FileFormException extends RuntimeException
{
    /**
     * @param list<string> $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('The form of the file was not accepted.');
    }
}
