<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Exceptions\PageNotFoundException;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Flash\LibraryMessages;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\NavChain;
use Johncms\Utils\DateFormatterInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class PremodController
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private NavChain $navChain,
        private LibraryMessages $messages,
        private DateFormatterInterface $dateFormatter,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
    ) {
    }

    public function index(): ViewResponse
    {
        if (! $this->accessChecker->allows(LibraryPermissions::MODERATE)) {
            return $this->forbidden();
        }

        $this->navChain->add(__('Library'), '/library/');
        $this->navChain->add(__('Moderation Articles'));

        $total = LibraryText::query()->where('premod', 0)->count();

        $pagination = $this->paginationFactory->create($total);
        $redirectUrl = $this->paginationGuard->redirectUrl($pagination);
        if ($redirectUrl !== null) {
            redirect($redirectUrl);
        }

        $articles = LibraryText::query()
            ->select(['id', 'cat_id', 'slug', 'name', 'time', 'uploader', 'uploader_id'])
            ->where('premod', 0)
            ->orderByDesc('time')
            ->offset($pagination->getOffset())
            ->limit($pagination->getPerPage())
            ->get();

        $articleData = [];
        foreach ($articles as $article) {
            $articleData[] = [
                'id'          => $article->id,
                'url'         => $article->url,
                'name'        => $article->name,
                'uploader_id' => $article->uploader_id,
                'uploader'    => $article->uploader,
                'date'        => $this->dateFormatter->format($article->time),
            ];
        }

        return new ViewResponse('@library/public/premod.twig', [
            'title'         => __('Moderation Articles'),
            'page_title'    => __('Moderation Articles'),
            'message'       => $this->messages->pull(),
            'total'         => $total,
            'articles'      => $articleData,
            'pagination'    => $pagination->hasPages() ? $pagination->render() : null,
        ]);
    }

    public function approve(int $id): RedirectResponse|ViewResponse
    {
        if (! $this->accessChecker->allows(LibraryPermissions::MODERATE)) {
            return $this->forbidden();
        }

        $article = LibraryText::query()->find($id) ?? throw new PageNotFoundException();
        $article->update(['premod' => 1]);
        $this->messages->add(__('The article "%s" is published.', $article->name));

        return new RedirectResponse('/library/premod');
    }

    /** Carried out only from a confirmed form (RequireConfirmationMiddleware). */
    public function approveAll(): RedirectResponse|ViewResponse
    {
        if (! $this->accessChecker->allows(LibraryPermissions::MODERATE)) {
            return $this->forbidden();
        }

        LibraryText::query()->where('premod', 0)->update(['premod' => 1]);
        $this->messages->add(__('All Articles added in database'));

        return new RedirectResponse('/library/premod');
    }

    private function forbidden(): ViewResponse
    {
        return new ViewResponse(
            '@theme/pages/result.twig',
            [
                'title'   => __('Moderation Articles'),
                'type'    => 'alert-danger',
                'message' => __('Access forbidden'),
            ],
            Response::HTTP_FORBIDDEN
        );
    }
}
