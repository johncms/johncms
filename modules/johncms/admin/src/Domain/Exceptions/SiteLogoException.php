<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Domain\Exceptions;

use Johncms\Modules\Admin\Domain\Enums\SiteLogoProblem;
use RuntimeException;
use Throwable;

final class SiteLogoException extends RuntimeException
{
    public function __construct(
        public readonly SiteLogoProblem $problem,
        ?Throwable $previous = null,
    ) {
        parent::__construct($problem->name, 0, $previous);
    }
}
