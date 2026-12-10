<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Services;

use Johncms\Modules\Downloads\Domain\Repository\DownloadCategoryRepositoryInterface;

final class DownloadLegacyRedirectResolver
{
    public function __construct(
        private DownloadCategoryRepositoryInterface $categoryRepository,
        private DownloadCategoryPathService $categoryPathService,
        private CatalogPresenter $catalog,
    ) {
    }

    public function resolve(array $query): ?string
    {
        $id = isset($query['id']) ? abs((int) $query['id']) : 0;
        if ($id <= 0) {
            return null;
        }

        $category = $this->categoryRepository->findById($id);
        if ($category === null) {
            return '/downloads/';
        }

        $url = $this->categoryPathService->getCategoryUrl($category);
        $redirectQuery = $this->catalog->sortQuery($this->catalog->sort(
            is_string($query['sort'] ?? null) ? $query['sort'] : '',
            is_string($query['order'] ?? null) ? $query['order'] : '',
        ));

        $page = isset($query['page']) ? abs((int) $query['page']) : 0;
        if ($page > 1) {
            $redirectQuery['page'] = $page;
        }

        return $url . ($redirectQuery !== [] ? '?' . http_build_query($redirectQuery) : '');
    }
}
