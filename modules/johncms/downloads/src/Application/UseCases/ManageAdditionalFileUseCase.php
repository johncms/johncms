<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\Modules\Downloads\Application\Exceptions\FileFormException;
use Johncms\Modules\Downloads\Application\Exceptions\FileNotFoundException;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Models\DownloadMoreFile;

/**
 * Renames or deletes an additional file. Either is reached only through the file it belongs to,
 * so an id of an attachment of another file finds nothing.
 */
final readonly class ManageAdditionalFileUseCase
{
    /**
     * @throws FileNotFoundException
     */
    public function find(DownloadFile $file, int $id): DownloadMoreFile
    {
        return DownloadMoreFile::query()->whereKey($id)->where('refid', $file->id)->first() ?? throw new FileNotFoundException();
    }

    /**
     * @throws FileNotFoundException
     * @throws FileFormException
     */
    public function rename(DownloadFile $file, int $id, string $title): void
    {
        $attachment = $this->find($file, $id);
        $title = mb_substr(trim($title), 0, 200);

        if ($title === '') {
            throw new FileFormException([__('The required fields are not filled')]);
        }

        $attachment->update(['rus_name' => $title]);
    }

    /**
     * @return string The title of the deleted file.
     * @throws FileNotFoundException
     */
    public function delete(DownloadFile $file, int $id): string
    {
        $attachment = $this->find($file, $id);

        if (is_file($file->dir . '/' . $attachment->name)) {
            unlink($file->dir . '/' . $attachment->name);
        }
        $attachment->delete();

        return (string) $attachment->rus_name;
    }
}
