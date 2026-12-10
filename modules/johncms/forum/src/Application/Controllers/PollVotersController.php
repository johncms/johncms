<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\Controllers;

use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Modules\Forum\Application\DTO\PollVotersQueryDTO;
use Johncms\Modules\Forum\Application\Exceptions\ForumAccessDeniedException;
use Johncms\Modules\Forum\Application\Exceptions\ForumNotFoundException;
use Johncms\Modules\Forum\Application\Exceptions\ForumValidationException;
use Johncms\Modules\Forum\Application\Services\ForumErrorRenderer;
use Johncms\Modules\Forum\Application\Services\ForumTopicBreadcrumbs;
use Johncms\Modules\Forum\Application\Services\ForumTopicPathService;
use Johncms\Modules\Forum\Domain\Repository\ForumTopicRepositoryInterface;
use Johncms\Modules\Forum\Application\UseCases\EnsurePollVotersAccessUseCase;
use Johncms\Modules\Forum\Application\UseCases\ViewPollVotersUseCase;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;

final readonly class PollVotersController
{
    public function __construct(
        private ForumErrorRenderer $forumErrorRenderer,
        private EnsurePollVotersAccessUseCase $accessUseCase,
        private ViewPollVotersUseCase $viewPollVotersUseCase,
        private ForumTopicPathService $topicPathService,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private ForumTopicRepositoryInterface $topics,
        private ForumTopicBreadcrumbs $breadcrumbs,
    ) {
    }

    public function __invoke(Request $request, int $id): ViewResponse
    {
        try {
            $this->accessUseCase->execute($id);
            $page = max(1, $request->queryInt('page', 1));
            $result = $this->viewPollVotersUseCase->execute(
                new PollVotersQueryDTO(
                    topicId: $id,
                    page: $page,
                )
            );
        } catch (ForumAccessDeniedException $exception) {
            return $this->forumErrorRenderer->viewResponse(
                $exception,
                [
                    'back_url'      => '/forum/',
                    'back_url_name' => __('Back'),
                ]
            );
        } catch (ForumValidationException | ForumNotFoundException $exception) {
            return $this->forumErrorRenderer->viewResponse(
                $exception,
                [
                    'title'         => __('Who voted in the poll'),
                    'message'       => __('Wrong data'),
                    'back_url'      => '/forum/',
                    'back_url_name' => __('Forum'),
                ]
            );
        }

        $caption = __('Who voted in the poll');
        $topic = $this->topics->findById($id);
        $topicUrl = $this->topicPathService->getTopicUrlById($id) ?? '/forum/';
        if ($topic !== null) {
            $this->breadcrumbs->add($topic, $topicUrl, $caption);
        }

        $pagination = $this->paginationFactory->create($result->total, null, 'page', $page);
        $pageRedirect = $this->paginationGuard->redirect($pagination);
        if ($pageRedirect !== null) {
            redirect($pageRedirect->url, $pageRedirect->status);
        }

        return new ViewResponse(
            '@forum/public/poll-voters.twig',
            [
                'title'         => $caption,
                'page_title'    => $caption,
                'empty_message' => __('No one has voted in this poll yet'),
                'poll_name'     => $result->pollName,
                'items'         => $result->items,
                'pagination'    => $pagination->hasPages() ? $pagination->render(withRange: true) : null,
                'total'         => $result->total,
                'topic_url'     => $topicUrl,
                'topic_name'    => $topic->name ?? '',
            ]
        );
    }
}
