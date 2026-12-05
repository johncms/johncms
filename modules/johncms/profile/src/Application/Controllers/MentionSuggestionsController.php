<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\Controllers;

use Johncms\Auth\CurrentUser;
use Johncms\Http\CacheableJsonResponse;
use Johncms\Http\Request;
use Johncms\Users\LoginName;
use Johncms\Users\Repository\UserRepositoryInterface;
use Johncms\Users\User;
use Johncms\Users\UserImages;

/**
 * The members the editor suggests after "@": confirmed ones whose login starts with what was typed
 * and who let others mention them. Two characters at least, a few members at most.
 */
final readonly class MentionSuggestionsController
{
    private const int MIN_LENGTH = 2;
    private const int LIMIT = 8;

    public function __construct(
        private UserRepositoryInterface $users,
        private CurrentUser $currentUser,
        private UserImages $images,
    ) {
    }

    public function __invoke(Request $request): CacheableJsonResponse
    {
        $prefix = LoginName::of(ltrim($request->queryParam('q', ''), '@'));
        if (strlen($prefix) < self::MIN_LENGTH) {
            return $this->respond([]);
        }

        // Asked for more than shown: the members who turned mentions off are left out afterwards.
        $found = $this->users->searchByNameLatPrefix($prefix, self::LIMIT * 2, [$this->currentUser->id()]);
        $found = array_filter($found, static fn (User $user): bool => (bool) $user->set_user->mentions);

        return $this->respond(array_slice(array_values($found), 0, self::LIMIT));
    }

    /** @param list<User> $users */
    private function respond(array $users): CacheableJsonResponse
    {
        $response = new CacheableJsonResponse([
            'users' => array_map(
                fn (User $user): array => [
                    'login'  => (string) $user->name_lat,
                    'name'   => (string) $user->name,
                    'avatar' => $this->images->avatarUrl($user->id),
                ],
                $users,
            ),
        ]);
        // The same letters are typed again and again while a word is written.
        $response->setPrivate();
        $response->setMaxAge(60);

        return $response;
    }
}
