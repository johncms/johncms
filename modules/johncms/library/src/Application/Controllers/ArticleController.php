<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\CurrentUser;
use Johncms\Comments\Application\CommentDiscussionView;
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\SiteBaseUrl;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Access\LibraryAccess;
use Johncms\Modules\Library\Application\Comments\LibraryCommentSubject;
use Johncms\Modules\Library\Application\Flash\LibraryMessages;
use Johncms\Modules\Library\Application\Services\ArticleTextRenderer;
use Johncms\Modules\Library\Application\Services\Hashtags;
use Johncms\Modules\Library\Application\Services\LibraryArticlePathService;
use Johncms\Modules\Library\Application\Services\LibraryCategoryPathService;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Johncms\Modules\Library\Application\Services\Rating;
use Johncms\Modules\Library\Application\Services\Tree;
use Johncms\Modules\Library\Domain\Models\LibraryCategory;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\Modules\Library\Infrastructure\Storage\LibraryCoverSize;
use Johncms\Modules\Library\Infrastructure\Storage\LibraryCoverStorage;
use Johncms\NavChain;
use Johncms\Utils\DateFormatterInterface;
use Symfony\Component\HttpFoundation\Response;

final readonly class ArticleController
{
    /** The query parameter of the pages of a long text; page is the one of the discussion below it. */
    public const string PART = 'part';

    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private Session $session,
        private NavChain $navChain,
        private DateFormatterInterface $dateFormatter,
        private CurrentUser $currentUser,
        private LibraryArticlePathService $articlePathService,
        private LibraryCategoryPathService $categoryPathService,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private LibraryCoverStorage $covers,
        private ArticleTextRenderer $textRenderer,
        private LibraryAccess $libraryAccess,
        private LibraryMessages $messages,
        private LibraryCommentSubject $commentSubject,
        private CommentDiscussionView $discussion,
        private SiteBaseUrl $siteBaseUrl,
    ) {
    }

    public function __invoke(Request $request, string $libraryPath): ViewResponse
    {
        $parsed = $this->articlePathService->parseArticlePath('/library/' . ltrim($libraryPath, '/'));
        if ($parsed === null) {
            pageNotFound();
        }

        $id = $parsed['articleId'];
        $article = LibraryText::query()->find($id);
        $subject = $article !== null ? $this->commentSubject->find($id) : null;

        if ($article === null || $subject === null) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'   => __('Library'),
                    'type'    => 'alert-danger',
                    'message' => __('Articles do not exist'),
                ],
                Response::HTTP_NOT_FOUND
            );
        }

        $pages = $this->textRenderer->splitIntoPages((string) $article->text);

        // One text page per page of this pagination. The discussion is under the last one and pages by
        // its own parameter there: a page of the text leaves that parameter out of its links.
        $comments = $this->discussion->pagination($subject);
        $parts = $this->paginationFactory->create(
            total: count($pages),
            perPage: 1,
            pageParamName: self::PART,
            foreignParams: [$comments->getPageParamName()],
        );
        $redirectUrl = $this->paginationGuard->redirectUrl($parts);
        if ($redirectUrl !== null) {
            redirect($redirectUrl);
        }
        $part = $parts->getCurrentPage();
        $isLastPart = $part === count($pages);
        // A page of the discussion asked of a page of the text without it: that address never exists.
        if (! $isLastPart && $request->query->has($comments->getPageParamName())) {
            redirect($parts->getUrl($part), Response::HTTP_MOVED_PERMANENTLY);
        }
        $redirectUrl = $isLastPart ? $this->paginationGuard->redirectUrl($comments) : null;
        if ($redirectUrl !== null) {
            redirect($redirectUrl);
        }

        $pageTitle = (string) $article->name;
        $meta = new PageMeta($pageTitle . ' — ' . __('Library'), $isLastPart ? max($part, $comments->getCurrentPage()) : $part);
        $discussion = $isLastPart ? $this->discussion->data($subject, $comments) + ['titled' => true] : null;

        // The live list asks for a page of the discussion: the article is not read again.
        if ($request->isXmlHttpRequest()) {
            if ($discussion === null) {
                pageNotFound();
            }

            return new ViewResponse('@library/public/comments-live.twig', ['title' => $meta->title, 'discussion' => $discussion]);
        }

        if (! $this->session->has('lib') || $this->session->get('lib') !== $id) {
            $this->session->set('lib', $id);
            $article->increment('count_views');
        }

        $isModerator = $this->accessChecker->allows(LibraryPermissions::MODERATE);
        $isOwner = $this->libraryAccess->mayWrite() && (int) $article->uploader_id === $this->currentUser->id();
        $sectionId = (int) $article->cat_id;
        $section = LibraryCategory::query()->find($sectionId);

        $this->navChain->add(__('Library'), '/library/');
        $dirNav = new Tree($sectionId);
        $dirNav->processNavPanel();
        $dirNav->printNavPanel();
        $this->navChain->add($pageTitle);

        $rate = new Rating($id);

        return new ViewResponse('@library/public/article.twig', [
            'title'       => $meta->title,
            'page_title'  => $pageTitle,
            'canonical'   => $this->siteBaseUrl->resolve($request) . $this->canonicalPath($subject->url, [self::PART => $part, $comments->getPageParamName() => $isLastPart ? $comments->getCurrentPage() : 1]),
            'article'     => [
                'id'        => $id,
                'url'       => $article->url,
                'published' => (bool) $article->premod,
                'date'      => $this->dateFormatter->format((int) $article->time),
                'views'     => (int) $article->count_views,
                'author_id' => (int) $article->uploader_id > 0 ? (int) $article->uploader_id : null,
                'author'    => (string) $article->uploader,
                'cover'     => $part === 1 && $this->covers->exists($id, LibraryCoverSize::Big),
                'tags'      => (new Hashtags($id))->getTagNames(),
                'rate'      => $rate->getRate(),
                'votes'     => $rate->getVotesCount(),
            ],
            'section'     => $section !== null ? ['name' => (string) $section->name, 'url' => $this->categoryPathService->getCategoryUrl($section)] : null,
            'text'        => $this->textRenderer->renderPage($pages[$part - 1], $this->accessChecker->allows(CorePermissions::SMILIES_ADMIN_USE)),
            'parts'       => $parts->hasPages() ? $parts->render() : null,
            // -1 for a member who has not voted yet, null for a visitor who may not vote.
            'user_vote'   => $this->libraryAccess->mayWrite() ? $rate->getUserVote() : null,
            'can_edit'    => $isModerator || $isOwner,
            'can_delete'  => $isModerator,
            'discussion'  => $discussion,
            'comments'    => [
                'count' => $comments->getTotal(),
                'url'   => ($isLastPart ? '' : $subject->embeddedIn) . '#comments',
            ],
            'message'     => $this->messages->pull(),
        ]);
    }

    /**
     * The address of the page of the text, with the page of its discussion: a first page is left out.
     *
     * @param array<string, int> $pages The page of each pagination by its parameter.
     */
    private function canonicalPath(string $articleUrl, array $pages): string
    {
        $query = array_filter($pages, static fn(int $page): bool => $page > 1);

        return $query === [] ? $articleUrl : $articleUrl . '?' . http_build_query($query);
    }
}
