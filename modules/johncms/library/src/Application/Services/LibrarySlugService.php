<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Services;

use Illuminate\Support\Str;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\Modules\Library\Domain\Repository\LibrarySectionRepositoryInterface;

final readonly class LibrarySlugService
{
    /** As long as an address may be; the column has room for the number of a repeated one. */
    public const int MAX_LENGTH = 200;

    /** The addresses of the public pages of the library: a top section named so would be hidden by them. */
    private const array RESERVED_CATEGORY_SLUGS = [
        'article',
        'latest-comments',
        'new',
        'search',
        'tags',
        'top',
    ];

    public function __construct(
        private LibrarySectionRepositoryInterface $sections,
    ) {
    }

    /** The text as a part of an address: latin letters, digits and hyphens; may turn out empty. */
    public function normalize(string $slug): string
    {
        return rtrim(mb_substr(Str::slug($slug), 0, self::MAX_LENGTH), '-');
    }

    public function isReservedCategorySlug(string $slug, int $parentId): bool
    {
        return $parentId === 0 && in_array($slug, self::RESERVED_CATEGORY_SLUGS, true);
    }

    public function generateCategorySlug(string $name, int $parentId, ?int $excludeId = null): string
    {
        $baseSlug = $this->normalize($name);
        if ($baseSlug === '') {
            $baseSlug = 'section';
        }
        if ($this->isReservedCategorySlug($baseSlug, $parentId)) {
            $baseSlug .= '-section';
        }

        $slug = $baseSlug;
        $suffix = 2;
        while ($this->sections->hasSlug($parentId, $slug, $excludeId)) {
            $slug = $baseSlug . '-' . $suffix;
            ++$suffix;
        }

        return $slug;
    }

    public function generateArticleSlug(string $name, int $catId, ?int $excludeId = null): string
    {
        $baseSlug = $this->normalize($name);
        if ($baseSlug === '') {
            $baseSlug = 'article';
        }

        $slug = $baseSlug;
        $suffix = 2;
        while ($this->articleSlugExists($catId, $slug, $excludeId)) {
            $slug = $baseSlug . '-' . $suffix;
            ++$suffix;
        }

        return $slug;
    }

    private function articleSlugExists(int $catId, string $slug, ?int $excludeId): bool
    {
        return LibraryText::query()
            ->where('cat_id', $catId)
            ->where('slug', $slug)
            ->when($excludeId !== null, fn ($q) => $q->where('id', '!=', $excludeId))
            ->exists();
    }
}
