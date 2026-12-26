<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\Modules\Downloads\Application\DTO\NewDownloadFileDTO;
use Johncms\Modules\Downloads\Application\Exceptions\FileFormException;
use Johncms\Modules\Downloads\Application\Services\DownloadSlugService;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;

/**
 * Adds a file to a section, from the upload form of the site and from the panel alike: the upload
 * goes into the folder of the section, a name already taken there gets the time in front of it,
 * and a published file counts in its section and every section above it.
 */
final readonly class CreateDownloadFileUseCase
{
    public function __construct(
        private DownloadSlugService $slugs,
        private RecountCategoriesUseCase $counters,
    ) {
    }

    /**
     * @throws FileFormException
     */
    public function execute(NewDownloadFileDTO $new): DownloadFile
    {
        $name = $new->fileName;
        if (file_exists($new->directory . '/' . $name)) {
            $name = time() . $name;
        }
        $target = $new->directory . '/' . $name;

        if (! @rename($new->uploadPath, $target)) {
            throw new FileFormException([__('The file could not be saved. Try again.')]);
        }
        // An upload waits readable by its owner alone; a file of the downloads is read by the server.
        @chmod($target, 0666 & ~umask());

        $file = DownloadFile::query()->create([
            'refid'            => $new->categoryId,
            'dir'              => $new->directory,
            'time'             => time(),
            'name'             => $name,
            'slug'             => $new->slug !== '' ? $new->slug : $this->slugs->generateUniqueFileSlug($new->title, $new->categoryId),
            'text'             => $new->linkText,
            'rus_name'         => $new->title,
            'type'             => $new->published ? 2 : 3,
            'user_id'          => $new->authorId,
            'about'            => $new->description,
            'desc'             => '',
            'meta_title'       => $new->meta->title !== '' ? $new->meta->title : null,
            'meta_description' => $new->meta->description !== '' ? $new->meta->description : null,
        ]);

        if ($new->published) {
            $this->counters->incrementCategoryAndParents($new->categoryId);
        }

        return $file;
    }
}
