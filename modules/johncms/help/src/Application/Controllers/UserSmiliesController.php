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

use Johncms\Auth\CurrentUser;
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\Request;
use Johncms\Http\SiteBaseUrl;
use Johncms\Modules\Help\Application\HelpCanonicalPath;
use Johncms\Modules\Help\Application\UseCases\GetUserSmiliesUseCase;
use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;
use Symfony\Component\HttpFoundation\Response;

final readonly class UserSmiliesController
{
    public function __construct(
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private GetUserSmiliesUseCase $userSmilies,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private HelpCanonicalPath $canonicalPath,
        private SiteBaseUrl $siteBaseUrl,
    ) {
    }

    public function __invoke(Request $request, string $cat): ViewResponse
    {
        if (! $this->userSmilies->isValidCategory($cat)) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'         => __('Wrong data'),
                    'type'          => 'alert-danger',
                    'message'       => __('The directory does not exist'),
                    'back_url'      => '/help/smilies/',
                    'back_url_name' => __('Back'),
                ],
                Response::HTTP_NOT_FOUND
            );
        }

        $title = $this->userSmilies->categoryTitle($cat);

        $this->navChain->add(__('Information, FAQ'), '/help/');
        $this->navChain->add(__('Smiles'), '/help/smilies/');
        $this->navChain->add($title);

        $pagination = $this->paginationFactory->create(total: $this->userSmilies->count($cat), perPage: 32);

        $redirectUrl = $this->paginationGuard->redirectUrl($pagination);
        if ($redirectUrl !== null) {
            redirect($redirectUrl);
        }

        $meta = new PageMeta($title . ' — ' . __('Smiles'), $pagination->getCurrentPage());

        $total = $pagination->getTotal();
        $data = [
            'title'       => $meta->title,
            'page_title'  => $title,
            'description' => $meta->description,
            'canonical'   => $this->siteBaseUrl->resolve($request) . $this->canonicalPath->forPage(
                '/help/smilies/' . rawurlencode($cat) . '/',
                $pagination->getCurrentPage(),
            ),
            'items'       => [],
            'total'       => $total,
        ];

        if ($total > 0) {
            if ($this->currentUser->isValid()) {
                $data['user_smilies_current'] = $this->userSmilies->userSmiliesCount();
                $data['user_smilies_max'] = GetUserSmiliesUseCase::USER_SMILIES_MAX;
            }

            $data['items'] = $this->userSmilies->getPage($cat, $pagination->getPerPage(), $pagination->getOffset());
            $data['pagination'] = $pagination->hasPages() ? $pagination->render() : null;
            $data['form_action'] = '/help/smilies/set/?cat=' . urlencode($cat) . '&page=' . $pagination->getCurrentPage();
        }

        return new ViewResponse('@help/public/smilies-list.twig', $data);
    }
}
