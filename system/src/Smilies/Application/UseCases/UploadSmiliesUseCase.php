<?php

declare(strict_types=1);

namespace Johncms\Smilies\Application\UseCases;

use Johncms\Http\UploadedFileDTO;
use Johncms\Smilies\Application\DTO\SmileyUploadResultDTO;
use Johncms\Smilies\Domain\SmileyFilesInterface;
use Johncms\Smilies\Domain\SmileyPictureException;
use Johncms\Smilies\Domain\SmileyRepositoryInterface;
use Johncms\Smilies\Domain\SmileySet;
use Johncms\Smilies\SmileyCodeFormat;
use Johncms\Smilies\SmiliesMap;
use Johncms\Storage\StorageException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Adds the uploaded pictures to a set, each with a code made of the name of its file. A file that
 * cannot be taken does not stop the rest.
 */
final readonly class UploadSmiliesUseCase
{
    public function __construct(
        private SmileyRepositoryInterface $repository,
        private SmileyFilesInterface $files,
        private SmiliesMap $map,
        private LoggerInterface $logger,
    ) {
    }

    /** @param list<UploadedFileDTO> $uploads */
    public function execute(SmileySet $set, array $uploads): SmileyUploadResultDTO
    {
        $codes = [];
        $refused = [];

        foreach ($uploads as $upload) {
            $code = $upload->isValid() ? $this->add($set, $upload) : null;
            if ($code === null) {
                $refused[] = (string) $upload->clientName;
            } else {
                $codes[] = $code;
            }
        }

        return new SmileyUploadResultDTO($codes, $refused);
    }

    private function add(SmileySet $set, UploadedFileDTO $upload): ?string
    {
        try {
            $path = $this->files->add($upload->tmpPath);
        } catch (SmileyPictureException) {
            return null;
        } catch (StorageException $exception) {
            $this->logger->error('The picture of a smiley was not stored.', ['exception' => $exception]);

            return null;
        }

        try {
            $code = SmileyCodeFormat::firstFree(SmileyCodeFormat::fromFileName((string) $upload->clientName), $this->map->isTaken(...));
            $this->repository->addSmiley($set->id, $path, $code);
        } catch (Throwable $exception) {
            $this->files->delete([$path]);

            throw $exception;
        }
        $this->map->refresh();

        return $code;
    }
}
