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
use Johncms\Http\Request;
use Johncms\Modules\Help\Application\HelpLegacyRedirectHandler;
use Johncms\Modules\Help\Application\UseCases\GetAvatarsUseCase;
use Johncms\Modules\Help\Application\UseCases\GetUserSmiliesUseCase;
use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;

final readonly class HelpIndexController
{
    public function __construct(
        private NavChain $navChain,
        private HelpLegacyRedirectHandler $legacyRedirectHandler,
        private GetAvatarsUseCase $avatars,
        private GetUserSmiliesUseCase $smilies,
        private CanonicalUrlBuilder $canonicalUrls,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $this->legacyRedirectHandler->handle($request);

        $title = __('Information, FAQ');

        $this->navChain->add($title, '/help/');

        $avatars = $this->avatars->total();
        $smilies = array_sum(array_column($this->smilies->sets(), 'count'));

        return new ViewResponse(
            '@help/public/index.twig',
            [
                'title'      => $title,
                'canonical'  => $this->canonicalUrls->build($request, '/help/'),
                'page_title' => $title,
                'sections'   => array_values(array_filter([
                    [
                        'url'         => '/help/forum/',
                        'icon'        => 'scroll-text',
                        'name'        => __('Forum rules'),
                        'description' => __('What may and may not be posted on the forum'),
                        'meta'        => '',
                        'count'       => 0,
                    ],
                    $avatars > 0 ? [
                        'url'         => '/help/avatars/',
                        'icon'        => 'circle-user',
                        'name'        => __('Avatars'),
                        'description' => __('Ready-made pictures for the photo of your profile'),
                        'meta'        => n__('%s avatar', '%s avatars', $avatars),
                        'count'       => $avatars,
                    ] : null,
                    [
                        'url'         => '/help/smilies/',
                        'icon'        => 'smile',
                        'name'        => __('Smilies'),
                        'description' => __('Smilies for messages and your own set of favourites'),
                        'meta'        => n__('%s smiley', '%s smilies', $smilies),
                        'count'       => $smilies,
                    ],
                ])),
            ]
        );
    }
}
