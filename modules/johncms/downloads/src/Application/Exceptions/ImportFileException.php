<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Exceptions;

use RuntimeException;

/**
 * A file was not imported: the link, the name or the type of the file is not accepted, or the
 * file could not be fetched.
 */
final class ImportFileException extends RuntimeException
{
    /**
     * @param list<string> $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('The file was not imported.');
    }
}
