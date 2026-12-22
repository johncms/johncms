<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\Controllers;

use Johncms\Auth\CurrentUser;
use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\ExceptionResponseFactory;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Profile\Application\Exceptions\ProfileNotFoundException;
use Johncms\Modules\Profile\Application\Services\ProfileBreadcrumb;
use Johncms\Modules\Profile\Application\Services\PublicProfileMeta;
use Johncms\Modules\Profile\Application\Services\PublicProfileStructuredData;
use Johncms\Modules\Profile\Application\UseCases\GetProfileViewUseCase;
use Johncms\Modules\Profile\Application\UseCases\GetPublicProfileUseCase;
use Symfony\Component\HttpFoundation\Response;

final readonly class ProfileController
{
    public function __construct(
        private ProfileBreadcrumb $breadcrumb,
        private Session $session,
        private GetProfileViewUseCase $getProfileViewUseCase,
        private GetPublicProfileUseCase $getPublicProfileUseCase,
        private PublicProfileStructuredData $structuredData,
        private PublicProfileMeta $meta,
        private CanonicalUrlBuilder $canonicalUrls,
        private CurrentUser $currentUser,
        private ExceptionResponseFactory $exceptionResponses,
    ) {
    }

    public function __invoke(Request $request, int $id): Response|ViewResponse
    {
        if (! $this->currentUser->isValid()) {
            return $this->card($request, $id);
        }

        try {
            $profile = $this->getProfileViewUseCase->execute($id);
        } catch (ProfileNotFoundException $e) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'   => __('User Profile'),
                    'type'    => 'alert-danger',
                    'message' => $e->getMessage(),
                ]
            );
        }

        $this->breadcrumb->add($id, $profile->user['name']);

        return new ViewResponse(
            '@profile/public/view.twig',
            [
                'title'             => $profile->title,
                'user'              => $profile->user,
                'show_ip'           => $profile->showIp,
                'can_write'         => $profile->canWrite,
                'blocked'           => $profile->blocked,
                'notifications'     => $profile->notifications,
                'success_message'   => $this->session->getFlash('profile.view.message'),
                'active_ban'        => $profile->activeBan,
                'active_ban_reason' => $profile->activeBanReason,
                'counters'          => $profile->counters,
                'buttons'           => $profile->buttons,
                'activity'          => $profile->activity,
                'sections'          => $profile->sections,
                'karma_enabled'     => (bool) config('johncms.karma.on'),
            ]
        );
    }

    /**
     * What a guest sees of the member. A closed profile and a missing one are refused alike:
     * signing in is what tells them apart.
     */
    private function card(Request $request, int $id): Response|ViewResponse
    {
        try {
            $profile = $this->getPublicProfileUseCase->execute($id);
        } catch (ProfileNotFoundException) {
            return $this->exceptionResponses->forbidden(message: d__('profile', 'For registered users only'));
        }

        $path = '/profile/' . $id . '/';
        $canonical = $this->canonicalUrls->build($request, $path);
        $avatar = $profile->avatarUrl === '' ? '' : $this->canonicalUrls->absolute($request, $profile->avatarUrl);
        $this->breadcrumb->add($id, $profile->name, $path);
        $this->structuredData->describe($profile, $canonical, $avatar);

        return new ViewResponse(
            '@profile/public/card.twig',
            [
                'title'        => $this->meta->title($profile),
                'description'  => $this->meta->description($profile),
                'canonical'    => $canonical,
                'og_type'      => 'profile',
                'og_image'     => $avatar,
                'twitter_card' => 'summary',
                'profile'      => $profile,
                // A card nobody wrote anything for says nothing in a search result.
                'noindex'      => $profile->blocks === [],
            ]
        );
    }
}
