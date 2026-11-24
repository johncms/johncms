<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\UseCases;

use Johncms\Comments\Application\CommentExcerpt;
use Johncms\Comments\Application\CommentsService;
use Johncms\Modules\Profile\Application\Comments\ProfileGuestbookCommentSubject;
use Johncms\Modules\Profile\Domain\Enums\ActivityType;
use Johncms\Users\User;
use Johncms\View\Profile\ProfileSection;
use Johncms\View\Profile\ProfileSectionProviderInterface;

final readonly class GetProfileSectionsUseCase
{
    /** @param iterable<ProfileSectionProviderInterface> $sectionProviders */
    public function __construct(
        private GetActivityUseCase $activity,
        private GetProfileStatisticsUseCase $statistics,
        private ProfileGuestbookCommentSubject $guestbook,
        private CommentsService $comments,
        private CommentExcerpt $excerpt,
        private iterable $sectionProviders,
    ) {
    }

    /** @return list<ProfileSection> */
    public function execute(User $owner): array
    {
        $url = '/profile/' . $owner->id;
        $sections = [];
        $canViewForum = $this->activity->canView(ActivityType::Messages);
        if ($canViewForum || $this->activity->canView(ActivityType::Comments)) {
            $activityUrl = $canViewForum ? $url . '/activity' : $url . '/activity/comments';
            $items = $this->activity->recent($owner, 5);
            $sections[] = new ProfileSection(
                title: __('Activity'),
                icon: 'messages-square',
                url: $activityUrl,
                previewTemplate: $items === [] ? null : '@profile/public/components/activity-preview.twig',
                previewData: ['items' => $items],
            );
        }
        $sections[] = new ProfileSection(
            title: __('Statistic'),
            icon: 'chart-column',
            url: $url . '/statistics/',
            previewTemplate: '@profile/public/components/statistics-preview.twig',
            previewData: ['activity' => $this->statistics->visibleActivity($owner)],
        );

        foreach ($this->sectionProviders as $provider) {
            $section = $provider->profileSection($owner->id);
            if ($section !== null) {
                $sections[] = $section;
            }
        }

        $subject = $this->guestbook->find($owner->id);
        if ($subject !== null) {
            $count = $this->comments->count($subject);
            $last = $count === 0 ? null : ($this->comments->page($subject, 1, $count - 1)->comments[0] ?? null);
            $sections[] = new ProfileSection(
                title: $subject->wording->heading,
                icon: 'message-square',
                url: $subject->discussionUrl,
                previewTemplate: $last === null ? null : '@profile/public/components/guestbook-preview.twig',
                previewData: $last === null ? [] : [
                    'author' => $last->author->name ?? $last->authorName,
                    'date'   => $last->createdAt,
                    'text'   => $this->excerpt->of((string) $last->text),
                    'count'  => $subject->wording->count($count),
                ],
            );
        }

        return $sections;
    }
}
