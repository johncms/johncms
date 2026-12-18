<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Services;

use Illuminate\Support\Str;
use Johncms\Modules\Downloads\Domain\Repository\DownloadCategoryRepositoryInterface;
use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;

final readonly class DownloadSlugService
{
    /** Room is left in the column for the suffix of a taken address. */
    public const int MAX_LENGTH = 200;

    // The addresses of the public pages of the downloads: a section named so would be hidden by them.
    private const RESERVED_CATEGORY_SLUGS = [
        'new',
        'top',
        'search',
        'favorites',
        'user-files',
        'load',
        'comments',
        'upload',
        'preview',
        'top-users',
        'comments-review',
    ];

    public function __construct(
        private DownloadCategoryRepositoryInterface $categoryRepository,
        private DownloadFileRepositoryInterface $fileRepository,
    ) {
    }

    /** What a typed address becomes in the address: latin letters, digits and hyphens. */
    public function normalize(string $slug): string
    {
        return rtrim(mb_substr(Str::slug($slug), 0, self::MAX_LENGTH), '-');
    }

    /** A section under this address would be hidden by a page of the downloads. */
    public function isReservedCategorySlug(string $slug): bool
    {
        return in_array($slug, self::RESERVED_CATEGORY_SLUGS, true);
    }

    public function isCategorySlugTaken(string $slug, int $parentId, ?int $excludeId = null): bool
    {
        $category = $this->categoryRepository->findByParentAndSlug($parentId, $slug);

        return $category !== null && $category->id !== $excludeId;
    }

    public function isFileSlugTaken(string $slug, int $categoryId, ?int $excludeId = null): bool
    {
        return $this->fileRepository->existsByCategoryAndSlug($categoryId, $slug, $excludeId);
    }

    public function generateUniqueCategorySlug(string $name, int $parentId, ?int $excludeId = null): string
    {
        $baseSlug = $this->normalize($name);
        if ($baseSlug === '') {
            $baseSlug = 'section';
        }

        if (in_array($baseSlug, self::RESERVED_CATEGORY_SLUGS, true)) {
            $baseSlug .= '-section';
        }

        $slug = $baseSlug;
        $suffix = 2;
        while (
            $this->categoryRepository->findByParentAndSlug($parentId, $slug) !== null
            && ($excludeId === null || $this->categoryRepository->findByParentAndSlug($parentId, $slug)?->id !== $excludeId)
        ) {
            $slug = $baseSlug . '-' . $suffix;
            ++$suffix;
        }

        return $slug;
    }

    public function generateUniqueFileSlug(string $name, int $categoryId, ?int $excludeId = null): string
    {
        $baseSlug = $this->normalize($name);
        if ($baseSlug === '') {
            $baseSlug = 'file';
        }

        $slug = $baseSlug;
        $suffix = 2;
        while ($this->fileRepository->existsByCategoryAndSlug($categoryId, $slug, $excludeId)) {
            $slug = $baseSlug . '-' . $suffix;
            ++$suffix;
        }

        return $slug;
    }
}
