<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Domain\Repository;

interface LegacyMailImportRepositoryInterface
{
    /** @return array<string, int> */
    public function run(): array;
}
