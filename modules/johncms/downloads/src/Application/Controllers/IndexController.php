<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Modules\Downloads\Application\Access\DownloadsPanelAccess;
use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Downloads\Application\FilePresenter;
use Johncms\Modules\Downloads\Application\Services\CatalogPresenter;
use Johncms\Modules\Downloads\Application\Services\DownloadLegacyRedirectResolver;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Repository\DownloadsSettingsRepositoryInterface;
use Johncms\NavChain;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class IndexController
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private NavChain $navChain,
        private DownloadLegacyRedirectResolver $legacyRedirectResolver,
        private CatalogPresenter $catalog,
        private DownloadsSettingsRepositoryInterface $settings,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private CanonicalUrlBuilder $canonicalUrls,
        private DownloadsPanelAccess $manageAccess,
    ) {
    }

    public function __invoke(Request $request): RedirectResponse | ViewResponse
    {
        $redirect = $this->legacyRedirectResolver->resolve($request->query->all());
        if ($redirect !== null) {
            return new RedirectResponse($redirect, Response::HTTP_MOVED_PERMANENTLY);
        }

        $this->navChain->add(__('Downloads'));

        $categories = $this->catalog->categories(0);
        $totalFiles = $this->catalog->countFiles(0);
        $pagination = $this->paginationFactory->create(total: $totalFiles, fragment: 'downloads-files');
        $pageRedirect = $this->paginationGuard->redirect($pagination);
        if ($pageRedirect !== null) {
            redirect($pageRedirect->url, $pageRedirect->status);
        }

        $sort = $this->catalog->sort($request->query->getString('sort'), $request->query->getString('order'));
        $ownMeta = $this->settings->indexMeta();
        $meta = new PageMeta($ownMeta->title ?: __('Downloads'), $pagination->getCurrentPage(), $ownMeta->description);
        $config = config('johncms');
        $canonical = $this->canonicalUrls->buildPaginated($request, '/downloads/', $pagination->getCurrentPage(), $this->catalog->sortQuery($sort));

        return new ViewResponse('@downloads/public/index.twig', [
            'title'        => $meta->title,
            'page_title'   => __('Downloads'),
            'description'  => $meta->description,
            'canonical'    => $canonical,
            'id'           => 0,
            'summary'      => '',
            'stat'         => [
                'sections' => count($categories),
                'files'    => DownloadFile::query()->where(DownloadFile::PUBLISHED)->count(),
            ],
            'total_new'    => DownloadFile::query()->where(DownloadFile::PUBLISHED)->where('time', '>', time() - FilePresenter::NEW_FILE_PERIOD)->count(),
            'new_url'      => '/downloads/new/',
            'categories'   => $categories,
            'files'        => $totalFiles > 0 ? $this->catalog->files(0, $sort, $pagination->getOffset(), $pagination->getPerPage()) : [],
            'total_files'  => $totalFiles,
            'sort'         => $totalFiles > 1 ? $this->catalog->sortLinks('/downloads/', $sort) : null,
            'pagination'   => $pagination->hasPages() ? $pagination->render(withRange: true) : null,
            'upload_url'   => '',
            'manage_url'   => $this->manageAccess->allows() ? '/admin/downloads' : '',
            'can_review'   => ! empty($config['mod_down_comm']) || $this->accessChecker->allows(DownloadsPermissions::COMMENTS_ALWAYS_VIEW),
        ]);
    }
}
