<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\Controllers;

use Johncms\Http\View\ViewResponse;
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Modules\Profile\Application\Exceptions\ProfileAccessForbiddenException;
use Johncms\Modules\Profile\Application\Exceptions\ProfileNotFoundException;
use Johncms\Modules\Profile\Application\UseCases\GetActivityUseCase;
use Johncms\Modules\Profile\Domain\Enums\ActivityType;
use Johncms\Modules\Profile\Application\Services\ProfileBreadcrumb;
use Johncms\NavChain;

final readonly class ActivityController
{
    public function __construct(
        private NavChain $navChain,
        private ProfileBreadcrumb $profileBreadcrumb,
        private GetActivityUseCase $getActivityUseCase,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
    ) {
    }

    public function messages(int $id): ViewResponse
    {
        return $this->renderActivity($id, ActivityType::Messages);
    }

    public function topics(int $id): ViewResponse
    {
        return $this->renderActivity($id, ActivityType::Topics);
    }

    public function comments(int $id): ViewResponse
    {
        return $this->renderActivity($id, ActivityType::Comments);
    }

    private function renderActivity(int $id, ActivityType $type): ViewResponse
    {
        try {
            $pagination = $this->paginationFactory->create($this->getActivityUseCase->count($id, $type));

            $pageRedirect = $this->paginationGuard->redirect($pagination);
            if ($pageRedirect !== null) {
                redirect($pageRedirect->url, $pageRedirect->status);
            }

            $result = $this->getActivityUseCase->getPage(
                $id,
                $type,
                $pagination->getPerPage(),
                $pagination->getOffset()
            );
        } catch (ProfileNotFoundException | ProfileAccessForbiddenException $e) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'   => __('Activity'),
                    'type'    => 'alert-danger',
                    'message' => $e->getMessage(),
                ],
                $e instanceof ProfileAccessForbiddenException ? 403 : 200,
            );
        }

        $pageTitle = sprintf(__('Activity: %s'), $result->profileName);

        $this->profileBreadcrumb->add($result->profileId, $result->profileName);
        $this->navChain->add(__('Activity'));

        $meta = new PageMeta($pageTitle, $pagination->getCurrentPage());
        return new ViewResponse(
            '@profile/public/activity.twig',
            [
                'title'       => $meta->title,
                'page_title'  => $pageTitle,
                'description' => $meta->description,
                'filters'     => $this->buildFilters($result->profileId, $type),
                'item_type'   => $result->itemType,
                'activity'    => $result->items,
                'total'       => $pagination->getTotal(),
                'pagination'  => $pagination->hasPages() ? $pagination->render() : null,
            ]
        );
    }

    /**
     * @return array<string, array{name: string, url: string, active: bool}>
     */
    private function buildFilters(int $profileId, ActivityType $active): array
    {
        $base = '/profile/' . $profileId . '/activity';

        $filters = [
            'messages' => [
                'name'   => __('Messages'),
                'url'    => $base,
                'active' => $active === ActivityType::Messages,
            ],
            'topics' => [
                'name'   => __('Themes'),
                'url'    => $base . '/topics',
                'active' => $active === ActivityType::Topics,
            ],
            'comments' => [
                'name'   => __('Guestbook entries'),
                'url'    => $base . '/comments',
                'active' => $active === ActivityType::Comments,
            ],
        ];

        return array_filter(
            $filters,
            fn (string $key): bool => $this->getActivityUseCase->canView(ActivityType::from($key)),
            ARRAY_FILTER_USE_KEY,
        );
    }
}
