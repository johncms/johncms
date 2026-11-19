<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Comments\Application\CommentsService;
use Johncms\Exceptions\PageNotFoundException;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Comments\LibraryCommentSubject;
use Johncms\Modules\Library\Application\Flash\LibraryMessages;
use Johncms\Modules\Library\Application\Services\Hashtags;
use Johncms\Modules\Library\Application\Services\LibraryCategoryPathService;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Johncms\Modules\Library\Application\Services\Utils;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class DeleteArticleController
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private CommentsService $comments,
        private LibraryCategoryPathService $categoryPathService,
        private LibraryMessages $messages,
    ) {
    }

    /** Carried out only from a confirmed form (RequireConfirmationMiddleware). */
    public function __invoke(int $id): RedirectResponse|ViewResponse
    {
        if (! $this->accessChecker->allows(LibraryPermissions::MODERATE)) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'   => __('Delete'),
                    'type'    => 'alert-danger',
                    'message' => __('Access forbidden'),
                ],
                Response::HTTP_FORBIDDEN
            );
        }

        $article = LibraryText::query()->find($id) ?? throw new PageNotFoundException();

        Utils::unlinkImages($id);
        $this->comments->deleteForSubjects(LibraryCommentSubject::TYPE, [$id]);
        (new Hashtags($id))->delTags();
        Capsule::table('cms_library_rating')->where('st_id', $id)->delete();
        $article->delete();

        $this->messages->add(__('Article "%s" has been deleted.', $article->name));

        return new RedirectResponse($this->categoryPathService->getCategoryUrlById((int) $article->cat_id) ?? '/library/');
    }
}
