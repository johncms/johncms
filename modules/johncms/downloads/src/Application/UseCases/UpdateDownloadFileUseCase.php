<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\Modules\Downloads\Application\DTO\FileEditDTO;
use Johncms\Modules\Downloads\Application\Exceptions\FileFormException;
use Johncms\Modules\Downloads\Application\Services\DownloadSlugService;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;

/**
 * Saves the title, the address, the text of the link and the description of a file. The address
 * follows the title only while it is linked to it or left empty, so renaming a file keeps its
 * address; a typed one that another file of the section has is refused.
 */
final readonly class UpdateDownloadFileUseCase
{
    public function __construct(
        private DownloadSlugService $slugs,
    ) {
    }

    /**
     * @throws FileFormException
     */
    public function execute(DownloadFile $file, FileEditDTO $form): void
    {
        $title = mb_substr(trim($form->title), 0, 200);
        $linkText = mb_substr(trim($form->linkText), 0, 200);

        if ($title === '') {
            throw new FileFormException([__('The required fields are not filled')]);
        }

        $slug = $form->slugLinked ? '' : $this->slugs->normalize($form->slug);
        if ($slug !== '' && $slug !== $file->slug && $this->slugs->isFileSlugTaken($slug, (int) $file->refid, $file->id)) {
            throw new FileFormException([__('Another file of this section already has this address.')]);
        }

        $file->update([
            'rus_name' => $title,
            'slug'     => $slug !== '' ? $slug : $this->slugs->generateUniqueFileSlug($title, (int) $file->refid, $file->id),
            'text'     => $linkText,
            'about'    => trim($form->description),
        ]);
    }
}
