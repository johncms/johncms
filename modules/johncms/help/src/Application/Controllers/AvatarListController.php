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

use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\Request;
use Johncms\Modules\Help\Application\UseCases\GetAvatarsUseCase;
use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;
use Johncms\System\i18n\LocalizedText;
use Symfony\Component\HttpFoundation\Response;

final readonly class AvatarListController
{
    public function __construct(
        private NavChain $navChain,
        private GetAvatarsUseCase $avatars,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private CanonicalUrlBuilder $canonicalUrls,
        private LocalizedText $localizedText,
    ) {
    }

    public function __invoke(Request $request, int $id): ViewResponse
    {
        $set = $this->avatars->findSet($id);
        if ($set === null) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'         => __('Wrong data'),
                    'type'          => 'alert-danger',
                    'message'       => __('The directory does not exist'),
                    'back_url'      => '/help/avatars/',
                    'back_url_name' => __('Back'),
                ],
                Response::HTTP_NOT_FOUND
            );
        }

        $title = $this->localizedText->pick($set->names);

        $this->navChain->add(__('Information, FAQ'), '/help/');
        $this->navChain->add(__('Avatars'), '/help/avatars/');
        $this->navChain->add($title);

        $pagination = $this->paginationFactory->create($this->avatars->count($id), GetAvatarsUseCase::PER_PAGE);

        $pageRedirect = $this->paginationGuard->redirect($pagination);
        if ($pageRedirect !== null) {
            redirect($pageRedirect->url, $pageRedirect->status);
        }

        return new ViewResponse(
            '@help/public/avatar-list.twig',
            [
                'title'      => $title,
                'canonical'  => $this->canonicalUrls->buildPaginated(
                    $request,
                    '/help/avatars/' . $id . '/',
                    $pagination->getCurrentPage(),
                ),
                'page_title' => $title,
                'items'      => $this->avatars->getPage($id, $pagination->getPerPage(), $pagination->getOffset()),
                'total'      => $pagination->getTotal(),
                'pagination' => $pagination->hasPages() ? $pagination->render() : null,
            ]
        );
    }
}
