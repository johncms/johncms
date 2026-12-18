<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\FileInfo;
use Johncms\Modules\Downloads\Application\DTO\AdditionalFileDTO;
use Johncms\Modules\Downloads\Application\Exceptions\FileFormException;
use Johncms\Modules\Downloads\Application\Services\CategoryUploadRules;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Models\DownloadMoreFile;

/**
 * Adds an additional file to a file: another format, a part, a version. It is kept next to the
 * file, its name prefixed with the id of the file so that the two never collide. Its link reads as
 * it was given, or as the name of the file.
 */
final readonly class AttachAdditionalFileUseCase
{
    /**
     * @throws FileFormException
     */
    public function execute(DownloadFile $file, AdditionalFileDTO $form): void
    {
        $upload = $form->uploadPath;
        if ($upload === null) {
            throw new FileFormException([__('File not attached')]);
        }

        $name = new FileInfo($form->uploadName)->getCleanName();
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $title = mb_substr(trim($form->title), 0, 200);
        if ($title === '') {
            $title = $form->uploadName;
        }

        $errors = [];
        if (! in_array($extension, CategoryUploadRules::EXTENSIONS, true)) {
            $errors[] = __('You can write only the following extensions') . ': ' . CategoryUploadRules::format(CategoryUploadRules::EXTENSIONS);
        }
        $limit = (int) config('johncms.flsz');
        if ($form->uploadSize > 1024 * $limit) {
            $errors[] = __('The weight of the file exceeds') . ' ' . $limit . 'kb.';
        }
        if ($errors !== []) {
            throw new FileFormException($errors);
        }

        $stored = 'file' . $file->id . '_' . $name;
        if (file_exists($file->dir . '/' . $stored)) {
            $stored = 'file' . $file->id . '_' . time() . $name;
        }

        if (! @rename($upload, $file->dir . '/' . $stored)) {
            throw new FileFormException([__('File not attached')]);
        }

        DownloadMoreFile::query()->create([
            'refid'    => $file->id,
            'time'     => time(),
            'name'     => $stored,
            'rus_name' => $title,
            'size'     => (int) filesize($file->dir . '/' . $stored),
        ]);
    }
}
