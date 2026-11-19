<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\CurrentUser;
use Johncms\Exceptions\PageNotFoundException;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Access\LibraryAccess;
use Johncms\Modules\Library\Application\Flash\LibraryMessages;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * A member rates an article from one to five stars; voting again changes the score.
 */
final readonly class VoteArticleController
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private LibraryAccess $libraryAccess,
        private CurrentUser $currentUser,
        private LibraryMessages $messages,
    ) {
    }

    public function __invoke(Request $request, int $id): RedirectResponse|ViewResponse
    {
        $article = LibraryText::query()->find($id);
        if ($article === null || (! $article->getAttribute('premod') && ! $this->accessChecker->allows(LibraryPermissions::MODERATE))) {
            throw new PageNotFoundException();
        }

        if (! $this->libraryAccess->mayWrite()) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'   => __('Library'),
                    'type'    => 'alert-danger',
                    'message' => __('Access forbidden'),
                ],
                Response::HTTP_FORBIDDEN
            );
        }

        $point = (int) $request->request->get('vote', 0);
        if ($point >= 1 && $point <= 5) {
            Capsule::table('cms_library_rating')->updateOrInsert(
                ['user_id' => $this->currentUser->id(), 'st_id' => $id],
                ['point' => $point]
            );
            $this->messages->add(__('Thank you! Your score: %d of 5', $point));
        } else {
            $this->messages->add(__('Choose a score from one to five stars.'), 'error');
        }

        return new RedirectResponse($article->getAttribute('url'));
    }
}
