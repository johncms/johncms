<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\Controllers;

use Johncms\Modules\Forum\Application\Services\UnreadTopicsCounter;
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Modules\Forum\Application\Exceptions\ForumNotFoundException;
use Johncms\Modules\Forum\Application\ForumUtils;
use Johncms\Modules\Forum\Application\UseCases\ViewForumSectionUseCase;
use Johncms\NavChain;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Utils\ShortNumberFormatter;

final readonly class ForumSectionController
{
    public function __construct(
        private Session $session,
        private NavChain $navChain,
        private ViewForumSectionUseCase $viewForumSectionUseCase,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private UnreadTopicsCounter $unreadTopics,
    ) {
    }

    public function __invoke(Request $request, string $sectionPath): ViewResponse
    {
        $this->session->remove('fsort_id');
        $this->session->remove('fsort_users');

        $page = max(1, $request->queryInt('page', 1));

        try {
            $result = $this->viewForumSectionUseCase->execute($sectionPath, $page);
        } catch (ForumNotFoundException) {
            // ForumNotFoundException always maps to FORUM_NOT_FOUND (404), the same status
            // pageNotFound() answers with.
            pageNotFound();
        }

        $this->navChain->add(__('Forum'), '/forum/');
        ForumUtils::buildBreadcrumbs($result->section->parent, $result->section->name, $result->section->url);


        // A list of subsections has one page; through PageMeta for the rule of a description that only repeats the name.
        $extra = [
            'canonical'    => $result->canonical,
            'keywords'     => $result->section->calculated_meta_keywords,
            'description'  => (new PageMeta($result->section->name, 1, $result->section->calculated_meta_description))->description,
            'title'        => $result->section->name,
            'page_title'   => $result->section->name,
            'id'           => $result->section->id,
            'online'       => [
                'online_u' => $result->onlineUsers,
                'online_g' => $result->onlineGuests,
            ],
            'files_count'  => config('forum')['settings']['file_counters']
                ? ShortNumberFormatter::format($result->filesCount)
                : 0,
            'unread_count' => ShortNumberFormatter::format($this->unreadTopics->count()),
        ];

        if ($result->template === '@forum/public/topics.twig') {
            $pagination = $this->paginationFactory->create((int) $result->viewData['total'], null, 'page', $page);
            $pageRedirect = $this->paginationGuard->redirect($pagination);
            if ($pageRedirect !== null) {
                redirect($pageRedirect->url, $pageRedirect->status);
            }
            $extra['pagination'] = $pagination->hasPages() ? $pagination->render(withRange: true) : null;

            $meta = new PageMeta($result->section->name, $page, $result->section->calculated_meta_description);
            $extra['title'] = $meta->title;
            $extra['description'] = $meta->description;
            // A topic deleted or hidden from its own page lands here.
            $extra['message'] = (string) $this->session->getFlash(ForumTopicController::MESSAGE);
        }

        return new ViewResponse($result->template, array_merge($result->viewData, $extra));
    }
}
