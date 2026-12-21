<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\UseCases;

use Johncms\Modules\Library\Application\Services\LibrarySlugService;
use Johncms\Modules\Library\Domain\Models\LibraryCategory;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\Modules\Library\Domain\Repository\LibrarySectionRepositoryInterface;

/**
 * Deletes a section of the library: an empty one at once, one with contents after moving them
 * into another section or together with everything under it.
 */
final readonly class DeleteSectionUseCase
{
    public function __construct(
        private DeleteArticlesUseCase $deleteArticles,
        private LibrarySectionRepositoryInterface $sections,
        private LibrarySlugService $slugs,
    ) {
    }

    /** Moves what the section holds — its sections or its articles — into the target, then deletes it. */
    public function moveAndDelete(LibraryCategory $section, int $target): void
    {
        if ($section->getAttribute('dir')) {
            foreach ($this->sections->getChildrenIds((int) $section->getKey()) as $id) {
                $this->moveSection($id, $target);
            }
        } else {
            LibraryText::query()->where('cat_id', $section->getKey())->update(['cat_id' => $target]);
        }

        $section->delete();
    }

    /**
     * Deletes the section, the sections under it and their articles with the comments, tags,
     * votes and covers of each.
     *
     * @param list<int> $descendants The sections under it at every depth.
     */
    public function deleteWithContents(LibraryCategory $section, array $descendants): void
    {
        $sections = [(int) $section->getKey(), ...$descendants];
        $articles = array_map('intval', LibraryText::query()->whereIn('cat_id', $sections)->pluck('id')->all());
        $this->deleteArticles->execute(array_values($articles));
        LibraryCategory::query()->whereIn('id', $sections)->delete();
    }

    /** Puts the section after those of the target; an address already taken there gets a number. */
    private function moveSection(int $id, int $target): void
    {
        $section = $this->sections->findById($id);
        if ($section === null) {
            return;
        }

        $fields = ['parent' => $target, 'pos' => $this->sections->nextPosition($target)];
        $slug = (string) $section->getAttribute('slug');
        if ($slug !== '' && $this->sections->hasSlug($target, $slug, $id)) {
            $fields['slug'] = $this->slugs->generateCategorySlug($slug, $target, $id);
        }

        $this->sections->update($section, $fields);
    }
}
