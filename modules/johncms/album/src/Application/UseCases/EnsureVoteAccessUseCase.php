<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Modules\Album\Application\Exceptions\AlbumAccessDeniedException;
use Johncms\Modules\Album\Application\Exceptions\AlbumPasswordRequiredException;
use Johncms\Modules\Album\Application\Exceptions\VoteNotAllowedException;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Modules\Album\Domain\Repository\AlbumVoteRepositoryInterface;

/**
 * Verifies that the current user is allowed to vote for a photo:
 * the photo is not their own, they are not banned, have enough forum posts,
 * registered long enough ago and have not voted for this photo yet.
 */
final readonly class EnsureVoteAccessUseCase
{
    private const VOTE_MIN_POSTS = 5;
    private const VOTE_MIN_AGE = 259200; // 3 days since registration

    public function __construct(
        private AlbumVoteRepositoryInterface $voteRepository,
        private CurrentUser $currentUser,
        private EnsureAlbumAccessUseCase $ensureAlbumAccess,
    ) {
    }

    public function execute(AlbumPhoto $photo): void
    {
        if (! $this->canVote($photo)) {
            throw new VoteNotAllowedException();
        }
    }

    public function canVote(AlbumPhoto $photo): bool
    {
        $album = $photo->album;
        $user = $this->currentUser->user();
        if (
            $album === null
            || $album->user_id === $user->id
            || isset($user->ban['1'])
            || $user->postforum <= self::VOTE_MIN_POSTS
            || $user->datereg >= time() - self::VOTE_MIN_AGE
        ) {
            return false;
        }

        try {
            $this->ensureAlbumAccess->execute($album);
        } catch (AlbumAccessDeniedException | AlbumPasswordRequiredException) {
            return false;
        }

        return ! $this->voteRepository->hasUserVote($user->id, $photo->id);
    }
}
