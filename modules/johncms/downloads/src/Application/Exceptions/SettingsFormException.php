<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Exceptions;

use RuntimeException;

final class SettingsFormException extends RuntimeException
{
    /**
     * @param array<string, list<string>> $errors Field => messages.
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('The form of the settings is not valid.');
    }
}
