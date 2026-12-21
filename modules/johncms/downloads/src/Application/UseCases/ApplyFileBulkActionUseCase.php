<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\Modules\Downloads\Application\DTO\FileBulkResultDTO;
use Johncms\Modules\Downloads\Application\Exceptions\FileNotFoundException;
use Johncms\Modules\Downloads\Domain\Enums\DownloadFileBulkAction;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;

/**
 * Publishes, hides, moves or deletes the files chosen in the list of the panel, one by one, with what does
 * the same to one file. A file the action cannot touch is skipped, not a reason to stop: the rest
 * are done all the same. The counters of the sections are counted again once at the end.
 */
final readonly class ApplyFileBulkActionUseCase
{
    public function __construct(
        private DownloadFileRepositoryInterface $files,
        private MoveFileUseCase $moveFile,
        private DeleteFileUseCase $deleteFile,
        private RecountCategoriesUseCase $recount,
    ) {
    }

    /**
     * @param list<int>             $ids
     * @param DownloadCategory|null $target Where the files are moved; only for a move.
     */
    public function execute(DownloadFileBulkAction $action, array $ids, ?DownloadCategory $target = null): FileBulkResultDTO
    {
        $done = 0;

        foreach ($ids as $id) {
            if ($this->applyTo($action, $id, $target)) {
                $done++;
            }
        }

        // A deletion corrects the counters itself, file by file.
        if ($done > 0 && $action !== DownloadFileBulkAction::DELETE) {
            $this->recount->execute();
        }

        return new FileBulkResultDTO(done: $done, skipped: count($ids) - $done);
    }

    private function applyTo(DownloadFileBulkAction $action, int $id, ?DownloadCategory $target): bool
    {
        return match ($action) {
            DownloadFileBulkAction::PUBLISH   => $this->files->publishFile($id),
            DownloadFileBulkAction::UNPUBLISH => $this->files->hideFile($id),
            DownloadFileBulkAction::MOVE      => $target !== null && $this->move($id, $target),
            DownloadFileBulkAction::DELETE    => $this->delete($id),
        };
    }

    private function move(int $id, DownloadCategory $target): bool
    {
        $file = $this->files->findFile($id);
        if ($file === null || (int) $file->refid === $target->id || ! is_file($file->dir . '/' . $file->name)) {
            return false;
        }

        $this->moveFile->execute($file, $target);

        return true;
    }

    private function delete(int $id): bool
    {
        try {
            $this->deleteFile->execute($id);
        } catch (FileNotFoundException) {
            return false;
        }

        return true;
    }
}
