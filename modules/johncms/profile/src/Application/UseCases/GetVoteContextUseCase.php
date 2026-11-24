<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\UseCases;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\Authorization\StaffTitles;
use Johncms\Auth\CurrentUser;
use Johncms\Modules\Profile\Application\DTO\VoteContextDTO;
use Johncms\Modules\Profile\Application\Exceptions\KarmaVoteException;
use Johncms\Modules\Profile\Application\Exceptions\ProfileNotFoundException;
use Johncms\Modules\Profile\Domain\Repository\KarmaRepositoryInterface;
use Johncms\Modules\Profile\Domain\Repository\ProfileUserRepositoryInterface;
use Johncms\Users\User;

final readonly class GetVoteContextUseCase
{
    public function __construct(
        private StaffTitles $staffTitles,
        private ProfileUserRepositoryInterface $profileUserRepository,
        private KarmaRepositoryInterface $karmaRepository,
        private AccessCheckerInterface $accessChecker,
        private CurrentUser $currentUser,
    ) {
    }

    public function execute(int $targetId): VoteContextDTO
    {
        $target = $this->profileUserRepository->findById($targetId);

        // An account awaiting confirmation exists only for whoever is allowed to see one
        if ($target === null || (! $target->preg && ! $this->accessChecker->allows(CorePermissions::USERS_UNCONFIRMED_VIEW))) {
            throw new ProfileNotFoundException();
        }

        return $this->forUser($target);
    }

    public function forUser(User $target): VoteContextDTO
    {
        $voter = $this->currentUser->user();
        $config = config('johncms')['karma'];
        if (empty($config['on']) || $target->id === $voter->id || $voter->karma_off || isset($voter->ban['1'])) {
            throw new KarmaVoteException([__('You are not allowed to vote for users')]);
        }

        $errors = [];

        if (empty($config['adm']) && $this->staffTitles->isStaff((int) $target->id)) {
            $errors[] = __('It is forbidden to vote for administration');
        }

        if ($target->ip === $voter->ip) {
            $errors[] = __('Cheating karma is forbidden');
        }

        $now = time();
        if ($voter->datereg > ($now - 604800) || $voter->postforum < $config['forum']) {
            $errors[] = sprintf(
                __('Users can take part in voting if they have stayed on a site not less %s and their score on the forum %d posts.'),
                '7 ' . __('days'),
                $config['forum']
            );
        }

        $count = $this->karmaRepository->countVotesGivenTo($voter->id, $target->id, 0, $now - 86400);
        if ($count) {
            $errors[] = __('You can vote for single user just one time for 24 hours');
        }

        $sum = $this->karmaRepository->sumPointsGivenSince($voter->id, $voter->karma_time);
        if (($config['karma_points'] - $sum) <= 0) {
            $errors[] = sprintf(
                __('You have exceeded the limit of votes. New voices will be added %s'),
                date('d.m.y в H:i:s', ($voter->karma_time + 86400))
            );
        }

        if ($errors) {
            throw new KarmaVoteException($errors);
        }

        return new VoteContextDTO(
            targetId: $target->id,
            targetName: $target->name,
            availablePoints: $config['karma_points'] - $sum,
        );
    }
}
