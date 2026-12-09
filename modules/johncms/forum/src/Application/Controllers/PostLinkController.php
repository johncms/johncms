<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\Controllers;

use Johncms\Exceptions\PageNotFoundException;
use Johncms\Http\MessageLinkResponse;
use Johncms\Http\Session;
use Johncms\Modules\Forum\Application\Exceptions\ForumNotFoundException;
use Johncms\Modules\Forum\Application\UseCases\LocatePostUseCase;

/**
 * The lasting address of a post. It names no page: the page is found when the address is opened,
 * so a link one visitor copies leads another to the post, whatever the size of their pages.
 */
final readonly class PostLinkController
{
    public function __construct(
        private Session $session,
        private LocatePostUseCase $locatePost,
    ) {
    }

    public function __invoke(int $id): MessageLinkResponse
    {
        try {
            $place = $this->locatePost->execute($id);
        } catch (ForumNotFoundException) {
            throw new PageNotFoundException();
        }

        // The filter by author could leave the post out of the page it leads to.
        if ($this->session->get('fsort_id') === $place->topicId) {
            $this->session->remove(['fsort_id', 'fsort_users']);
        }

        return new MessageLinkResponse($place->url);
    }
}
