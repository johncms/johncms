<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

/** Deletes one screenshot of a file. */
final readonly class DeleteScreenshotUseCase
{
    /**
     * @param string $name The name of the picture; only the name is taken, so the path cannot leave
     *                     the folder of the screenshots of the file.
     * @return bool Whether there was such a screenshot.
     */
    public function execute(int $fileId, string $name): bool
    {
        $path = \UPLOAD_PATH . 'downloads' . \DS . 'screen' . \DS . $fileId . \DS . basename($name);

        if (basename($name) === '' || ! is_file($path)) {
            return false;
        }

        unlink($path);

        return true;
    }
}
