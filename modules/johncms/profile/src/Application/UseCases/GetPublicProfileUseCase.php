<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\UseCases;

use DateTimeImmutable;
use Johncms\Auth\Authorization\StaffTitles;
use Johncms\Comments\Application\CommentsService;
use Johncms\Modules\Profile\Application\DTO\PublicProfileDetailsDTO;
use Johncms\Modules\Profile\Application\DTO\PublicProfileDTO;
use Johncms\Modules\Profile\Application\Exceptions\ProfileNotFoundException;
use Johncms\Modules\Profile\Domain\Repository\ProfileUserRepositoryInterface;
use Johncms\Reactions\Application\ReactionsService;
use Johncms\Users\PublicProfiles;
use Johncms\Users\User;
use Johncms\Users\UserImages;
use Johncms\Utils\DateFormatterInterface;
use Johncms\View\Profile\PublicProfileBlock;
use Johncms\View\Profile\PublicProfileProviderInterface;

/**
 * The card of a member as guests see it.
 */
final readonly class GetPublicProfileUseCase
{
    /** @param iterable<PublicProfileProviderInterface> $providers */
    public function __construct(
        private PublicProfiles $publicProfiles,
        private ProfileUserRepositoryInterface $users,
        private StaffTitles $staffTitles,
        private UserImages $images,
        private DateFormatterInterface $dates,
        private ReactionsService $reactions,
        private CommentsService $comments,
        private iterable $providers,
    ) {
    }

    /** @throws ProfileNotFoundException when there is no such member, or their profile is closed to guests. */
    public function execute(int $userId): PublicProfileDTO
    {
        $user = $this->publicProfiles->isOpen($userId) ? $this->users->findById($userId) : null;
        if ($user === null) {
            throw new ProfileNotFoundException();
        }

        $blocks = [];
        foreach ($this->providers as $provider) {
            $block = $provider->publicProfile($user->id);
            if ($block !== null) {
                $blocks[] = $block;
            }
        }

        usort($blocks, static fn (PublicProfileBlock $left, PublicProfileBlock $right): int => $left->weight <=> $right->weight);

        $onSite = (new DateTimeImmutable('@' . $user->datereg))->diff(new DateTimeImmutable());

        $karma = (bool) config('johncms.karma.on');

        return new PublicProfileDTO(
            id:           $user->id,
            name:         $user->name,
            rightsName:   $this->staffTitles->titleFor($user->id),
            registeredAt: $user->datereg,
            registered:   $this->dates->day($user->datereg),
            yearsOnSite:  $onSite->y,
            daysOnSite:   max(1, (int) $onSite->days),
            avatarUrl:    $this->images->avatarUrl($user->id),
            blocks:       $blocks,
            status:       trim((string) $user->status),
            reactions:    $this->reactions->receivedBy($user->id),
            comments:     $this->comments->countVisibleOf($user->id),
            karmaPlus:    $karma ? $user->karma_plus : null,
            karmaMinus:   $karma ? $user->karma_minus : null,
            details:      $user->set_user->publicDetails ? $this->details($user) : null,
        );
    }

    private function details(User $user): PublicProfileDetailsDTO
    {
        return new PublicProfileDetailsDTO(
            gender:    $user->gender?->title() ?? '',
            city:      trim((string) $user->live),
            lastVisit: $user->lastdate > 0 ? $this->dates->day($user->lastdate) : '',
            about:     $user->formatted_about,
        );
    }
}
