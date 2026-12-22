<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Services;

use Johncms\Modules\Downloads\Application\FilePresenter;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Services\ScreenService;

/**
 * What a file is recognised by in a list: the file itself when it is a picture, else its first
 * screenshot, else the icon of its type.
 */
final readonly class FileCover
{
    /** The address of the preview; empty when the file has no picture to show. */
    public function image(DownloadFile $file): string
    {
        if ($this->icon($file) === 'file-image') {
            // The time of the file in the address: a new version is not hidden by the cache of the browser.
            return '/downloads/preview/' . $file->id . '?v=' . (int) @filemtime($file->dir . '/' . $file->name);
        }

        return ScreenService::getScreens($file->id)[0]['preview'] ?? '';
    }

    public function icon(DownloadFile $file): string
    {
        return FilePresenter::typeIcon((string) $file->name);
    }
}
