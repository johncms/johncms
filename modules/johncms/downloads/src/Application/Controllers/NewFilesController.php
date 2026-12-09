<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers;

use Johncms\Modules\Downloads\Application\FilePresenter;
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\QueryStringBuilder;
use Johncms\Http\SiteBaseUrl;
use Johncms\Modules\Downloads\Application\Exceptions\DownloadNotFoundException;
use Johncms\Modules\Downloads\Application\Services\DownloadCategoryPathService;
use Johncms\Modules\Downloads\Application\UseCases\ViewNewFilesUseCase;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;
use Johncms\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class NewFilesController
{
    public function __construct(
        private NavChain $navChain,
        private ViewNewFilesUseCase $useCase,
        private FilePresenter $filePresenter,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private DownloadCategoryPathService $categoryPathService,
        private SiteBaseUrl $siteBaseUrl,
        private QueryStringBuilder $queryStringBuilder,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $categoryId = max(0, $request->queryInt('id', 0));

        try {
            $pagination = $this->paginationFactory->create($this->useCase->count($categoryId));

            $redirectUrl = $this->paginationGuard->redirectUrl($pagination);
            if ($redirectUrl !== null) {
                redirect($redirectUrl);
            }

            $result = $this->useCase->getPage($pagination->getPerPage(), $pagination->getOffset(), $categoryId);
        } catch (DownloadNotFoundException) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'         => __('New Files'),
                    'type'          => 'alert-danger',
                    'message'       => __('The directory does not exist'),
                    'back_url'      => '/downloads/',
                    'back_url_name' => __('Downloads'),
                ],
                Response::HTTP_NOT_FOUND
            );
        }

        $files = [];
        foreach ($result->files as $file) {
            $files[] = $this->filePresenter->present($file);
        }

        $this->navChain->add(__('Downloads'), '/downloads/');
        $this->navChain->add(__('New Files'));

        $pageTitle = __('New Files');
        $documentTitle = $pageTitle . ' — ' . __('Downloads');

        $meta = new PageMeta($documentTitle, $pagination->getCurrentPage());
        $canonicalQuery = [];
        if ($categoryId > 0) {
            $canonicalQuery['id'] = $categoryId;
        }
        if ($pagination->getCurrentPage() > 1) {
            $canonicalQuery['page'] = $pagination->getCurrentPage();
        }
        $canonical = $this->siteBaseUrl->resolve($request);
        $canonical .= $this->queryStringBuilder->build(
            path:        '/downloads/new/',
            queryParams: [],
            addParams:   $canonicalQuery,
        );

        return new ViewResponse(
            '@downloads/public/new-files.twig',
            [
                'title'       => $meta->title,
                'page_title'  => $pageTitle,
                'description' => $meta->description,
                'canonical'   => $canonical,
                'pagination'  => $pagination->hasPages() ? $pagination->render(withRange: true) : null,
                'files'       => $files,
                'total'       => $pagination->getTotal(),
                'category'    => $this->category($categoryId),
            ]
        );
    }

    /**
     * The category the list is narrowed to, for the line under the heading.
     *
     * @return array{name: string, url: string}|null
     */
    private function category(int $categoryId): ?array
    {
        $category = $categoryId > 0 ? DownloadCategory::query()->find($categoryId) : null;

        return $category === null
            ? null
            : ['name' => $category->rus_name, 'url' => $this->categoryPathService->getCategoryUrl($category)];
    }
}
