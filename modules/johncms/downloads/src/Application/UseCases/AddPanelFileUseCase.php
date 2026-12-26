<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\FileInfo;
use Johncms\Modules\Downloads\Application\DTO\NewDownloadFileDTO;
use Johncms\Modules\Downloads\Application\DTO\PanelNewFileDTO;
use Johncms\Modules\Downloads\Application\Exceptions\FileFormException;
use Johncms\Modules\Downloads\Application\Exceptions\NewFileFormException;
use Johncms\Modules\Downloads\Application\Services\CategoryUploadRules;
use Johncms\Modules\Downloads\Application\Services\DownloadSlugService;
use Johncms\Modules\Downloads\Application\Services\MetaTagsValidator;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Repository\DownloadCategoryRepositoryInterface;
use Johncms\Validator\Rules\StringLength;
use Johncms\Validator\ValidatorInterface;

/**
 * A file added from the panel: into any section, of any type the downloads know, as large as PHP
 * takes, and published at once. The rules a section sets for the uploads of the members are not
 * asked. Left empty, the title is the name of the file without its extension.
 */
final readonly class AddPanelFileUseCase
{
    public function __construct(
        private DownloadCategoryRepositoryInterface $categories,
        private DownloadSlugService $slugs,
        private CreateDownloadFileUseCase $createFile,
        private ValidatorInterface $validator,
        private MetaTagsValidator $metaValidator,
    ) {
    }

    /**
     * @throws NewFileFormException
     */
    public function execute(PanelNewFileDTO $form, int $authorId): DownloadFile
    {
        $title = trim($form->title);
        if ($title === '' && $form->uploadName !== '') {
            $title = trim(pathinfo($form->uploadName, PATHINFO_FILENAME));
        }
        $linkText = trim($form->linkText);

        $result = $this->validator->validate(['title' => $title, 'link_text' => $linkText], [
            'title'     => [new StringLength(min: 1, max: 200)],
            'link_text' => [new StringLength(max: 200, allowEmpty: true)],
        ])->merge($this->metaValidator->validate($form->meta));

        $section = $this->categories->findById($form->sectionId);
        if ($section === null || ! is_dir($section->dir)) {
            $result = $result->withError('section', __('Choose the section of the file.'));
        }

        $name = new FileInfo($form->uploadName)->getCleanName();
        if ($form->uploadPath === '') {
            $result = $result->withError('file', $form->uploadRefusal !== '' ? $form->uploadRefusal : __('Choose the file to upload.'));
        } elseif (! in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), CategoryUploadRules::EXTENSIONS, true)) {
            $result = $result->withError('file', __('You can write only the following extensions') . ': ' . CategoryUploadRules::format(CategoryUploadRules::EXTENSIONS));
        }

        $slug = $form->slugLinked ? '' : $this->slugs->normalize($form->slug);
        if ($slug !== '' && $section !== null && $this->slugs->isFileSlugTaken($slug, $section->id)) {
            $result = $result->withError('slug', __('Another file of this section already has this address.'));
        }

        $result->throwIfInvalid(static fn (array $errors): NewFileFormException => new NewFileFormException($errors));
        if ($section === null) {
            throw new NewFileFormException(['section' => [__('Choose the section of the file.')]]);
        }

        try {
            return $this->createFile->execute(new NewDownloadFileDTO(
                categoryId: $section->id,
                directory: $section->dir,
                uploadPath: $form->uploadPath,
                fileName: $name,
                title: $title,
                linkText: $linkText,
                description: trim($form->description),
                authorId: $authorId,
                published: true,
                slug: $slug,
                meta: $form->meta,
            ));
        } catch (FileFormException $e) {
            throw new NewFileFormException(['file' => $e->errors]);
        }
    }
}
