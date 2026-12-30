<?php

declare(strict_types=1);

namespace Johncms\Reactions\Controllers;

use Johncms\Exceptions\PageNotFoundException;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Reactions\Application\Exceptions\ReactionAccessDeniedException;
use Johncms\Reactions\Application\Exceptions\ReactionRateLimitException;
use Johncms\Reactions\Application\Exceptions\ReactionRejectedException;
use Johncms\Reactions\Application\Exceptions\ReactionSubjectNotFoundException;
use Johncms\Reactions\Application\ReactionAccess;
use Johncms\Reactions\Application\ReactionsService;
use Johncms\Reactions\ReactionCatalog;
use Johncms\Reactions\ReactionDTO;
use Johncms\Reactions\ReactionSettings;
use Johncms\Reactions\ReactionSubjectDTO;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The reactions of an object of any module, asked for by the script of the reactions
 * (src/js/reactions.ts). The module describes the object through ReactionSubjectInterface; the
 * routes are the core's, keyed by the kind of the object.
 */
final readonly class ReactionsController
{
    public function __construct(
        private ReactionsService $reactions,
        private ReactionAccess $access,
        private ReactionCatalog $catalog,
        private ReactionSettings $settings,
    ) {
    }

    /** The smilies the picker offers, in its order; the script asks once per page. */
    public function catalog(): JsonResponse
    {
        if (! $this->settings->enabled()) {
            throw new PageNotFoundException();
        }

        $reactions = array_map(
            static fn (ReactionDTO $reaction): array => [
                'code'    => $reaction->code,
                'picture' => $reaction->picture,
                'still'   => $reaction->still,
                'title'   => $reaction->title,
            ],
            array_values($this->catalog->all()),
        );

        return new JsonResponse(['reactions' => $reactions]);
    }

    /** Puts, replaces or takes back the reaction; answers with the reactions of the object drawn anew. */
    public function toggle(Request $request, string $subject, int $id): Response|ViewResponse
    {
        $object = $this->subject($subject, $id);
        try {
            $bar = $this->reactions->toggle($object, $request->body('reaction'));
        } catch (ReactionAccessDeniedException $exception) {
            return $this->refusal($exception->getMessage(), Response::HTTP_FORBIDDEN);
        } catch (ReactionRejectedException $exception) {
            return $this->refusal($exception->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (ReactionRateLimitException $exception) {
            return $this->refusal($exception->getMessage(), Response::HTTP_TOO_MANY_REQUESTS);
        }

        return new ViewResponse('@theme/components/reactions/bar.twig', ['bar' => $bar]);
    }

    /** Who put one of the reactions on the object, a page of them. */
    public function reactors(Request $request, string $subject, int $id): ViewResponse
    {
        $object = $this->subject($subject, $id);
        try {
            $page = $this->reactions->reactors($object, $request->queryParam('reaction'), $request->queryInt('page', 1));
        } catch (ReactionRejectedException) {
            throw new PageNotFoundException();
        }

        return new ViewResponse('@theme/components/reactions/reactors.twig', [
            'page' => $page,
            'url'  => ReactionsService::URL . $subject . '/' . $id . '/users',
        ]);
    }

    private function subject(string $type, int $id): ReactionSubjectDTO
    {
        try {
            return $this->access->subject($type, $id);
        } catch (ReactionSubjectNotFoundException) {
            throw new PageNotFoundException();
        }
    }

    private function refusal(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['message' => $message], $status);
    }
}
