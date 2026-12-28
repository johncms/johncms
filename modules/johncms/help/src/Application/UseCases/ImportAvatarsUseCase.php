<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\UseCases;

use Johncms\Database\TransactionManagerInterface;
use Johncms\Image\ImageProcessingException;
use Johncms\Modules\Help\Application\Avatars\AvatarImportSources;
use Johncms\Modules\Help\Application\DTO\AvatarImportSourceDTO;
use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;
use Johncms\Modules\Help\Domain\Storage\AvatarFilesInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Fills the catalogue of avatars, each source once: a set the administrator has changed or deleted
 * since is left alone by every later update of the site.
 */
final readonly class ImportAvatarsUseCase
{
    public function __construct(
        private AvatarImportSources $sources,
        private AvatarCatalogRepositoryInterface $catalog,
        private AvatarFilesInterface $files,
        private TransactionManagerInterface $transactions,
        private LoggerInterface $logger,
    ) {
    }

    public function execute(): void
    {
        foreach ($this->sources->all() as $source) {
            if (! $this->catalog->isImported($source->key)) {
                $this->import($source);
            }
        }
    }

    private function import(AvatarImportSourceDTO $source): void
    {
        $paths = [];

        try {
            foreach ($source->files as $file) {
                try {
                    $paths[] = $this->files->add($file);
                } catch (ImageProcessingException $exception) {
                    // One broken picture must not stop the update of the site.
                    $this->logger->warning('An avatar was not imported.', ['file' => $file, 'exception' => $exception]);
                }
            }

            // Nothing to take yet, or a server that cannot read the format: the next update tries again.
            if ($paths === []) {
                return;
            }

            $this->transactions->run(function () use ($source, $paths): void {
                $set = $this->catalog->createSet($source->names, true);
                foreach ($paths as $path) {
                    $this->catalog->addAvatar($set->id, $path);
                }
                $this->catalog->markImported($source->key);
            });
        } catch (Throwable $exception) {
            $this->files->delete($paths);

            throw $exception;
        }
    }
}
