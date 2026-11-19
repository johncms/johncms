<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Exceptions\PageNotFoundException;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Flash\LibraryMessages;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Johncms\Modules\Library\Application\Services\Utils;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class DeleteArticleImageController
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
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
        $this->messages->add(__('Cover image for article "%s" has been deleted.', $article->name));

        return new RedirectResponse('/library/article/' . $id . '/edit');
    }
}
