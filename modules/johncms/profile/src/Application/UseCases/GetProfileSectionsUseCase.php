<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\UseCases;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Comments\Application\CommentExcerpt;
use Johncms\Comments\Application\CommentsService;
use Johncms\Modules\Forum\Application\Services\ForumPermissions;
use Johncms\Modules\Profile\Application\Comments\ProfileGuestbookCommentSubject;
use Johncms\Modules\Profile\Application\DTO\ProfileActivityFeedDTO;
use Johncms\Modules\Profile\Application\DTO\ProfileSectionsDTO;
use Johncms\Modules\Profile\Domain\Repository\ProfileActivityRepositoryInterface;
use Johncms\Users\User;
use Johncms\View\Profile\ProfileSection;
use Johncms\View\Profile\ProfileSectionProviderInterface;

final readonly class GetProfileSectionsUseCase
{
    private const int FEED_LENGTH = 5;

    /** @param iterable<ProfileSectionProviderInterface> $sectionProviders */
    public function __construct(
        private GetActivityUseCase $activity,
        private GetProfileStatisticsUseCase $statistics,
        private ProfileActivityRepositoryInterface $activityRepository,
        private ProfileGuestbookCommentSubject $guestbook,
        private CommentsService $comments,
        private CommentExcerpt $excerpt,
        private AccessCheckerInterface $accessChecker,
        private iterable $sectionProviders,
    ) {
    }

    public function execute(User $owner): ProfileSectionsDTO
    {
        $url = '/profile/' . $owner->id;
        $counts = $this->statistics->visibleActivity($owner);

        $sections = [
            new ProfileSection(
                title: __('Statistic'),
                icon: 'chart-column',
                url: $url . '/statistics/',
                previewTemplate: '@profile/public/components/statistics-preview.twig',
                previewData: ['activity' => $counts],
            ),
        ];
        foreach ($this->sectionProviders as $provider) {
            $section = $provider->profileSection($owner->id);
            if ($section !== null) {
                $sections[] = $section;
            }
        }
        $guestbook = $this->guestbookSection($owner);
        if ($guestbook !== null) {
            $sections[] = $guestbook;
        }

        return new ProfileSectionsDTO(
            activity: $this->activityFeed($owner, $counts['forum'], $counts['guestbook']),
            sections: $sections,
        );
    }

    /**
     * The latest messages and guestbook entries, with how much there is of each source; null
     * when the visitor may read neither source.
     */
    private function activityFeed(User $owner, ?int $messages, ?int $entries): ?ProfileActivityFeedDTO
    {
        if ($messages === null && $entries === null) {
            return null;
        }

        return new ProfileActivityFeedDTO(
            url: '/profile/' . $owner->id . ($messages !== null ? '/activity' : '/activity/comments'),
            items: $this->activity->recent($owner, self::FEED_LENGTH),
            messages: $messages,
            topics: $messages === null
                ? null
                : $this->activityRepository->countForumTopics($owner->id, $this->accessChecker->allows(ForumPermissions::DELETED_VIEW)),
            entries: $entries,
        );
    }

    private function guestbookSection(User $owner): ?ProfileSection
    {
        $subject = $this->guestbook->find($owner->id);
        if ($subject === null) {
            return null;
        }

        $count = $this->comments->count($subject);
        $last = $count === 0 ? null : ($this->comments->page($subject, 1, $count - 1)->comments[0] ?? null);

        return new ProfileSection(
            title: $subject->wording->heading,
            icon: 'message-square',
            url: $subject->discussionUrl,
            counterLabel: $subject->wording->empty,
            previewTemplate: $last === null ? null : '@profile/public/components/guestbook-preview.twig',
            previewData: $last === null ? [] : [
                'author' => $last->author->name ?? $last->authorName,
                'date'   => $last->createdAt,
                'text'   => $this->excerpt->of((string) $last->text),
            ],
            count: $count > 0 ? $count : null,
        );
    }
}
