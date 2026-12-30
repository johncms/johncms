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
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Help\Application\UseCases\ChangeMySmiliesUseCase;
use Johncms\Modules\Help\Application\UseCases\GetUserSmiliesUseCase;
use Johncms\NavChain;

final readonly class SmiliesCatalogController
{
    public function __construct(
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private GetUserSmiliesUseCase $userSmilies,
        private CanonicalUrlBuilder $canonicalUrls,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $title = __('Smiles');

        $this->navChain->add(__('Information, FAQ'), '/help/');
        $this->navChain->add($title, '/help/smilies/');

        $sets = $this->userSmilies->sets();

        return new ViewResponse(
            '@help/public/catalog.twig',
            [
                'title'      => $title,
                'canonical'  => $this->canonicalUrls->build($request, '/help/smilies/'),
                'page_title' => $title,
                'kind'       => 'smilies',
                'sets'       => $sets,
                'credit'     => $this->userSmilies->hasShipped(),
                'total'      => array_sum(array_column($sets, 'count')),
                'personal'   => $this->currentUser->isValid()
                    ? [
                        'url'   => '/help/smilies/my/',
                        'count' => $this->userSmilies->userSmiliesCount(),
                        'max'   => ChangeMySmiliesUseCase::MAX,
                    ]
                    : null,
            ]
        );
    }
}
