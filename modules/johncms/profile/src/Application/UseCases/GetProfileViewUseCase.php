<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\UseCases;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\Authorization\RoleLevels;
use Johncms\Auth\Authorization\UserOriginVisibility;
use DateTimeImmutable;
use Johncms\Auth\CurrentUser;
use Johncms\Modules\Forum\Application\Services\ForumPermissions;
use Johncms\Modules\Mail\Domain\Repository\ContactRepositoryInterface;
use Johncms\Users\Bans\BanAccess;
use Johncms\Modules\Profile\Application\DTO\ProfileViewDTO;
use Johncms\Modules\Profile\Application\Exceptions\KarmaVoteException;
use Johncms\Modules\Profile\Application\Exceptions\ProfileNotFoundException;
use Johncms\Modules\Profile\Domain\Repository\KarmaRepositoryInterface;
use Johncms\Modules\Profile\Domain\Repository\ProfileUserRepositoryInterface;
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
        'photo',
        'last_visit',
    ];

    public function __construct(
        private ProfileUserRepositoryInterface $profileUserRepository,
        private ContactRepositoryInterface $contactRepository,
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
        $contactState = $this->contactState($profileUser->id);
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

        $userData = $profileUser->toArray();
        $userData['gender'] = $profileUser->gender?->title() ?? '';
        $userData += $this->buildIdentityData($profileUser);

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

        $sections = $this->sections->execute($profileUser);

        return new ProfileViewDTO(
            title: $isOwner ? __('My Profile') : __('User Profile'),
            user: $userData,
            showIp: $showIp,
            canWrite: ! $this->isIgnored($profileUser->id)
                && $contactState !== 2
                && ! isset($this->currentUser->user()->ban['1'])
                && ! isset($this->currentUser->user()->ban['3']),
            blocked: $contactState === 2,
            notifications: $notifications,
            activeBan: $activeBan,
            activeBanReason: $activeBanReason,
            counters: ['ban' => $profileUser->bans()->count()],
            buttons: $this->buildButtons($profileUser, $contactState, $targetStandsAbove, $targetStandsBelow),
            activity: $sections->activity,
            sections: $sections->sections,
        );
    }

    /**
     * The registration, the age and the short figures under the name of the member.
     *
     * @return array{registered: string, age: ?int, years_on_site: int, days_on_site: int, forum_posts: ?int}
     */
    private function buildIdentityData(User $profileUser): array
    {
        $now = new DateTimeImmutable();
        $onSite = (new DateTimeImmutable('@' . $profileUser->datereg))->diff($now);
        $age = null;
        if ($profileUser->dayb > 0 && $profileUser->monthb > 0 && $profileUser->yearofbirth > 0) {
            $birthday = DateTimeImmutable::createFromFormat('!Y-n-j', $profileUser->yearofbirth . '-' . $profileUser->monthb . '-' . $profileUser->dayb);
            $age = $birthday === false || $birthday > $now ? null : $birthday->diff($now)->y;
        }

        return [
            'registered'    => $this->dateFormatter->day($profileUser->datereg),
            'age'           => $age,
            'years_on_site' => $onSite->y,
            'days_on_site'  => max(1, (int) $onSite->days),
            // The forum counts its posts only for those who may read it
            'forum_posts'   => $this->accessChecker->allows(ForumPermissions::VIEW) ? $profileUser->postforum : null,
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
        int $contactState,
        bool $targetStandsAbove,
        bool $targetStandsBelow
    ): array {
        $buttons = [];
        $isOwner = $profileUser->id === $this->currentUser->id();

        if ($contactState !== 2) {
            $buttons[] = $contactState === 0
                ? ['url' => '/mail/add/' . $profileUser->id, 'name' => __('Add to Contacts')]
                : ['url' => '/mail/delete-contact/' . $profileUser->id, 'name' => __('Remove from Contacts')];
        }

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

    /**
     * Relationship of the current user to the target: 0 - none, 1 - in contacts, 2 - in blocklist.
     */
    private function contactState(int $targetId): int
    {
        $contact = $this->contactRepository->findContact($this->currentUser->id(), $targetId);
        if ($contact === null) {
            return 0;
        }

        return $contact->ban == 1 ? 2 : 1;
    }

    /**
     * Whether the target user has the current user in their blocklist.
     */
    private function isIgnored(int $targetId): bool
    {
        $contact = $this->contactRepository->findContact($targetId, $this->currentUser->id());

        return $contact !== null && $contact->ban == 1;
    }
}
