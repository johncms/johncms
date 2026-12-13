<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Exceptions;

use RuntimeException;

final class CategoryFormException extends RuntimeException
{
    /**
     * @param array<string, list<string>> $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('The form of the category is not valid.');
    }
}
