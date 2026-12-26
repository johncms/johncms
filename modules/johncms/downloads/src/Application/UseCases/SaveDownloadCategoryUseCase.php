<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\Modules\Downloads\Application\DTO\CategoryFormDTO;
use Johncms\Modules\Downloads\Application\Exceptions\CategoryFormException;
use Johncms\Modules\Downloads\Application\Services\CategoryUploadRules;
use Johncms\Modules\Downloads\Application\Services\DownloadSlugService;
use Johncms\Modules\Downloads\Application\Services\MetaTagsValidator;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Repository\DownloadCategoryRepositoryInterface;
use Johncms\Validator\Rules\Pattern;
use Johncms\Validator\Rules\StringLength;
use Johncms\Validator\ValidationResult;
use Johncms\Validator\ValidatorInterface;

/**
 * Creates and edits a category of the downloads. A category is a directory on disk: a new one is
 * made in the folder of its parent, and neither its folder nor its parent changes afterwards,
 * because the paths of its files are stored with them.
 *
 * Who may upload into it and what is set only by whoever may decide it; for anybody else the
 * rules of the category stay as they are.
 *
 * The address is made from the title while it is linked to it or left empty. A typed one is kept
 * as it is: when it is taken, the form says so instead of adding a number to it.
 */
final readonly class SaveDownloadCategoryUseCase
{
    /** The folder of the top level, relative to the root of the site. */
    public const string ROOT_DIRECTORY = 'upload/downloads/files';

    public function __construct(
        private DownloadCategoryRepositoryInterface $categories,
        private DownloadSlugService $slugs,
        private ValidatorInterface $validator,
        private MetaTagsValidator $metaValidator,
    ) {
    }

    /**
     * @throws CategoryFormException
     */
    public function create(CategoryFormDTO $form, bool $maySetRules): DownloadCategory
    {
        $parent = $form->parentId > 0 ? $this->categories->findById($form->parentId) : null;
        $baseDirectory = $parent !== null ? $parent->dir : self::ROOT_DIRECTORY;
        $folder = trim($form->folder);

        $result = $this->validator->validate(['folder' => $folder], [
            'folder' => [
                new StringLength(min: 1, max: 100),
                new Pattern(pattern: '/^[0-9a-zA-Z_-]+$/', message: __('Only latin letters, digits, hyphens and underscores')),
            ],
        ]);

        if ($form->parentId > 0 && ($parent === null || ! is_dir($parent->dir))) {
            $result = $result->withError('parent', __('The directory does not exist'));
        }

        $slug = $this->typedSlug($form);
        $result = $this->checkSlug($slug, $form->parentId, null, $result);

        $fields = $this->validated($form, $maySetRules, null, $result);
        $directory = $baseDirectory . \DS . $folder;

        if (is_dir($directory) || ! @mkdir($directory, 0777)) {
            throw new CategoryFormException(['folder' => [__('A folder with this name already exists or cannot be created')]]);
        }
        chmod($directory, 0777);

        return $this->categories->create($fields + [
            'refid' => $form->parentId,
            'dir'   => $directory,
            'name'  => $folder,
            'sort'  => time(),
            'slug'  => $slug !== '' ? $slug : $this->slugs->generateUniqueCategorySlug($fields['rus_name'], $form->parentId),
            'field' => $fields['field'] ?? 0,
            'text'  => $fields['text'] ?? '',
        ]);
    }

    /**
     * @throws CategoryFormException
     */
    public function update(DownloadCategory $category, CategoryFormDTO $form, bool $maySetRules): void
    {
        $slug = $this->typedSlug($form);
        $result = $this->checkSlug($slug, (int) $category->refid, $category, new ValidationResult());

        $fields = $this->validated($form, $maySetRules, $category, $result);
        $fields['slug'] = $slug !== '' ? $slug : $this->slugs->generateUniqueCategorySlug($fields['rus_name'], (int) $category->refid, $category->id);

        $this->categories->update($category, $fields);
    }

    /** The address as it was typed; empty when it is to be made from the title. */
    private function typedSlug(CategoryFormDTO $form): string
    {
        return $form->slugLinked ? '' : $this->slugs->normalize($form->slug);
    }

    private function checkSlug(string $slug, int $parentId, ?DownloadCategory $category, ValidationResult $result): ValidationResult
    {
        if ($slug === '' || ($category !== null && $slug === $category->slug)) {
            return $result;
        }

        if ($this->slugs->isReservedCategorySlug($slug)) {
            return $result->withError('slug', __('This address belongs to a page of the downloads: choose another one.'));
        }

        if ($this->slugs->isCategorySlugTaken($slug, $parentId, $category?->id)) {
            return $result->withError('slug', __('Another section in the same place already has this address.'));
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     * @throws CategoryFormException
     */
    private function validated(CategoryFormDTO $form, bool $maySetRules, ?DownloadCategory $category, ValidationResult $result): array
    {
        $title = trim($form->title);
        // A new category may go without a title: it is shown under the name of its folder.
        if ($title === '' && $category === null) {
            $title = trim($form->folder);
        }

        $description = trim($form->description);

        $result = $result->merge($this->validator->validate(['title' => $title, 'description' => $description], [
            'title'       => [new StringLength(min: 1, max: 200)],
            'description' => [new StringLength(max: 500, allowEmpty: true)],
        ]))->merge($this->metaValidator->validate($form->meta));

        $fields = [
            'rus_name'         => $title,
            'desc'             => $description,
            'meta_title'       => $form->meta->title !== '' ? $form->meta->title : null,
            'meta_description' => $form->meta->description !== '' ? $form->meta->description : null,
        ];

        if ($maySetRules) {
            $extensions = $form->uploadsAllowed ? CategoryUploadRules::parse($form->extensions) : [];
            $unknown = CategoryUploadRules::unknown($extensions);

            if ($unknown !== []) {
                $result = $result->withError('extensions', __('You can write only the following extensions') . ': ' . CategoryUploadRules::format(CategoryUploadRules::EXTENSIONS));
            } elseif ($form->uploadsAllowed && $extensions === []) {
                $result = $result->withError('extensions', __('List the extensions the members may upload'));
            }

            $fields['field'] = $form->uploadsAllowed ? 1 : 0;
            $fields['text'] = CategoryUploadRules::format($extensions);
        }

        $result->throwIfInvalid(static fn (array $errors): CategoryFormException => new CategoryFormException($errors));

        return $fields;
    }
}
