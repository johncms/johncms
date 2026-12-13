<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\FileInfo;
use Johncms\Modules\Downloads\Application\DTO\AdditionalFileDTO;
use Johncms\Modules\Downloads\Application\Exceptions\FileFormException;
use Johncms\Modules\Downloads\Application\Services\CategoryUploadRules;
use Johncms\Modules\Downloads\Application\Services\RemoteFileAddress;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Models\DownloadMoreFile;

/**
 * Adds an additional file to a file: another format, a part, a version. It is kept next to the
 * file, its name prefixed with the id of the file so that the two never collide.
 */
final readonly class AttachAdditionalFileUseCase
{
    public function __construct(
        private RemoteFileAddress $remoteAddress,
    ) {
    }

    /**
     * @throws FileFormException
     */
    public function execute(DownloadFile $file, AdditionalFileDTO $form): void
    {
        $url = trim($form->url);
        $upload = $form->uploadPath;

        if ($url === '' && $upload === null) {
            throw new FileFormException([__('File not attached')]);
        }
        if ($url !== '' && ! $this->remoteAddress->isAllowed($url)) {
            throw new FileFormException([__('Invalid Link')]);
        }

        $original = $url !== '' ? basename((string) parse_url($url, PHP_URL_PATH)) : $form->uploadName;
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $name = trim($form->filename) !== '' ? trim($form->filename) . '.' . $extension : $original;
        $name = new FileInfo($name)->getCleanName();
        $title = mb_substr(trim($form->title), 0, 200);

        $errors = [];
        if ($title === '') {
            $errors[] = __('The required fields are not filled');
        }
        if (! in_array($extension, CategoryUploadRules::EXTENSIONS, true)) {
            $errors[] = __('You can write only the following extensions') . ': ' . CategoryUploadRules::format(CategoryUploadRules::EXTENSIONS);
        }
        $limit = (int) config('johncms.flsz');
        if ($upload !== null && $form->uploadSize > 1024 * $limit) {
            $errors[] = __('The weight of the file exceeds') . ' ' . $limit . 'kb.';
        }
        if ($errors !== []) {
            throw new FileFormException($errors);
        }

        $stored = 'file' . $file->id . '_' . $name;
        if (file_exists($file->dir . '/' . $stored)) {
            $stored = 'file' . $file->id . '_' . time() . $name;
        }

        if (! $this->store($upload, $url, $file->dir, $stored)) {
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

    private function store(?string $upload, string $url, string $directory, string $name): bool
    {
        if ($url !== '') {
            return @copy($url, $directory . '/' . $name);
        }

        return $upload !== null && @rename($upload, $directory . '/' . $name);
    }
}
