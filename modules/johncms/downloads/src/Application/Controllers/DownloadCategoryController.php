<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Modules\Downloads\Application\Access\DownloadsAccess;
use Johncms\Modules\Downloads\Application\Access\DownloadsPanelAccess;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Johncms\Content\DescriptionExcerpt;
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Modules\Downloads\Application\FilePresenter;
use Johncms\Modules\Downloads\Application\Services\CatalogPresenter;
use Johncms\Modules\Downloads\Application\Services\DownloadCategoryPathService;
use Johncms\Modules\Downloads\Application\Services\FileListControlsMapper;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;
use Johncms\Http\Request;

final readonly class DownloadCategoryController
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private NavChain $navChain,
        private DownloadCategoryPathService $categoryPathService,
        private CatalogPresenter $catalog,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private DownloadsAccess $downloadsAccess,
        private CanonicalUrlBuilder $canonicalUrls,
        private DescriptionExcerpt $excerpt,
        private DownloadsPanelAccess $manageAccess,
    ) {
    }

    public function __invoke(Request $request, string $categoryPath): ViewResponse
    {
        $category = $this->categoryPathService->findCategoryByPath($categoryPath);
        if ($category === null) {
            pageNotFound();
        }

        $this->navChain->add(__('Downloads'), '/downloads/');
        $this->buildNavChain($category);

        $title = $category->rus_name;
        $categoryUrl = $this->categoryPathService->getCategoryUrl($category);

        $categories = $this->catalog->categories($category->id);
        $totalFiles = $this->catalog->countFiles($category->id);
        $pagination = $this->paginationFactory->create(total: $totalFiles, fragment: 'downloads-files');
        $pageRedirect = $this->paginationGuard->redirect($pagination);
        if ($pageRedirect !== null) {
            redirect($pageRedirect->url, $pageRedirect->status);
        }

        $sort = $this->catalog->sort($request->query->getString('sort'), $request->query->getString('order'));
        $ownMeta = $category->metaTags();
        $meta = new PageMeta(
            title:       $ownMeta->title ?: $title,
            page:        $pagination->getCurrentPage(),
            description: $ownMeta->description ?: $this->excerpt->of((string) $category->desc),
        );
        $config = config('johncms');
        $canonical = $this->canonicalUrls->buildPaginated($request, $categoryUrl, $pagination->getCurrentPage(), $this->catalog->sortQuery($sort));
        $totalNew = DownloadFile::query()
            ->where(DownloadFile::PUBLISHED)
            ->where('time', '>', time() - FilePresenter::NEW_FILE_PERIOD)
            ->where('dir', 'like', $category->dir . '%')
            ->count();

        return new ViewResponse('@downloads/public/index.twig', [
            'title'        => $meta->title,
            'page_title'   => $title,
            'description'  => $meta->description,
            'canonical'    => $canonical,
            'id'           => $category->id,
            'summary'      => (string) $category->desc,
            'stat'         => [
                'sections' => count($categories),
                'files'    => $totalFiles,
            ],
            'total_new'    => $totalNew,
            'new_url'      => '/downloads/new/?id=' . $category->id,
            'categories'   => $categories,
            'files'        => $totalFiles > 0 ? $this->catalog->files($category->id, $sort, $pagination->getOffset(), $pagination->getPerPage()) : [],
            'total_files'  => $totalFiles,
            'sort'         => $totalFiles > 1 ? $this->catalog->sortLinks($categoryUrl, $sort) : null,
            'pagination'   => $pagination->hasPages() ? $pagination->render(withRange: true) : null,
            // A moderator uploads anywhere, the members where the section lets them.
            'upload_url'   => $this->uploadUrl($category),
            'manage_url'   => $this->manageAccess->allows() ? FileListControlsMapper::PATH . '?section=' . $category->id : '',
            'can_review'   => ! empty($config['mod_down_comm']) || $this->accessChecker->allows(DownloadsPermissions::COMMENTS_ALWAYS_VIEW),
        ]);
    }

    private function buildNavChain(DownloadCategory $category): void
    {
        $ancestors = [];
        $current = $category;
        while ($current->refid > 0) {
            $parent = DownloadCategory::query()->find($current->refid);
            if ($parent === null) {
                break;
            }
            $ancestors[] = $parent;
            $current = $parent;
        }
        foreach (array_reverse($ancestors) as $ancestor) {
            $this->navChain->add($ancestor->rus_name, $this->categoryPathService->getCategoryUrl($ancestor));
        }
        $this->navChain->add($category->rus_name);
    }

    /**
     * Whoever the panel lets in adds a file there, in its full form; a moderator kept out of the
     * panel and a member the section takes uploads from use the form of the site.
     */
    private function uploadUrl(DownloadCategory $category): string
    {
        if ($this->manageAccess->allows()) {
            return FileListControlsMapper::NEW_FILE_PATH . '?section=' . $category->id;
        }

        $mayUpload = $this->downloadsAccess->mayUpload($category) || $this->accessChecker->allows(DownloadsPermissions::MODERATE);

        return $mayUpload ? '/downloads/upload/' . $category->id . '/' : '';
    }
}
