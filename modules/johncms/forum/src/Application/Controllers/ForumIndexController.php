<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\Controllers;

use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Modules\Forum\Application\Services\UnreadTopicsCounter;
use Johncms\Modules\Forum\Application\Services\ForumLegacyRedirectResolver;
use Johncms\Modules\Forum\Application\UseCases\ViewForumIndexUseCase;
use Johncms\NavChain;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Utils\ShortNumberFormatter;

final readonly class ForumIndexController
{
    public function __construct(
        private NavChain $navChain,
        private ForumLegacyRedirectResolver $legacyRedirectResolver,
        private ViewForumIndexUseCase $viewForumIndexUseCase,
        private UnreadTopicsCounter $unreadTopics,
        private CanonicalUrlBuilder $canonicalUrls,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $legacyRedirectUrl = $this->legacyRedirectResolver->resolve($request->query->all());
        if ($legacyRedirectUrl !== null) {
            redirect($legacyRedirectUrl, 301);
        }

        // The entry point of JohnCMS 8 and older opens the forum too (see RequestPathNormalizer):
        // without the parameters of an old link it only moves to the address of the forum.
        if (str_starts_with($request->getRequestUri(), '/forum/index.php')) {
            redirect('/forum/', 301);
        }

        $result = $this->viewForumIndexUseCase->execute();

        $this->navChain->add(__('Forum'), '/forum/');

        return new ViewResponse(
            '@forum/public/index.twig',
            [
                'canonical'    => $this->canonicalUrls->build($request, '/forum/'),
                'keywords'     => $result->keywords,
                'description'  => $result->description,
                'title'        => __('Forum'),
                'page_title'   => __('Forum'),
                'sections'     => $result->sections,
                'totals'       => $result->totals,
                'online'       => [
                    'online_u' => $result->onlineUsers,
                    'online_g' => $result->onlineGuests,
                ],
                'files_count'  => $result->showFileCounters ? ShortNumberFormatter::format($result->filesCount) : 0,
                'unread_count' => ShortNumberFormatter::format($this->unreadTopics->count()),
            ]
        );
    }
}
