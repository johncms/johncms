<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\UseCases;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\Authorization\RoleLevels;
use Johncms\Auth\Authorization\UserOriginVisibility;
use DateTimeImmutable;
use Johncms\Auth\CurrentUser;
use Johncms\Modules\Mail\Domain\Repository\BlocklistRepositoryInterface;
use Johncms\Users\Bans\BanAccess;
use Johncms\Modules\Profile\Application\DTO\ProfileViewDTO;
use Johncms\Modules\Profile\Application\Exceptions\KarmaVoteException;
use Johncms\Modules\Profile\Application\Exceptions\ProfileNotFoundException;
use Johncms\Modules\Profile\Domain\Repository\KarmaRepositoryInterface;
use Johncms\Modules\Profile\Domain\Repository\ProfileUserRepositoryInterface;
use Johncms\Reactions\Application\ReactionsService;
use Johncms\Users\User;
use Johncms\Utils\DateFormatterInterface;

final readonly class GetProfileViewUseCase
{
    private const APPENDS = [
        'is_online',
        'rights_name',
        'profile_url',
        'is_birthday',
        'birthday_date',
        'display_place',
        'formatted_about',
        'website',
        'telegram_link',
        'whatsapp_link',
        'photo',
        'last_visit',
    ];

    public function __construct(
        private ProfileUserRepositoryInterface $profileUserRepository,
        private BlocklistRepositoryInterface $blocklist,
        private KarmaRepositoryInterface $karmaRepository,
        private GetVoteContextUseCase $voteContext,
        private GetProfileSectionsUseCase $sections,
        private AccessCheckerInterface $accessChecker,
        private BanAccess $banAccess,
        private CurrentUser $identity,
        private RoleLevels $roleLevels,
        private UserOriginVisibility $originVisibility,
        private CurrentUser $currentUser,
        private DateFormatterInterface $dateFormatter,
        private ReactionsService $reactions,
    ) {
    }

    public function execute(int $userId): ProfileViewDTO
    {
        $profileUser = $this->profileUserRepository->findById($userId);

        // An account awaiting confirmation exists only for whoever is allowed to see one
        if ($profileUser === null || (! $profileUser->preg && ! $this->accessChecker->allows(CorePermissions::USERS_UNCONFIRMED_VIEW))) {
            throw new ProfileNotFoundException();
        }

        $config = config('johncms');
        $isOwner = $profileUser->id === $this->currentUser->id();
        $blocked = $this->blocklist->isBlocked($this->currentUser->id(), $profileUser->id);
        // Where the two of them stand relative to each other: it decides the buttons and whether
        // the address the account signed in from is shown at all
        $ownLevel = $this->roleLevels->highest($this->identity->identity());
        $targetLevel = $this->roleLevels->highestGrantedTo($profileUser->id);
        $targetStandsAbove = $targetLevel > $ownLevel;
        $targetStandsBelow = $targetLevel < $ownLevel;

        $showIp = $this->originVisibility->allowsAtLevels($targetLevel, $ownLevel);
        $profileUser->setAppends(self::APPENDS);
        if ($showIp) {
            $profileUser->append(['search_ip_url', 'whois_ip_url', 'search_ip_via_proxy_url', 'whois_ip_via_proxy_url']);
        } else {
            $profileUser->makeHidden(['ip', 'ip_via_proxy', 'browser']);
        }

        $sections = $this->sections->execute($profileUser);

        $userData = $profileUser->toArray();
        $userData['gender'] = $profileUser->gender?->title() ?? '';
        $userData += $this->buildIdentityData($profileUser, $sections->activity?->messages);

        if ($showIp) {
            $userData['ip_history_count'] = $profileUser->ipHistory()->count();
            $userData['ip_history_url'] = '/profile/' . $profileUser->id . '/ip-history';
        }

        // Karma
        if ($config['karma']['on']) {
            $userData += $this->buildKarmaData($profileUser);
        }

        $notifications = $this->buildNotifications($profileUser, $config);

        $activeBan = false;
        $activeBanReason = '';
        $lastBan = $profileUser->bans()->orderBy('ban_time', 'desc')->first();
        if ($lastBan !== null) {
            $activeBan = $lastBan->is_active;
            $activeBanReason = $lastBan->ban_reason;
        }

        return new ProfileViewDTO(
            title: $isOwner ? __('My Profile') : __('User Profile'),
            user: $userData,
            showIp: $showIp,
            canWrite: ! $this->blocklist->isBlocked($profileUser->id, $this->currentUser->id())
                && ! $blocked
                && ! isset($this->currentUser->user()->ban['1'])
                && ! isset($this->currentUser->user()->ban['3']),
            blocked: $blocked,
            notifications: $notifications,
            activeBan: $activeBan,
            activeBanReason: $activeBanReason,
            counters: ['ban' => $profileUser->bans()->count()],
            buttons: $this->buildButtons($profileUser, $targetStandsAbove, $targetStandsBelow),
            activity: $sections->activity,
            sections: $sections->sections,
        );
    }

    /**
     * The registration, the age and the short figures under the name of the member.
     *
     * @param ?int $forumPosts The figure of the statistics below; null when the forum is closed to the visitor.
     * @return array{registered: string, age: ?int, years_on_site: int, days_on_site: int, forum_posts: ?int, reactions_received: ?int}
     */
    private function buildIdentityData(User $profileUser, ?int $forumPosts): array
    {
        $now = new DateTimeImmutable();
        $onSite = (new DateTimeImmutable('@' . $profileUser->datereg))->diff($now);
        $age = null;
        if ($profileUser->dayb > 0 && $profileUser->monthb > 0 && $profileUser->yearofbirth > 0) {
            $birthday = DateTimeImmutable::createFromFormat('!Y-n-j', $profileUser->yearofbirth . '-' . $profileUser->monthb . '-' . $profileUser->dayb);
            $age = $birthday === false || $birthday > $now ? null : $birthday->diff($now)->y;
        }

        return [
            'registered'         => $this->dateFormatter->day($profileUser->datereg),
            'age'                => $age,
            'years_on_site'      => $onSite->y,
            'days_on_site'       => max(1, (int) $onSite->days),
            // Not users.postforum: a moderator counts the hidden posts too, as in the statistics
            'forum_posts'        => $forumPosts,
            // Null while the reactions of the site are off
            'reactions_received' => $this->reactions->receivedBy($profileUser->id),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildKarmaData(User $profileUser): array
    {
        $data = [];
        $karmaPoints = $profileUser->karma_plus - $profileUser->karma_minus;
        $data['karma_points'] = $karmaPoints;

        $data['positive_url'] = '/profile/' . $profileUser->id . '/karma?type=1';
        $data['negative_url'] = '/profile/' . $profileUser->id . '/karma';

        if ($profileUser->id !== $this->currentUser->id()) {
            try {
                $this->voteContext->forUser($profileUser);
                $data['vote_url'] = '/profile/' . $profileUser->id . '/karma/vote';
            } catch (KarmaVoteException) {
                // The vote form displays the eligibility errors when opened directly.
            }
        } else {
            $totalKarma = $this->karmaRepository->countVotesReceivedAfter($this->currentUser->id(), time() - 86400);
            if ($totalKarma > 0) {
                $data['karma_new_url'] = '/profile/' . $this->currentUser->id() . '/karma/new';
                $data['karma_new'] = $totalKarma;
            }
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $config
     * @return string[]
     */
    private function buildNotifications(User $profileUser, array $config): array
    {
        $notifications = [];
        if (! $profileUser->preg && empty($profileUser->regadm) && $this->accessChecker->allows(CorePermissions::USERS_UNCONFIRMED_VIEW)) {
            $notifications[] = __('Pending confirmation');
        }
        if (
            ! empty($config['user_email_confirmation'])
            && ! $profileUser->email_confirmed
            && $this->accessChecker->allows(CorePermissions::USERS_UNCONFIRMED_VIEW)
        ) {
            $notifications[] = __('E-mail address is not confirmed');
        }

        return $notifications;
    }

    /**
     * @return array<int, array{url: string, name: string}>
     */
    private function buildButtons(
        User $profileUser,
        bool $targetStandsAbove,
        bool $targetStandsBelow
    ): array {
        $buttons = [];
        $isOwner = $profileUser->id === $this->currentUser->id();

        // Each button leads to a screen with a guard of its own, and asks here exactly what that
        // guard asks: a button nobody may press is worse than no button.
        if ($isOwner || (! $targetStandsAbove && $this->accessChecker->allows(CorePermissions::USERS_PROFILE_EDIT))) {
            $buttons[] = ['url' => '/profile/' . $profileUser->id . '/edit', 'name' => __('Edit')];
        }
        if (! $isOwner && ! $targetStandsAbove && $this->accessChecker->allows(CorePermissions::ADMIN_SETTINGS_MANAGE)) {
            $buttons[] = ['url' => '/admin/users/' . $profileUser->id . '/delete', 'name' => __('Delete')];
        }
        if (! $isOwner && $targetStandsBelow && $this->banAccess->mayBanAnything()) {
            $buttons[] = ['url' => '/profile/' . $profileUser->id . '/bans/new', 'name' => __('Ban')];
        }

        return $buttons;
    }
}
