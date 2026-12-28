<?php

declare(strict_types=1);

namespace Johncms\Smilies\Application;

use Johncms\Smilies\Application\UseCases\ImportSmiliesUseCase;
use Johncms\Updates\DeclarationSynchronizerInterface;

/** Fills the smilies on the first update that has their tables, a new site included. */
final readonly class SmiliesImportSynchronizer implements DeclarationSynchronizerInterface
{
    public function __construct(private ImportSmiliesUseCase $import)
    {
    }

    public function owner(): string
    {
        return 'system';
    }

    public function synchronize(): void
    {
        $this->import->execute();
    }

    public function validate(): void
    {
        // What was imported belongs to the administrator from then on.
    }
}
