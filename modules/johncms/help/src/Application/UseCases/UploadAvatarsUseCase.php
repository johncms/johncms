<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\UseCases;

use Johncms\Http\UploadedFileDTO;
use Johncms\Image\ImageProcessingException;
use Johncms\Modules\Help\Application\DTO\AvatarUploadResultDTO;
use Johncms\Modules\Help\Domain\Models\AvatarSet;
use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;
use Johncms\Modules\Help\Domain\Storage\AvatarFilesInterface;
use Johncms\Storage\StorageException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Adds the uploaded pictures to a set. A file that cannot be taken does not stop the rest.
 */
final readonly class UploadAvatarsUseCase
{
    public function __construct(
        private AvatarCatalogRepositoryInterface $catalog,
        private AvatarFilesInterface $files,
        private LoggerInterface $logger,
    ) {
    }

    /** @param list<UploadedFileDTO> $uploads */
    public function execute(AvatarSet $set, array $uploads): AvatarUploadResultDTO
    {
        $added = 0;
        $refused = [];

        foreach ($uploads as $upload) {
            if ($upload->isValid() && $this->add($set, $upload)) {
                $added++;
            } else {
                $refused[] = (string) $upload->clientName;
            }
        }

        return new AvatarUploadResultDTO($added, $refused);
    }

    private function add(AvatarSet $set, UploadedFileDTO $upload): bool
    {
        try {
            $path = $this->files->add($upload->tmpPath);
        } catch (ImageProcessingException) {
            return false;
        } catch (StorageException $exception) {
            $this->logger->error('An avatar of the catalogue was not stored.', ['exception' => $exception]);

            return false;
        }

        try {
            $this->catalog->addAvatar($set->id, $path);
        } catch (Throwable $exception) {
            $this->files->delete([$path]);

            throw $exception;
        }

        return true;
    }
}
