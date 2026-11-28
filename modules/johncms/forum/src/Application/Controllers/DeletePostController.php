<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\Controllers;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Modules\Forum\Application\DTO\DeletePostOutcome;
use Johncms\Modules\Forum\Application\Services\ForumPermissions;
use Johncms\Modules\Forum\Application\Exceptions\ForumAccessDeniedException;
use Johncms\Modules\Forum\Application\Exceptions\ForumNotFoundException;
use Johncms\Modules\Forum\Application\Services\ForumErrorRenderer;
use Johncms\Modules\Forum\Application\UseCases\DeletePostUseCase;
use Johncms\Modules\Forum\Application\UseCases\EnsureEditPostAccessUseCase;
use Johncms\Modules\Forum\Application\UseCases\GetEditPostContextUseCase;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class DeletePostController
{
    public function __construct(
        private ForumErrorRenderer $forumErrorRenderer,
        private GetEditPostContextUseCase $contextUseCase,
        private EnsureEditPostAccessUseCase $accessUseCase,
        private DeletePostUseCase $deletePostUseCase,
        private AccessCheckerInterface $accessChecker,
        private Session $session,
    ) {
    }

    public function __invoke(Request $request, int $id): ViewResponse|Response
    {
        try {
            $context = $this->contextUseCase->execute($id);
            $this->accessUseCase->execute($context);
        } catch (ForumNotFoundException $exception) {
            return $this->forumErrorRenderer->viewResponse(
                $exception,
                [
                    'title'         => __('Error'),
                    'message'       => __('Message does not exists or has been deleted'),
                    'back_url'      => '/forum/',
                    'back_url_name' => __('Forum'),
                ]
            );
        } catch (ForumAccessDeniedException $exception) {
            return $this->forumErrorRenderer->viewResponse(
                $exception,
                [
                    'title'         => __('Error'),
                    'message'       => $exception->getMessage(),
                    'back_url'      => $context->backUrl ?? '/forum/',
                    'back_url_name' => __('Back'),
                ]
            );
        }

        // Deleting for good is asked for explicitly; anything else hides the post.
        $hardDelete = $request->body('action', 'hide') === 'delete' && $this->accessChecker->allows(ForumPermissions::POST_DESTROY);
        $result = $this->deletePostUseCase->execute($context, $hardDelete);

        $this->session->flash(ForumTopicController::MESSAGE, match ($result->outcome) {
            DeletePostOutcome::PostHidden   => __('The post is hidden'),
            DeletePostOutcome::PostDeleted  => __('The post is deleted'),
            DeletePostOutcome::TopicHidden  => __('The topic is hidden'),
            DeletePostOutcome::TopicDeleted => __('The topic is deleted'),
        });

        // The topic went with its only post: the live list of its page leaves for the section rather
        // than following the redirect itself, which would spend the message on a page it throws away.
        if ($request->isXmlHttpRequest() && in_array($result->outcome, [DeletePostOutcome::TopicHidden, DeletePostOutcome::TopicDeleted], true)) {
            return new Response('', Response::HTTP_OK, ['X-Live-List-Location' => $result->redirectUrl]);
        }

        // A hidden post stays in its place for those who see hidden posts: they are taken back to it.
        $anchor = '';
        if ($result->outcome === DeletePostOutcome::PostHidden && $this->accessChecker->allows(ForumPermissions::DELETED_VIEW)) {
            $anchor = '#post-' . $context->message->id;
            $this->session->flash(ForumTopicController::TARGET, $context->message->id);
        }
        redirect($result->redirectUrl . $anchor);
    }
}
