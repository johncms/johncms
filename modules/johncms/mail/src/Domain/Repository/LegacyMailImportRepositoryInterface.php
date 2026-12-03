<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Domain\Repository;

interface LegacyMailImportRepositoryInterface
{
    /**
     * Imports the letters of 9.x not imported yet, then deletes the attachment directory of 9.x.
     *
     * @return array<string, int> What happened to the letters since the first run, and how many
     *                            legacy files were deleted.
     */
    public function run(): array;
}
