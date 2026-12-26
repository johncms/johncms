<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\UseCases;

use Johncms\Modules\Library\Application\DTO\SectionFormDTO;
use Johncms\Modules\Library\Application\Exceptions\SectionFormException;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\Services\LibrarySlugService;
use Johncms\Modules\Library\Domain\Models\LibraryCategory;
use Johncms\Modules\Library\Domain\Repository\LibrarySectionRepositoryInterface;
use Johncms\Seo\MetaTagsValidator;
use Johncms\Validator\Rules\NotEmpty;
use Johncms\Validator\Rules\StringLength;
use Johncms\Validator\ValidationResult;
use Johncms\Validator\ValidatorInterface;

/**
 * Creates a section of the library or saves its changes. A saved section keeps its address when it
 * is renamed; what it holds is chosen while it is empty.
 */
final readonly class SaveSectionUseCase
{
    public const int MAX_TITLE = 100;

    public const int MAX_DESCRIPTION = 5000;

    public function __construct(
        private LibrarySectionRepositoryInterface $sections,
        private LibrarySectionTreeReader $tree,
        private LibrarySlugService $slugs,
        private ValidatorInterface $validator,
        private MetaTagsValidator $metaValidator,
    ) {
    }

    /** @throws SectionFormException */
    public function create(SectionFormDTO $form): LibraryCategory
    {
        $slug = $this->typedSlug($form);
        $this->validate($form, $slug, null);
        $title = trim($form->title);

        return $this->sections->create([
            'parent'      => $form->parentId,
            'name'        => $title,
            'slug'        => $slug !== '' ? $slug : $this->slugs->generateCategorySlug($title, $form->parentId),
            'description' => trim($form->description),
            'dir'         => $form->holdsSections ? 1 : 0,
            'user_add'    => ! $form->holdsSections && $form->openToMembers ? 1 : 0,
            'pos'         => $this->sections->nextPosition($form->parentId),
            ...$form->meta->toColumns(),
        ]);
    }

    /** @throws SectionFormException */
    public function update(LibraryCategory $section, SectionFormDTO $form): void
    {
        $id = (int) $section->getKey();
        $slug = $this->typedSlug($form);
        $this->validate($form, $slug, $section);
        $title = trim($form->title);

        $holdsSections = $this->tree->read()->isEmpty($id) ? $form->holdsSections : (bool) $section->getAttribute('dir');
        $fields = [
            'parent'      => $form->parentId,
            'name'        => $title,
            'slug'        => $slug !== '' ? $slug : $this->slugs->generateCategorySlug($title, $form->parentId, $id),
            'description' => trim($form->description),
            'dir'         => $holdsSections ? 1 : 0,
            'user_add'    => ! $holdsSections && $form->openToMembers ? 1 : 0,
            ...$form->meta->toColumns(),
        ];
        if ($form->parentId !== (int) $section->getAttribute('parent')) {
            $fields['pos'] = $this->sections->nextPosition($form->parentId);
        }

        $this->sections->update($section, $fields);
    }

    /** The address as it was typed; empty when it is to be made from the title. */
    private function typedSlug(SectionFormDTO $form): string
    {
        return $form->slugLinked ? '' : $this->slugs->normalize($form->slug);
    }

    /** @throws SectionFormException */
    private function validate(SectionFormDTO $form, string $slug, ?LibraryCategory $section): void
    {
        $result = $this->validator->validate(
            ['title' => trim($form->title), 'description' => trim($form->description)],
            [
                'title'       => [new NotEmpty(__('You have not entered the name')), new StringLength(max: self::MAX_TITLE)],
                'description' => [new StringLength(max: self::MAX_DESCRIPTION, allowEmpty: true)],
            ]
        )->merge($this->metaValidator->validate($form->meta));

        $id = $section !== null ? (int) $section->getKey() : null;
        if (! $this->tree->read()->mayHold($form->parentId, $id)) {
            $result = $result->withError('parent', __('Choose a section of sections'));
        }

        $this->checkSlug($form, $slug, $section, $result)
            ->throwIfInvalid(static fn (array $errors): SectionFormException => new SectionFormException($errors));
    }

    private function checkSlug(SectionFormDTO $form, string $slug, ?LibraryCategory $section, ValidationResult $result): ValidationResult
    {
        // Left as it was, in the place where it was: nothing to check.
        $unchanged = $section !== null
            && $slug === $section->getAttribute('slug')
            && $form->parentId === (int) $section->getAttribute('parent');
        if ($slug === '' || $unchanged) {
            return $result;
        }

        if ($this->slugs->isReservedCategorySlug($slug, $form->parentId)) {
            return $result->withError('slug', __('This address belongs to a page of the library: choose another one.'));
        }

        if ($this->sections->hasSlug($form->parentId, $slug, $section !== null ? (int) $section->getKey() : null)) {
            return $result->withError('slug', __('Another section in the same place already has this address.'));
        }

        return $result;
    }
}
