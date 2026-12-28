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
use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\Request;
use Johncms\Modules\Help\Application\UseCases\ChangeMySmiliesUseCase;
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
        private CanonicalUrlBuilder $canonicalUrls,
    ) {
    }

    public function __invoke(Request $request, int $id): ViewResponse
    {
        $set = $this->userSmilies->set($id);
        if ($set === null) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'         => __('Wrong data'),
                    'type'          => 'alert-danger',
                    'message'       => __('There is no such set of smilies'),
                    'back_url'      => '/help/smilies/',
                    'back_url_name' => __('Back'),
                ],
                Response::HTTP_NOT_FOUND
            );
        }

        $title = $set->title;

        $this->navChain->add(__('Information, FAQ'), '/help/');
        $this->navChain->add(__('Smiles'), '/help/smilies/');
        $this->navChain->add($title);

        $pagination = $this->paginationFactory->create(total: count($set->smilies), perPage: 32);

        $pageRedirect = $this->paginationGuard->redirect($pagination);
        if ($pageRedirect !== null) {
            redirect($pageRedirect->url, $pageRedirect->status);
        }

        $meta = new PageMeta($title . ' — ' . __('Smiles'), $pagination->getCurrentPage());

        $total = $pagination->getTotal();
        $data = [
            'title'       => $meta->title,
            'page_title'  => $title,
            'description' => $meta->description,
            'canonical'   => $this->canonicalUrls->buildPaginated(
                $request,
                '/help/smilies/' . $id . '/',
                $pagination->getCurrentPage(),
            ),
            'items'       => [],
            'total'       => $total,
        ];

        if ($total > 0) {
            if ($this->currentUser->isValid()) {
                $data['user_smilies_current'] = $this->userSmilies->userSmiliesCount();
                $data['user_smilies_max'] = ChangeMySmiliesUseCase::MAX;
            }

            $data['items'] = $this->userSmilies->getPage($set, $pagination->getPerPage(), $pagination->getOffset());
            $data['pagination'] = $pagination->hasPages() ? $pagination->render() : null;
            $data['form_action'] = '/help/smilies/set/?set=' . $id . '&page=' . $pagination->getCurrentPage();
        }

        return new ViewResponse('@help/public/smilies-list.twig', $data);
    }
}
