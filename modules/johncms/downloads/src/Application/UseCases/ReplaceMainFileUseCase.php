<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\FileInfo;
use Johncms\Modules\Downloads\Application\Exceptions\FileFormException;
use Johncms\Modules\Downloads\Application\Services\CategoryUploadRules;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;

/**
 * Puts a new version of a file in the place of the old one: the record stays, and with it the
 * downloads, the rating, the comments, the screenshots and the additional files. The new file is
 * kept in the folder of the old one under its own name, and the old one is deleted from the disk.
 * The panel sets no limit of its own on the size: PHP has refused a larger upload already.
 */
final readonly class ReplaceMainFileUseCase
{
    /**
     * @param string $uploadPath Where the uploaded file waits.
     * @param string $uploadName Its name on the computer it came from.
     * @throws FileFormException
     */
    public function execute(DownloadFile $file, string $uploadPath, string $uploadName): void
    {
        $name = new FileInfo($uploadName)->getCleanName();
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if (! in_array($extension, CategoryUploadRules::EXTENSIONS, true)) {
            throw new FileFormException([__('You can write only the following extensions') . ': ' . CategoryUploadRules::format(CategoryUploadRules::EXTENSIONS)]);
        }

        $old = $file->dir . '/' . $file->name;
        // A file of the same name is the old version and is overwritten; another one is not touched.
        if ($name !== $file->name && file_exists($file->dir . '/' . $name)) {
            $name = time() . $name;
        }
        $target = $file->dir . '/' . $name;

        if (! @rename($uploadPath, $target)) {
            throw new FileFormException([__('The file could not be replaced.')]);
        }
        // An upload waits readable by its owner alone; a file of the downloads is read by the server.
        @chmod($target, 0666 & ~umask());
        if ($target !== $old && is_file($old)) {
            unlink($old);
        }

        $file->update(['name' => $name]);
    }
}
