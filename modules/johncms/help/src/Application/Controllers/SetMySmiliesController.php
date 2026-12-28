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
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Help\Application\UseCases\ChangeMySmiliesUseCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class SetMySmiliesController
{
    public function __construct(
        private CurrentUser $currentUser,
        private ChangeMySmiliesUseCase $mySmilies,
    ) {
    }

    public function __invoke(Request $request): Response|ViewResponse
    {
        if (! $this->currentUser->isValid()) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'         => __('Access denied'),
                    'type'          => 'alert-danger',
                    'message'       => __('You are not logged in'),
                    'back_url'      => '/help/smilies/',
                    'back_url_name' => __('Back'),
                ],
                Response::HTTP_FORBIDDEN
            );
        }

        $setId = $request->queryInt('set');
        $page = max(1, $request->queryInt('page', 1));
        $pageSuffix = $page > 1 ? '?page=' . $page : '';

        if ($request->hasBody('delete')) {
            $this->mySmilies->remove($this->chosen($request, 'delete_sm'));
        } elseif ($request->hasBody('add') && $setId > 0) {
            $this->mySmilies->add($this->chosen($request, 'add_sm'));

            return new RedirectResponse('/help/smilies/' . $setId . '/' . $pageSuffix);
        }

        return new RedirectResponse('/help/smilies/my/' . $pageSuffix);
    }

    /** @return list<string> */
    private function chosen(Request $request, string $field): array
    {
        return array_values(array_filter($request->bodyList($field), is_string(...)));
    }
}
