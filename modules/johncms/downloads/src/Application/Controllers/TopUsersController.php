<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers;

use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\QueryStringBuilder;
use Johncms\Http\Request;
use Johncms\Http\SiteBaseUrl;
use Johncms\Modules\Downloads\Application\UseCases\ViewTopUsersUseCase;
use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;
use Johncms\Users\ProfileLinksInterface;

final readonly class TopUsersController
{
    public function __construct(
        private NavChain $navChain,
        private ProfileLinksInterface $profileLinks,
        private ViewTopUsersUseCase $useCase,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private SiteBaseUrl $siteBaseUrl,
        private QueryStringBuilder $queryStringBuilder,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $pagination = $this->paginationFactory->create($this->useCase->count());

        $redirectUrl = $this->paginationGuard->redirectUrl($pagination);
        if ($redirectUrl !== null) {
            redirect($redirectUrl);
        }

        $result = $this->useCase->getPage($pagination->getPerPage(), $pagination->getOffset());

        $users = [];
        foreach ($result->users as $userModel) {
            $users[] = [
                'id'                      => $userModel->id,
                'name'                    => $userModel->name,
                'user_is_online'          => $userModel->is_online,
                'user_profile_link'       => $this->profileLinks->urlOf($userModel->id) ?? '',
                'files_url'               => '/downloads/user-files/' . $userModel->id . '/',
                'files_count'             => $userModel->files_count,
                'search_ip_url'           => $userModel->search_ip_url,
                'ip'                      => $userModel->ip,
                'search_ip_via_proxy_url' => $userModel->search_ip_via_proxy_url,
                'ip_via_proxy'            => $userModel->ip_via_proxy,
                'browser'                 => $userModel->browser,
            ];
        }

        $pageTitle = __('Top Users');
        $documentTitle = $pageTitle . ' — ' . __('Downloads');

        $this->navChain->add(__('Downloads'), '/downloads/');
        $this->navChain->add($pageTitle);

        $meta = new PageMeta($documentTitle, $pagination->getCurrentPage());
        $canonicalQuery = $pagination->getCurrentPage() > 1
            ? ['page' => $pagination->getCurrentPage()]
            : [];
        $canonical = $this->siteBaseUrl->resolve($request);
        $canonical .= $this->queryStringBuilder->build(
            path:        '/downloads/top-users/',
            queryParams: [],
            addParams:   $canonicalQuery,
        );

        return new ViewResponse(
            '@downloads/public/top-users.twig',
            [
                'title'       => $meta->title,
                'page_title'  => $pageTitle,
                'description' => $meta->description,
                'canonical'   => $canonical,
                'users'       => $users,
                'total'       => $pagination->getTotal(),
                'pagination'  => $pagination->hasPages() ? $pagination->render(withRange: true) : null,
            ]
        );
    }
}
