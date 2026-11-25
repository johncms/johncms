<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\CurrentUser;
use Johncms\Auth\Password\PasswordHasherInterface;
use Johncms\Auth\Throttling\LoginThrottleInterface;
use Johncms\Http\Environment;
use Johncms\Http\Session;
use Johncms\Modules\Album\Application\Exceptions\AlbumAccessDeniedException;
use Johncms\Modules\Album\Application\Exceptions\AlbumPasswordRequiredException;
use Johncms\Modules\Album\Application\Services\AlbumPermissions;
use Johncms\Modules\Album\Domain\Enums\AlbumAccess;
use Johncms\Modules\Album\Domain\Models\Album;

/** Shared access rule for album pages, comments and files. */
final readonly class EnsureAlbumAccessUseCase
{
    private const string SESSION_KEY = 'ap';

    public function __construct(
        private CurrentUser $currentUser,
        private Session $session,
        private AccessCheckerInterface $accessChecker,
        private PasswordHasherInterface $hasher,
        private LoginThrottleInterface $throttle,
        private Environment $environment,
    ) {
    }

    /**
     * @throws AlbumAccessDeniedException     when a private album is closed for the viewer
     * @throws AlbumPasswordRequiredException when a password-protected album is still locked
     */
    public function execute(Album $album): void
    {
        $access = AlbumAccess::fromStored($album->access);

        if ($album->user_id === $this->currentUser->id() || $this->accessChecker->allows(AlbumPermissions::MODERATE)) {
            return;
        }

        if ($access === AlbumAccess::Private) {
            throw new AlbumAccessDeniedException($album->user_id);
        }

        if ($access === AlbumAccess::Password && ! $this->isUnlocked($album)) {
            throw new AlbumPasswordRequiredException($album->id, $album->user_id, false);
        }
    }

    public function unlock(Album $album, string $submittedPassword): void
    {
        try {
            $this->execute($album);

            return;
        } catch (AlbumPasswordRequiredException) {
            // Only a locked password-protected album needs a password check.
        }

        $memberKey = 'album.unlock.member:' . $this->currentUser->id() . ':' . $album->id;
        $ipKey = 'album.unlock.ip:' . $this->environment->getClientInfo()->ip;
        $retryAfter = max($this->throttle->retryAfter($memberKey), $this->throttle->retryAfter($ipKey));
        if ($retryAfter > 0) {
            throw new AlbumPasswordRequiredException($album->id, $album->user_id, false, $retryAfter);
        }

        $storedHash = $album->password;
        if ($storedHash === null || ! $this->hasher->verify(trim($submittedPassword), $storedHash)) {
            $this->throttle->registerFailure($memberKey);
            $this->throttle->registerFailure($ipKey);

            throw new AlbumPasswordRequiredException($album->id, $album->user_id, true);
        }

        // A successful unlock does not erase guesses made from this address on other albums.
        $this->throttle->clear($memberKey);
        $unlocks = $this->unlocks();
        $unlocks[$album->id] = $this->fingerprint($storedHash);
        $this->session->set(self::SESSION_KEY, $unlocks);
    }

    public function lock(int $albumId): void
    {
        $unlocks = $this->unlocks();
        unset($unlocks[$albumId]);
        $this->session->set(self::SESSION_KEY, $unlocks);
    }

    public function isUnlocked(Album $album): bool
    {
        $unlocked = $this->unlocks()[$album->id] ?? null;

        return AlbumAccess::fromStored($album->access) === AlbumAccess::Password
            && $album->password !== null
            && $album->password !== ''
            && is_string($unlocked)
            && hash_equals($this->fingerprint($album->password), $unlocked);
    }

    private function fingerprint(string $storedHash): string
    {
        return hash('sha256', $this->currentUser->id() . ':' . $storedHash);
    }

    /** @return array<int, mixed> */
    private function unlocks(): array
    {
        $unlocks = $this->session->get(self::SESSION_KEY);

        return is_array($unlocks) ? $unlocks : [];
    }
}
