<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\Controllers;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\Request;
use Johncms\Http\SiteBaseUrl;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Help\Application\HelpCanonicalPath;
use Johncms\Modules\Help\Application\UseCases\GetAdminSmiliesUseCase;
use Johncms\NavChain;
use Symfony\Component\HttpFoundation\Response;

final readonly class AdminSmiliesController
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private NavChain $navChain,
        private GetAdminSmiliesUseCase $adminSmilies,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private HelpCanonicalPath $canonicalPath,
        private SiteBaseUrl $siteBaseUrl,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        if (! $this->accessChecker->allows(CorePermissions::SMILIES_ADMIN_USE)) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'   => __('For administration'),
                    'type'    => 'alert-danger',
                    'message' => __('Access forbidden'),
                ],
                Response::HTTP_FORBIDDEN
            );
        }

        $title = __('For administration');

        $this->navChain->add(__('Information, FAQ'), '/help/');
        $this->navChain->add(__('Smiles'), '/help/smilies/');
        $this->navChain->add($title);

        $pagination = $this->paginationFactory->create(total: $this->adminSmilies->count(), perPage: 32);

        $redirectUrl = $this->paginationGuard->redirectUrl($pagination);
        if ($redirectUrl !== null) {
            redirect($redirectUrl);
        }

        $meta = new PageMeta($title . ' — ' . __('Smiles'), $pagination->getCurrentPage());

        return new ViewResponse(
            '@help/public/smilies-list.twig',
            [
                'title'                => $meta->title,
                'canonical'            => $this->siteBaseUrl->resolve($request) . $this->canonicalPath->forPage('/help/smilies/admin/', $pagination->getCurrentPage()),
                'page_title'           => $title,
                'description'          => $meta->description,
                'items'                => $this->adminSmilies->getPage($pagination->getPerPage(), $pagination->getOffset()),
                'total'                => $pagination->getTotal(),
                'user_smilies_current' => $this->adminSmilies->userSmiliesCount(),
                'user_smilies_max'     => GetAdminSmiliesUseCase::USER_SMILIES_MAX,
                'pagination'           => $pagination->hasPages() ? $pagination->render() : null,
                'form_action'          => '/help/smilies/set/?adm=1&page=' . $pagination->getCurrentPage(),
            ]
        );
    }
}
