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
use Johncms\Auth\CurrentUser;
use Johncms\Http\Request;
use Johncms\Http\SiteBaseUrl;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Help\Application\HelpCanonicalPath;
use Johncms\Modules\Help\Application\UseCases\GetAdminSmiliesUseCase;
use Johncms\Modules\Help\Application\UseCases\GetUserSmiliesUseCase;
use Johncms\NavChain;

final readonly class SmiliesCatalogController
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private GetUserSmiliesUseCase $userSmilies,
        private GetAdminSmiliesUseCase $adminSmilies,
        private HelpCanonicalPath $canonicalPath,
        private SiteBaseUrl $siteBaseUrl,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $title = __('Smiles');

        $this->navChain->add(__('Information, FAQ'), '/help/');
        $this->navChain->add($title, '/help/smilies/');

        $sets = $this->userSmilies->sets();

        if ($this->accessChecker->allows(CorePermissions::SMILIES_ADMIN_USE)) {
            array_unshift($sets, [
                'url'      => '/help/smilies/admin/',
                'name'     => __('For administration'),
                'count'    => $this->adminSmilies->count(),
                'previews' => $this->adminSmilies->previews(),
            ]);
        }

        return new ViewResponse(
            '@help/public/catalog.twig',
            [
                'title'      => $title,
                'canonical'  => $this->siteBaseUrl->resolve($request) . $this->canonicalPath->forPage('/help/smilies/'),
                'page_title' => $title,
                'kind'       => 'smilies',
                'sets'       => $sets,
                'total'      => array_sum(array_column($sets, 'count')),
                'personal'   => $this->currentUser->isValid()
                    ? [
                        'url'   => '/help/smilies/my/',
                        'count' => $this->userSmilies->userSmiliesCount(),
                        'max'   => GetUserSmiliesUseCase::USER_SMILIES_MAX,
                    ]
                    : null,
            ]
        );
    }
}
