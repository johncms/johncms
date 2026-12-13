<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\Modules\Downloads\Application\DTO\FileEditDTO;
use Johncms\Modules\Downloads\Application\Exceptions\FileFormException;
use Johncms\Modules\Downloads\Application\Services\AudioTagsService;
use Johncms\Modules\Downloads\Application\Services\DownloadSlugService;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;

/** Saves the title, the text of the link, the description and the ID3 tags of a file. */
final readonly class UpdateDownloadFileUseCase
{
    public function __construct(
        private DownloadSlugService $slugs,
        private AudioTagsService $audioTags,
    ) {
    }

    /**
     * @throws FileFormException
     */
    public function execute(DownloadFile $file, FileEditDTO $form): void
    {
        $title = mb_substr(trim($form->title), 0, 200);
        $linkText = mb_substr(trim($form->linkText), 0, 200);

        if ($title === '' || $linkText === '') {
            throw new FileFormException([__('The required fields are not filled')]);
        }

        $file->update([
            'rus_name' => $title,
            'slug'     => $this->slugs->generateUniqueFileSlug($title, (int) $file->refid, $file->id),
            'text'     => $linkText,
            'about'    => trim($form->description),
        ]);

        if ($form->audioTags !== null) {
            $this->audioTags->write($file->dir . '/' . $file->name, $form->audioTags);
        }
    }
}
